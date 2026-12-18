<?php

namespace App\Services\Bezetting;

use App\Exceptions\BezettingPeriodRuleViolationException;
use App\Models\BezettingPeriod;
use App\Models\BezettingPeriodRow;
use App\Models\Employee;
use App\Models\JobHistory;
use App\Models\MasterAuditLog;
use App\Models\Position;
use App\Models\Unit;
use App\Models\User;
use App\Services\Formasi\FormasiCatalog;
use App\Services\KepegawaianPolicy;
use App\Services\ManPowerPlanningService;
use App\Support\Golongan;
use App\Support\HrisPermission;
use App\Support\SearchTerms;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Single entry point for reading monthly Bezetting recaps and governing monthly period snapshots
 * (DOMAIN.md §5.5a, §9.1c; SECURITY.md §5.6c).
 *
 * - Current month (`live`): computed directly from active `employees` and open `concurrentJobs`.
 * - Past unclosed months (`unclosed`): reconstructed strictly as of month-end from applied `job_histories`;
 *   never fabricates historical positions from current `employees` when history is missing.
 * - Saved snapshots (`draft` / `closed`): read from `bezetting_periods` + `bezetting_period_rows`, joined
 *   with `employees` for live identity fields (`nama`, `tanggal_lahir`, `tmt_bekerja`) to minimize stored PII.
 */
class BezettingRecapService
{
    public const MIN_YEAR = 2012;

    public const STATUS_AKTIF = 'Aktif';

    public const STATUS_MENJELANG_PENSIUN = 'Menjelang Pensiun';

    public const STATUS_MELEWATI_BUP = 'Melewati BUP';

    /** Canonical special status filter keys => official Indonesian labels. */
    public const SPECIAL_STATUS_LABELS = [
        'menjelang_pensiun' => 'Menjelang Pensiun',
        'rangkap' => 'Tugas Rangkap',
        'bup' => 'Melewati BUP',
        'ckp' => 'CKP (Transisi)',
    ];

    private const REASON_MIN_LENGTH = 10;

    private const REASON_MAX_LENGTH = 500;

    private const NOTE_MAX_LENGTH = 500;

    private const ENTITY_TYPE = 'bezetting_period';

    private const TRANSACTION_ATTEMPTS = 3;

    private const OTHER_WILAYAH = 'Unit Lain / Historis';

    public function __construct(private readonly ManPowerPlanningService $planning) {}

    /**
     * Normalizes incoming recap filters and drops unknown enum values or blanks.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, string>
     */
    public static function normalizeFilters(array $input): array
    {
        $level = (string) ($input['level'] ?? '');
        if (! in_array($level, [Employee::LEVEL_KARPIM, Employee::LEVEL_KARPEL], true)) {
            $level = '';
        }

        $rmLevel = (string) ($input['rm_level'] ?? '');
        if (! array_key_exists($rmLevel, Position::RM_LEVEL_LIST)) {
            $rmLevel = '';
        }

        $bidang = (string) ($input['bidang'] ?? '');
        if (! array_key_exists($bidang, Position::BIDANG_LIST)) {
            $bidang = '';
        }

        $statusKhusus = (string) ($input['status_khusus'] ?? '');
        if (! array_key_exists($statusKhusus, self::SPECIAL_STATUS_LABELS)) {
            $statusKhusus = '';
        }

        return array_filter([
            'level' => $level,
            'wilayah' => trim((string) ($input['wilayah'] ?? '')),
            'unit_kerja' => trim((string) ($input['unit_kerja'] ?? '')),
            'rm_level' => $rmLevel,
            'bidang' => $bidang,
            'status_khusus' => $statusKhusus,
            'search' => trim((string) ($input['search'] ?? '')),
        ], static fn (string $v): bool => $v !== '');
    }

    /**
     * Builds human-readable Indonesian filter descriptions for Excel report subtitles.
     *
     * @param  array<string, mixed>  $filters
     * @return list<string>
     */
    public static function formatFilterSummary(array $filters): array
    {
        $normalized = self::normalizeFilters($filters);
        $parts = [];
        $map = [
            'level' => 'Strata',
            'wilayah' => 'Wilayah',
            'unit_kerja' => 'Unit',
            'rm_level' => 'RM Band',
            'bidang' => 'Bidang',
            'status_khusus' => 'Status',
            'search' => 'Cari',
        ];

        foreach ($map as $key => $label) {
            $val = $normalized[$key] ?? '';
            if ($val === '') {
                continue;
            }
            if ($key === 'status_khusus') {
                $val = self::SPECIAL_STATUS_LABELS[$val] ?? $val;
            }
            $parts[] = "{$label}: {$val}";
        }

        return $parts;
    }

    /**
     * Strips free-text search queries before writing export audit metadata (UU PDP / SECURITY.md §5.6c).
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, string|bool>
     */
    public static function sanitizeFiltersForAudit(array $filters): array
    {
        $normalized = self::normalizeFilters($filters);
        $hasSearch = isset($normalized['search']);
        unset($normalized['search']);

        /** @var array<string, string|bool> $audit */
        $audit = $normalized;
        if ($hasSearch) {
            $audit['pencarian_aktif'] = true;
        }

        return $audit;
    }

    public function find(int $year, int $month): ?BezettingPeriod
    {
        return BezettingPeriod::where('year', $year)->where('month', $month)->first();
    }

    /** Only months strictly prior to the current calendar month (from 2012 onward) may be captured or closed. */
    public function isClosable(int $year, int $month): bool
    {
        if ($year < self::MIN_YEAR || $month < 1 || $month > 12) {
            return false;
        }

        return Carbon::create($year, $month, 1)->startOfMonth()->lt(now()->startOfMonth());
    }

    /**
     * Period governance state for the selected month.
     *
     * @return 'closed'|'draft'|'unclosed'|'live'
     */
    public function stateFor(int $year, int $month): string
    {
        $period = $this->find($year, $month);
        if ($period !== null) {
            return $period->status === BezettingPeriod::STATUS_CLOSED ? 'closed' : 'draft';
        }

        return $this->isClosable($year, $month) ? 'unclosed' : 'live';
    }

    public function periodLabel(int $year, int $month): string
    {
        $monthName = ManPowerPlanningService::MONTHS[$month] ?? (string) $month;

        return "{$monthName} {$year}";
    }

    public function shortPeriodLabel(int $year, int $month): string
    {
        $monthName = ManPowerPlanningService::MONTHS_SHORT[$month] ?? (string) $month;

        return "{$monthName} {$year}";
    }

    /**
     * Descending list of selectable years, bounded by earliest recorded career/snapshot year (min 2012) and current year.
     *
     * @return list<int>
     */
    public function availableYears(): array
    {
        $currentYear = (int) now()->year;
        $minHistoryYear = JobHistory::query()->whereNotNull('tmt_awal')->min('tmt_awal');
        $minPeriodYear = BezettingPeriod::query()->min('year');

        $candidates = [$currentYear];
        if ($minHistoryYear !== null) {
            $candidates[] = max(self::MIN_YEAR, (int) Carbon::parse((string) $minHistoryYear)->year);
        }
        if ($minPeriodYear !== null) {
            $candidates[] = max(self::MIN_YEAR, (int) $minPeriodYear);
        }

        $floor = min($currentYear, min($candidates));
        if ($floor < self::MIN_YEAR) {
            $floor = self::MIN_YEAR;
        }

        return range($currentYear, $floor);
    }

    /**
     * Builds the full monthly Bezetting dataset (roster rows, KPIs, unit summary matrix, filter options, and period metadata).
     *
     * @param  array{level?: string, wilayah?: string, unit_kerja?: string, bidang?: string, rm_level?: string, status_khusus?: string, search?: string}  $filters
     * @return array{
     *     rows: list<array<string, mixed>>,
     *     kpi: array<string, mixed>,
     *     unit_summary: array{groups: list<array<string, mixed>>, units: list<array<string, mixed>>, grand_total: array<string, int>},
     *     unit_counts: array<string, int>,
     *     filter_options: array{wilayah: list<string>, units: list<string>},
     *     meta: array<string, mixed>
     * }
     *
     * @throws BezettingPeriodRuleViolationException
     */
    public function recap(int $year, int $month, array $filters = []): array
    {
        $this->assertSelectablePeriod($year, $month);
        $filters = self::normalizeFilters($filters);

        $period = $this->find($year, $month);
        $state = $period !== null
            ? ($period->status === BezettingPeriod::STATUS_CLOSED ? 'closed' : 'draft')
            : ($this->isClosable($year, $month) ? 'unclosed' : 'live');

        $unitMeta = $this->unitMetaMap();

        if ($period !== null) {
            $dataset = $this->loadSnapshotDataset($period);
        } else {
            $dataset = $this->buildLiveDataset($year, $month, $unitMeta, $this->planning, Position::getAllCached());
        }

        $allRows = $this->sortRows($dataset['rows'], $unitMeta);
        $filteredRows = $this->applyFilters($allRows, $filters);
        $unitSummary = $this->buildUnitSummary($filteredRows, $unitMeta);

        $unitCounts = [];
        foreach ($filteredRows as $row) {
            $unit = (string) $row['unit_kerja'];
            $unitCounts[$unit] = ($unitCounts[$unit] ?? 0) + 1;
        }

        $selectedLevel = (string) ($filters['level'] ?? '');
        $dinamikaMap = $dataset['dinamika'];
        $activeDinamika = in_array($selectedLevel, [Employee::LEVEL_KARPIM, Employee::LEVEL_KARPEL], true)
            ? ($dinamikaMap[$selectedLevel] ?? $dinamikaMap['all'])
            : $dinamikaMap['all'];

        $selectedWilayah = (string) ($filters['wilayah'] ?? '');
        $karpimCount = 0;
        $karpelCount = 0;
        $menjelangPensiunCount = 0;
        $bupCount = 0;
        $rangkapCount = 0;
        $distinctUnits = [];
        $distinctWilayah = [];
        $filteredUnits = [];
        $distinctRm = [];

        foreach ($allRows as $row) {
            if ($row['level'] === Employee::LEVEL_KARPIM) {
                $karpimCount++;
            } elseif ($row['level'] === Employee::LEVEL_KARPEL) {
                $karpelCount++;
            }
            if ($row['status_kepegawaian'] === self::STATUS_MENJELANG_PENSIUN) {
                $menjelangPensiunCount++;
            } elseif ($row['status_kepegawaian'] === self::STATUS_MELEWATI_BUP) {
                $bupCount++;
            }
            if (filled($row['tugas_rangkap'])) {
                $rangkapCount++;
            }
            if ($row['unit_kerja'] !== '') {
                $distinctUnits[$row['unit_kerja']] = true;
                if ($selectedWilayah === '' || $row['wilayah'] === $selectedWilayah) {
                    $filteredUnits[$row['unit_kerja']] = true;
                }
            }
            if ($row['wilayah'] !== '') {
                $distinctWilayah[$row['wilayah']] = true;
            }
            if (filled($row['rm_level']) && ($selectedLevel === '' || $row['level'] === $selectedLevel)) {
                $distinctRm[(string) $row['rm_level']] = true;
            }
        }

        $rmLevels = array_keys($distinctRm);
        usort($rmLevels, static fn (string $a, string $b): int => Position::rmRank($a) <=> Position::rmRank($b));

        $asOf = Carbon::create($year, $month, 1)->endOfMonth()->startOfDay();

        return [
            'rows' => $filteredRows,
            'kpi' => [
                'total' => count($allRows),
                'filtered' => count($filteredRows),
                'karpim' => $karpimCount,
                'karpel' => $karpelCount,
                'units' => count($distinctUnits),
                'menjelang_pensiun' => $menjelangPensiunCount,
                'bup' => $bupCount,
                'rangkap' => $rangkapCount,
                'dinamika' => $activeDinamika,
            ],
            'unit_summary' => $unitSummary,
            'unit_counts' => $unitCounts,
            'filter_options' => [
                'wilayah' => array_keys($distinctWilayah),
                'units' => array_keys($filteredUnits),
                'rm_levels' => $rmLevels,
            ],
            'meta' => [
                'year' => $year,
                'month' => $month,
                'period_label' => $this->periodLabel($year, $month),
                'short_label' => $this->shortPeriodLabel($year, $month),
                'as_of' => $asOf->toDateString(),
                'state' => $state,
                'period' => $period,
                'missing_history_count' => (int) ($dataset['missing_history_count'] ?? 0),
            ],
        ];
    }

    /**
     * Captures or refreshes a monthly draft snapshot. `$user === null` represents the monthly scheduler ("Sistem").
     *
     * @throws AuthorizationException
     * @throws BezettingPeriodRuleViolationException
     */
    public function capture(int $year, int $month, ?User $user): BezettingPeriod
    {
        $this->authorizeManage($user);
        $this->assertClosable($year, $month);

        // Flush scoped FormasiCatalog and read fresh Position master so snapshots reflect current structure.
        app()->forgetInstance(FormasiCatalog::class);
        $freshPlanning = app(ManPowerPlanningService::class);
        $freshPositions = Position::all()->keyBy('nama');

        $unitMeta = $this->unitMetaMap();
        $dataset = $this->buildLiveDataset($year, $month, $unitMeta, $freshPlanning, $freshPositions);
        $sortedRows = $this->sortRows($dataset['rows'], $unitMeta);

        $summary = [
            'dinamika' => $dataset['dinamika'],
            'missing_history_count' => $dataset['missing_history_count'],
            'total' => count($sortedRows),
        ];

        $periodRowsPayload = array_map(fn (array $row): array => [
            'employee_nik' => $row['nik'],
            'jabatan' => $row['jabatan'],
            'unit_kerja' => $row['unit_kerja'],
            'wilayah' => $row['wilayah'],
            'level' => $row['level'],
            'rm_level' => $row['rm_level'],
            'bidang' => $row['bidang'],
            'golongan' => $row['golongan'],
            'job_grade' => $row['job_grade'],
            'status_penugasan' => $row['status_penugasan'],
            'tugas_rangkap' => $row['tugas_rangkap'],
            'tanggal_dalam_jabatan' => $row['tanggal_dalam_jabatan'],
            'tmt_unit_kerja' => $row['tmt_unit_kerja'],
            'tanggal_mbt' => null,
            'tanggal_pensiun' => $row['tanggal_pensiun'],
            'status_kepegawaian' => $row['status_kepegawaian'],
            'is_overflow' => (bool) $row['is_overflow'],
            'is_sanction' => (bool) $row['is_sanction'],
            'is_ckp' => (bool) ($row['is_ckp'] ?? false),
        ], $sortedRows);

        return DB::transaction(function () use ($year, $month, $user, $summary, $periodRowsPayload): BezettingPeriod {
            $period = $this->locked($year, $month);

            if ($period?->status === BezettingPeriod::STATUS_CLOSED) {
                throw $this->alreadyClosed($year, $month);
            }

            $old = $period ? $this->auditState($period) : null;

            $period = $period ?? new BezettingPeriod(['year' => $year, 'month' => $month, 'revision' => 1]);
            $period->fill([
                'status' => BezettingPeriod::STATUS_DRAFT,
                'summary' => $summary,
                'captured_at' => now(),
                'captured_by' => $user?->id,
            ])->save();

            $period->rows()->delete();
            foreach (array_chunk($periodRowsPayload, 500) as $chunk) {
                $period->rows()->insert(array_map(
                    fn (array $row): array => $row + ['bezetting_period_id' => $period->id],
                    $chunk
                ));
            }

            $this->audit($user, 'bezetting_period.captured', $period, $old, null);

            return $period;
        }, self::TRANSACTION_ATTEMPTS);
    }

    /**
     * Freezes the month immediately prior to `$effectiveDate` before an SK Struktur Organisasi alters
     * master units/positions (DOMAIN.md §3.7). Closed periods and drafts already captured today are left untouched.
     */
    public function freezeBefore(CarbonInterface $effectiveDate, ?User $user): ?BezettingPeriod
    {
        $previous = $effectiveDate->copy()->startOfMonth()->subMonth();
        [$year, $month] = [(int) $previous->year, (int) $previous->month];

        if (! $this->isClosable($year, $month)) {
            return null;
        }

        $period = $this->find($year, $month);
        if ($period?->status === BezettingPeriod::STATUS_CLOSED) {
            return null;
        }
        if ($period?->captured_at?->isToday()) {
            return $period;
        }

        try {
            return $this->capture($year, $month, $user);
        } catch (BezettingPeriodRuleViolationException) {
            return null;
        }
    }

    /**
     * Closes a reviewed draft period. Rejects if the draft changed after the admin opened it (`$expectedCapturedAt`).
     *
     * @throws AuthorizationException
     * @throws BezettingPeriodRuleViolationException
     */
    public function close(int $year, int $month, ?string $note, User $user, ?string $expectedCapturedAt = null): BezettingPeriod
    {
        $this->authorizeManage($user);
        $this->assertClosable($year, $month);

        $note = trim((string) $note);
        if (mb_strlen($note) > self::NOTE_MAX_LENGTH) {
            throw new BezettingPeriodRuleViolationException('Catatan penutupan maksimal '.self::NOTE_MAX_LENGTH.' karakter.');
        }

        return DB::transaction(function () use ($year, $month, $note, $user, $expectedCapturedAt): BezettingPeriod {
            $period = $this->locked($year, $month);

            if ($period === null) {
                throw new BezettingPeriodRuleViolationException('Periode '.$this->shortPeriodLabel($year, $month).' belum memiliki draf.');
            }
            if ($period->status === BezettingPeriod::STATUS_CLOSED) {
                throw $this->alreadyClosed($year, $month);
            }
            if ($expectedCapturedAt !== null && $period->captured_at?->format('Y-m-d H:i:s') !== $expectedCapturedAt) {
                throw new BezettingPeriodRuleViolationException(
                    'Draf periode '.$this->shortPeriodLabel($year, $month).' telah diperbarui setelah Anda membukanya. Tinjau ulang lalu tutup kembali.'
                );
            }

            $old = $this->auditState($period);
            $period->update([
                'status' => BezettingPeriod::STATUS_CLOSED,
                'closed_at' => now(),
                'closed_by' => $user->id,
                'close_note' => $note !== '' ? $note : null,
            ]);

            $this->audit($user, 'bezetting_period.closed', $period, $old, $period->close_note);

            return $period;
        }, self::TRANSACTION_ATTEMPTS);
    }

    /**
     * Reopens a closed period back to draft with an incremented revision; requires a written reason (10–500 chars).
     *
     * @throws AuthorizationException
     * @throws BezettingPeriodRuleViolationException
     */
    public function reopen(int $year, int $month, ?string $reason, User $user): BezettingPeriod
    {
        $this->authorizeManage($user);
        $this->assertClosable($year, $month);

        $reason = trim((string) $reason);
        if (mb_strlen($reason) < self::REASON_MIN_LENGTH) {
            throw new BezettingPeriodRuleViolationException('Alasan membuka kembali wajib diisi minimal '.self::REASON_MIN_LENGTH.' karakter.');
        }
        if (mb_strlen($reason) > self::REASON_MAX_LENGTH) {
            throw new BezettingPeriodRuleViolationException('Alasan membuka kembali maksimal '.self::REASON_MAX_LENGTH.' karakter.');
        }

        return DB::transaction(function () use ($year, $month, $reason, $user): BezettingPeriod {
            $period = $this->locked($year, $month);

            if ($period === null || $period->status !== BezettingPeriod::STATUS_CLOSED) {
                throw new BezettingPeriodRuleViolationException('Periode '.$this->shortPeriodLabel($year, $month).' belum ditutup.');
            }

            $old = $this->auditState($period);
            $period->update([
                'status' => BezettingPeriod::STATUS_DRAFT,
                'revision' => $period->revision + 1,
                'closed_at' => null,
                'closed_by' => null,
                'close_note' => null,
            ]);

            $this->audit($user, 'bezetting_period.reopened', $period, $old, $reason);

            return $period;
        }, self::TRANSACTION_ATTEMPTS);
    }

    /**
     * @return array{rows: list<array<string, mixed>>, dinamika: array<string, array{masuk: int, mutasi: int, keluar: int}>, missing_history_count: int}
     */
    private function loadSnapshotDataset(BezettingPeriod $period): array
    {
        $snapshotRows = $period->rows()->orderBy('id')->get();
        $niks = $snapshotRows->pluck('employee_nik')->unique()->all();

        $employees = $niks !== []
            ? Employee::whereIn('nik', $niks)->get(['nik', 'nama', 'tanggal_lahir', 'tmt_bekerja'])->keyBy('nik')
            : collect();

        $rows = $snapshotRows->map(function (BezettingPeriodRow $row) use ($employees): array {
            $emp = $employees->get($row->employee_nik);

            return [
                'nik' => (string) $row->employee_nik,
                'nama' => $emp?->nama ?? 'Karyawan Diarsipkan',
                'exists_in_employees' => $emp !== null,
                'jabatan' => (string) $row->jabatan,
                'unit_kerja' => (string) $row->unit_kerja,
                'wilayah' => (string) ($row->wilayah ?: self::OTHER_WILAYAH),
                'level' => $row->level,
                'rm_level' => $row->rm_level,
                'bidang' => $row->bidang,
                'golongan' => $row->golongan,
                'job_grade' => $row->job_grade,
                'status_penugasan' => $row->status_penugasan ?: Employee::STATUS_DEFINITIF,
                'tugas_rangkap' => $row->tugas_rangkap,
                'tanggal_dalam_jabatan' => $row->tanggal_dalam_jabatan?->toDateString(),
                'tmt_unit_kerja' => $row->tmt_unit_kerja?->toDateString(),
                'tmt_bekerja' => $emp?->tmt_bekerja?->toDateString(),
                'tanggal_lahir' => $emp?->tanggal_lahir?->toDateString(),
                'tanggal_pensiun' => $row->tanggal_pensiun?->toDateString(),
                'status_kepegawaian' => $row->status_kepegawaian === 'MBT'
                    ? self::STATUS_MENJELANG_PENSIUN
                    : (string) $row->status_kepegawaian,
                'is_overflow' => (bool) $row->is_overflow,
                'is_sanction' => (bool) $row->is_sanction,
                'is_ckp' => (bool) $row->is_ckp || $this->isCkpPosition((string) $row->jabatan, null),
            ];
        })->all();

        $summary = $period->summary ?? [];
        $defaultDinamika = [
            'all' => ['masuk' => 0, 'mutasi' => 0, 'keluar' => 0],
            Employee::LEVEL_KARPIM => ['masuk' => 0, 'mutasi' => 0, 'keluar' => 0],
            Employee::LEVEL_KARPEL => ['masuk' => 0, 'mutasi' => 0, 'keluar' => 0],
        ];

        return [
            'rows' => $rows,
            'dinamika' => $summary['dinamika'] ?? $defaultDinamika,
            'missing_history_count' => (int) ($summary['missing_history_count'] ?? 0),
        ];
    }

    /**
     * @param  array<string, array{wilayah: string, urutan: int}>  $unitMeta
     * @param  Collection<string, Position>  $positions
     * @return array{rows: list<array<string, mixed>>, dinamika: array<string, array{masuk: int, mutasi: int, keluar: int}>, missing_history_count: int}
     */
    private function buildLiveDataset(
        int $year,
        int $month,
        array $unitMeta,
        ManPowerPlanningService $planning,
        Collection $positions,
    ): array {
        $monthStart = Carbon::create($year, $month, 1)->startOfDay();
        $asOf = $monthStart->copy()->endOfMonth()->startOfDay();
        $isCurrentMonth = $monthStart->isSameMonth(now());

        $employees = Employee::orderBy('nik')->get();
        $historiesByNik = JobHistory::query()
            ->applied()
            ->orderBy('tmt_awal')
            ->orderBy('id')
            ->get([
                'id',
                'employee_nik',
                'jabatan',
                'unit_kerja',
                'status_penugasan',
                'level',
                'golongan',
                'job_grade',
                'tmt_awal',
                'tmt_akhir',
                'tanggal_berakhir_sanksi',
                'sumber',
                'jenis_perubahan_terdeteksi',
                'is_applied',
                'deleted_at',
            ])
            ->groupBy('employee_nik');

        $rows = [];
        $missingHistoryCount = 0;

        foreach ($employees as $emp) {
            $tmtBekerja = $emp->tmt_bekerja ? Carbon::parse($emp->tmt_bekerja)->startOfDay() : null;
            if ($tmtBekerja !== null && $tmtBekerja->gt($asOf)) {
                continue;
            }

            $tanggalBerhenti = $emp->tanggal_berhenti ? Carbon::parse($emp->tanggal_berhenti)->startOfDay() : null;
            if ($tanggalBerhenti !== null && $tanggalBerhenti->lte($asOf)) {
                continue;
            }

            $empHistories = $historiesByNik->get((string) $emp->nik, collect());

            if ($isCurrentMonth) {
                $row = $this->buildCurrentMonthRow($emp, $empHistories, $unitMeta, $planning, $positions, $asOf);
                $rows[] = $row;

                continue;
            }

            $row = $this->buildHistoricalMonthRow($emp, $empHistories, $unitMeta, $planning, $positions, $asOf);
            if ($row === null) {
                $missingHistoryCount++;

                continue;
            }

            $rows[] = $row;
        }

        $dinamika = $this->computeMonthlyMovements($employees, $historiesByNik, $monthStart, $asOf);

        return [
            'rows' => $rows,
            'dinamika' => $dinamika,
            'missing_history_count' => $missingHistoryCount,
        ];
    }

    /**
     * @param  Collection<int, JobHistory>  $empHistories
     * @param  array<string, array{wilayah: string, urutan: int}>  $unitMeta
     * @param  Collection<string, Position>  $positions
     * @return array<string, mixed>
     */
    private function buildCurrentMonthRow(
        Employee $emp,
        Collection $empHistories,
        array $unitMeta,
        ManPowerPlanningService $planning,
        Collection $positions,
        Carbon $asOf,
    ): array {
        $jabatan = (string) ($emp->jabatan ?? '');
        $unitKerja = (string) ($emp->unit_kerja ?? '');
        $position = $jabatan !== '' ? $positions->get($jabatan) : null;

        $openHistories = $empHistories->filter(
            fn (JobHistory $h): bool => $h->tmt_akhir === null
                && ($h->tmt_awal === null || Carbon::parse($h->tmt_awal)->startOfDay()->lte($asOf))
        );
        $soleOpen = $openHistories->count() === 1 ? $openHistories->first() : null;
        $soleOpenIsPrimary = $soleOpen !== null
            && $soleOpen->sumber === JobHistory::SUMBER_DATA_AWAL
            && mb_strtolower(trim((string) $soleOpen->jabatan)) === mb_strtolower(trim($jabatan))
            && mb_strtolower(trim((string) $soleOpen->unit_kerja)) === mb_strtolower(trim($unitKerja));

        $concurrent = $openHistories->filter(function (JobHistory $h) use ($soleOpen, $soleOpenIsPrimary): bool {
            if ($soleOpenIsPrimary && $soleOpen !== null && (int) $h->id === (int) $soleOpen->id) {
                return false;
            }

            return $h->isConcurrent();
        });

        $statusPenugasan = (string) ($emp->status_penugasan ?: Employee::STATUS_DEFINITIF);
        if ($soleOpenIsPrimary && $soleOpen !== null && filled($soleOpen->status_penugasan) && $statusPenugasan === Employee::STATUS_DEFINITIF) {
            $statusPenugasan = (string) $soleOpen->status_penugasan;
        }

        $pensiun = $emp->effective_tanggal_pensiun?->copy()->startOfDay();
        $rmLevel = $planning->determineRmLevel($emp, $positions);

        return [
            'nik' => (string) $emp->nik,
            'nama' => (string) $emp->nama,
            'exists_in_employees' => true,
            'jabatan' => $jabatan,
            'unit_kerja' => $unitKerja,
            'wilayah' => $this->resolveWilayah($unitKerja, $unitMeta),
            'level' => $this->resolveStrata($emp->level, $position, $rmLevel),
            'rm_level' => $rmLevel,
            'bidang' => $planning->determineBidang($emp),
            'golongan' => $emp->golongan ? (string) $emp->golongan : null,
            'job_grade' => $emp->job_grade !== null ? (int) $emp->job_grade : null,
            'status_penugasan' => $statusPenugasan,
            'tugas_rangkap' => $this->formatConcurrentDuties($concurrent),
            'tanggal_dalam_jabatan' => $emp->tanggal_dalam_jabatan?->toDateString(),
            'tmt_unit_kerja' => $emp->tmt_unit_kerja?->toDateString(),
            'tmt_bekerja' => $emp->tmt_bekerja?->toDateString(),
            'tanggal_lahir' => $emp->tanggal_lahir?->toDateString(),
            'tanggal_pensiun' => $pensiun?->toDateString(),
            'status_kepegawaian' => $this->resolveEmploymentStatus($pensiun, $asOf),
            'is_overflow' => $this->isOverflowPosition($jabatan, $position),
            'is_sanction' => $statusPenugasan === Employee::STATUS_DIPERBANTUKAN
                || (bool) $position?->is_diperban
                || ($emp->tanggal_berakhir_sanksi !== null && $emp->tanggal_berakhir_sanksi->copy()->startOfDay()->gte($asOf)),
            'is_ckp' => $this->isCkpPosition($jabatan, $position),
        ];
    }

    /**
     * Reconstructs one employee's position as of `$asOf` strictly from applied `job_histories`.
     * Returns null when the employee has no recorded career history covering `$asOf`.
     *
     * @param  Collection<int, JobHistory>  $empHistories
     * @param  array<string, array{wilayah: string, urutan: int}>  $unitMeta
     * @param  Collection<string, Position>  $positions
     * @return array<string, mixed>|null
     */
    private function buildHistoricalMonthRow(
        Employee $emp,
        Collection $empHistories,
        array $unitMeta,
        ManPowerPlanningService $planning,
        Collection $positions,
        Carbon $asOf,
    ): ?array {
        $covering = $empHistories->filter(function (JobHistory $row) use ($asOf): bool {
            if ($row->tmt_awal === null) {
                return false;
            }

            $start = Carbon::parse($row->tmt_awal)->startOfDay();
            $end = $row->tmt_akhir ? Carbon::parse($row->tmt_akhir)->startOfDay() : null;

            if ($end !== null && $end->lt($start)) {
                $end = $start;
            }

            return $start->lte($asOf) && ($end === null || $end->gte($asOf));
        });

        if ($covering->isEmpty()) {
            return null;
        }

        $primaryRows = $covering->filter(fn (JobHistory $row): bool => ! $row->isConcurrent());
        $candidates = $primaryRows->isNotEmpty() ? $primaryRows : $covering;

        /** @var JobHistory $winner */
        $winner = $candidates->sort(function (JobHistory $a, JobHistory $b): int {
            $startA = Carbon::parse($a->tmt_awal)->startOfDay()->getTimestamp();
            $startB = Carbon::parse($b->tmt_awal)->startOfDay()->getTimestamp();

            if ($startA !== $startB) {
                return $startB <=> $startA;
            }

            return (int) $b->id <=> (int) $a->id;
        })->first();

        $concurrentRows = $covering->filter(fn (JobHistory $row): bool => (int) $row->id !== (int) $winner->id && $row->isConcurrent());

        $jabatan = (string) ($winner->jabatan ?? '');
        $unitKerja = (string) ($winner->unit_kerja ?? '');
        $position = $jabatan !== '' ? $positions->get($jabatan) : null;
        $golongan = $winner->golongan ? (string) $winner->golongan : ($emp->golongan ? (string) $emp->golongan : null);
        $jobGrade = $winner->job_grade !== null ? (int) $winner->job_grade : ($emp->job_grade !== null ? (int) $emp->job_grade : null);
        $level = $winner->level ?: ($position?->level ?: $emp->level);
        $statusPenugasan = (string) ($winner->status_penugasan ?: Employee::STATUS_DEFINITIF);

        $synthetic = new Employee([
            'jabatan' => $jabatan,
            'unit_kerja' => $unitKerja,
            'level' => $level,
            'golongan' => $golongan,
            'job_grade' => $jobGrade,
            'rm_level' => null,
        ]);

        $rmLevel = $jabatan !== '' ? $planning->determineRmLevel($synthetic, $positions) : null;
        $bidang = $jabatan !== '' ? $planning->determineBidang($synthetic) : null;

        $tmtJabatan = $winner->tmt_awal ? Carbon::parse($winner->tmt_awal)->toDateString() : null;
        $tmtUnit = $this->deriveUnitTmtAsOf($emp, $empHistories, $winner, $unitKerja, $asOf);

        $pensiun = $emp->effective_tanggal_pensiun?->copy()->startOfDay();

        return [
            'nik' => (string) $emp->nik,
            'nama' => (string) $emp->nama,
            'exists_in_employees' => true,
            'jabatan' => $jabatan,
            'unit_kerja' => $unitKerja,
            'wilayah' => $this->resolveWilayah($unitKerja, $unitMeta),
            'level' => $this->resolveStrata($level, $position, $rmLevel),
            'rm_level' => $rmLevel,
            'bidang' => $bidang,
            'golongan' => $golongan,
            'job_grade' => $jobGrade,
            'status_penugasan' => $statusPenugasan,
            'tugas_rangkap' => $this->formatConcurrentDuties($concurrentRows),
            'tanggal_dalam_jabatan' => $tmtJabatan,
            'tmt_unit_kerja' => $tmtUnit,
            'tmt_bekerja' => $emp->tmt_bekerja?->toDateString(),
            'tanggal_lahir' => $emp->tanggal_lahir?->toDateString(),
            'tanggal_pensiun' => $pensiun?->toDateString(),
            'status_kepegawaian' => $this->resolveEmploymentStatus($pensiun, $asOf),
            'is_overflow' => $this->isOverflowPosition($jabatan, $position),
            'is_sanction' => $statusPenugasan === Employee::STATUS_DIPERBANTUKAN
                || (bool) $position?->is_diperban
                || ($winner->tanggal_berakhir_sanksi !== null && Carbon::parse($winner->tanggal_berakhir_sanksi)->startOfDay()->gte($asOf)),
            'is_ckp' => $this->isCkpPosition($jabatan, $position),
        ];
    }

    /**
     * Walks backwards through contiguous primary career rows in the same unit up to `$winner`,
     * also honoring `$emp->tmt_unit_kerja` when it belongs to the same unit on or before `$asOf`.
     *
     * @param  Collection<int, JobHistory>  $empHistories
     */
    private function deriveUnitTmtAsOf(
        Employee $emp,
        Collection $empHistories,
        JobHistory $winner,
        string $unitKerja,
        Carbon $asOf,
    ): ?string {
        if ($unitKerja === '' || $winner->tmt_awal === null) {
            return null;
        }

        $winnerStart = Carbon::parse($winner->tmt_awal)->startOfDay();
        $primaryUpToWinner = $empHistories
            ->filter(function (JobHistory $h) use ($winnerStart, $winner): bool {
                if ($h->isConcurrent() || $h->tmt_awal === null) {
                    return false;
                }

                $rowStart = Carbon::parse($h->tmt_awal)->startOfDay();

                return $rowStart->lt($winnerStart)
                    || ($rowStart->equalTo($winnerStart) && (int) $h->id <= (int) $winner->id);
            })
            ->sortByDesc(fn (JobHistory $h): string => Carbon::parse($h->tmt_awal)->toDateString().'-'.str_pad((string) $h->id, 10, '0', STR_PAD_LEFT))
            ->values();

        $earliestInUnit = Carbon::parse($winner->tmt_awal)->startOfDay();
        foreach ($primaryUpToWinner as $row) {
            if ((string) ($row->unit_kerja ?? '') !== $unitKerja) {
                break;
            }
            $rowStart = Carbon::parse($row->tmt_awal)->startOfDay();
            if ($rowStart->lt($earliestInUnit)) {
                $earliestInUnit = $rowStart;
            }
        }

        if ((string) ($emp->unit_kerja ?? '') === $unitKerja && $emp->tmt_unit_kerja !== null) {
            $empTmtUnit = Carbon::parse($emp->tmt_unit_kerja)->startOfDay();
            if ($empTmtUnit->lte($asOf) && $empTmtUnit->lt($earliestInUnit)) {
                $earliestInUnit = $empTmtUnit;
            }
        }

        return $earliestInUnit->toDateString();
    }

    /**
     * @param  Collection<int, Employee>  $employees
     * @param  Collection<string, Collection<int, JobHistory>>  $historiesByNik
     * @return array<string, array{masuk: int, mutasi: int, keluar: int}>
     */
    private function computeMonthlyMovements(
        Collection $employees,
        Collection $historiesByNik,
        Carbon $monthStart,
        Carbon $asOf,
    ): array {
        $counts = [
            'all' => ['masuk' => 0, 'mutasi' => 0, 'keluar' => 0],
            Employee::LEVEL_KARPIM => ['masuk' => 0, 'mutasi' => 0, 'keluar' => 0],
            Employee::LEVEL_KARPEL => ['masuk' => 0, 'mutasi' => 0, 'keluar' => 0],
        ];

        $empByNik = $employees->keyBy('nik');

        foreach ($employees as $emp) {
            $strata = $emp->level === Employee::LEVEL_KARPEL ? Employee::LEVEL_KARPEL : Employee::LEVEL_KARPIM;

            if ($emp->tmt_bekerja !== null) {
                $tmt = Carbon::parse($emp->tmt_bekerja)->startOfDay();
                if ($tmt->betweenIncluded($monthStart, $asOf)) {
                    $counts['all']['masuk']++;
                    $counts[$strata]['masuk']++;
                }
            }

            if ($emp->tanggal_berhenti !== null) {
                $berhenti = Carbon::parse($emp->tanggal_berhenti)->startOfDay();
                if ($berhenti->betweenIncluded($monthStart, $asOf)) {
                    $counts['all']['keluar']++;
                    $counts[$strata]['keluar']++;
                }
            }
        }

        $mutatedByStrata = [
            'all' => [],
            Employee::LEVEL_KARPIM => [],
            Employee::LEVEL_KARPEL => [],
        ];

        foreach ($historiesByNik as $nik => $histories) {
            foreach ($histories as $row) {
                if ($row->sumber !== JobHistory::SUMBER_MUTASI || $row->tmt_awal === null) {
                    continue;
                }
                $tmt = Carbon::parse($row->tmt_awal)->startOfDay();
                if (! $tmt->betweenIncluded($monthStart, $asOf)) {
                    continue;
                }

                $emp = $empByNik->get((string) $nik);
                $strata = ($row->level ?: $emp?->level) === Employee::LEVEL_KARPEL
                    ? Employee::LEVEL_KARPEL
                    : Employee::LEVEL_KARPIM;

                $mutatedByStrata['all'][(string) $nik] = true;
                $mutatedByStrata[$strata][(string) $nik] = true;
            }
        }

        $counts['all']['mutasi'] = count($mutatedByStrata['all']);
        $counts[Employee::LEVEL_KARPIM]['mutasi'] = count($mutatedByStrata[Employee::LEVEL_KARPIM]);
        $counts[Employee::LEVEL_KARPEL]['mutasi'] = count($mutatedByStrata[Employee::LEVEL_KARPEL]);

        return $counts;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, array{wilayah: string, urutan: int}>  $unitMeta
     * @return list<array<string, mixed>>
     */
    private function sortRows(array $rows, array $unitMeta): array
    {
        $wilayahOrder = array_flip(Unit::WILAYAH_LIST);

        usort($rows, function (array $a, array $b) use ($wilayahOrder, $unitMeta): int {
            $wilA = $wilayahOrder[$a['wilayah']] ?? 99;
            $wilB = $wilayahOrder[$b['wilayah']] ?? 99;
            if ($wilA !== $wilB) {
                return $wilA <=> $wilB;
            }

            $urutanA = $unitMeta[$a['unit_kerja']]['urutan'] ?? 9999;
            $urutanB = $unitMeta[$b['unit_kerja']]['urutan'] ?? 9999;
            if ($urutanA !== $urutanB) {
                return $urutanA <=> $urutanB;
            }

            $unitCmp = strcmp((string) $a['unit_kerja'], (string) $b['unit_kerja']);
            if ($unitCmp !== 0) {
                return $unitCmp;
            }

            $strataA = $a['level'] === Employee::LEVEL_KARPIM ? (! empty($a['is_ckp']) ? 1 : 0) : 2;
            $strataB = $b['level'] === Employee::LEVEL_KARPIM ? (! empty($b['is_ckp']) ? 1 : 0) : 2;
            if ($strataA !== $strataB) {
                return $strataA <=> $strataB;
            }

            $rmA = Position::rmRank($a['rm_level']);
            $rmB = Position::rmRank($b['rm_level']);
            if ($rmA !== $rmB) {
                return $rmA <=> $rmB;
            }

            $golA = Golongan::rank($a['golongan']);
            $golB = Golongan::rank($b['golongan']);
            if ($golA !== $golB) {
                return $golB <=> $golA;
            }

            return strcasecmp((string) $a['nama'], (string) $b['nama']);
        });

        return $rows;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    private function applyFilters(array $rows, array $filters): array
    {
        $level = (string) ($filters['level'] ?? '');
        $wilayah = (string) ($filters['wilayah'] ?? '');
        $unitKerja = (string) ($filters['unit_kerja'] ?? '');
        $bidang = (string) ($filters['bidang'] ?? '');
        $rmLevel = (string) ($filters['rm_level'] ?? '');
        $statusKhusus = (string) ($filters['status_khusus'] ?? '');
        $search = mb_strtolower(trim((string) ($filters['search'] ?? '')));

        return array_values(array_filter($rows, function (array $row) use ($level, $wilayah, $unitKerja, $bidang, $rmLevel, $statusKhusus, $search): bool {
            if ($level === Employee::LEVEL_KARPIM && $row['level'] !== Employee::LEVEL_KARPIM && empty($row['is_ckp'])) {
                return false;
            }
            if ($level === Employee::LEVEL_KARPEL && $row['level'] !== Employee::LEVEL_KARPEL) {
                return false;
            }
            if ($wilayah !== '' && $row['wilayah'] !== $wilayah) {
                return false;
            }
            if ($unitKerja !== '' && $row['unit_kerja'] !== $unitKerja) {
                return false;
            }
            if ($bidang !== '' && $row['bidang'] !== $bidang) {
                return false;
            }
            if ($rmLevel !== '' && $row['rm_level'] !== $rmLevel) {
                return false;
            }
            if ($statusKhusus === 'menjelang_pensiun' && $row['status_kepegawaian'] !== self::STATUS_MENJELANG_PENSIUN) {
                return false;
            }
            if ($statusKhusus === 'bup' && $row['status_kepegawaian'] !== self::STATUS_MELEWATI_BUP) {
                return false;
            }
            if ($statusKhusus === 'rangkap' && blank($row['tugas_rangkap'])) {
                return false;
            }
            if ($statusKhusus === 'ckp' && empty($row['is_ckp'])) {
                return false;
            }
            if ($search !== '' && ! SearchTerms::matchesAll($search, [
                $row['nik'] ?? '',
                $row['nama'] ?? '',
                $row['jabatan'] ?? '',
                $row['unit_kerja'] ?? '',
            ])) {
                return false;
            }

            return true;
        }));
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, array{wilayah: string, urutan: int}>  $unitMeta
     * @return array{groups: list<array<string, mixed>>, units: list<array<string, mixed>>, grand_total: array<string, int>}
     */
    private function buildUnitSummary(array $rows, array $unitMeta): array
    {
        $byUnit = [];
        foreach ($rows as $row) {
            $unit = (string) ($row['unit_kerja'] ?: 'Tanpa Unit Kerja');
            $wilayah = (string) ($row['wilayah'] ?: self::OTHER_WILAYAH);
            $key = "{$wilayah}|{$unit}";

            if (! isset($byUnit[$key])) {
                $byUnit[$key] = $this->emptySummaryCounters() + [
                    'wilayah' => $wilayah,
                    'unit_kerja' => $unit,
                    '_urutan' => $unitMeta[$unit]['urutan'] ?? 9999,
                ];
            }

            $this->accumulateSummaryCounters($byUnit[$key], $row);
        }

        $wilayahOrder = array_flip(Unit::WILAYAH_LIST);
        $unitsList = array_values($byUnit);
        usort($unitsList, function (array $a, array $b) use ($wilayahOrder): int {
            $wilA = $wilayahOrder[$a['wilayah']] ?? 99;
            $wilB = $wilayahOrder[$b['wilayah']] ?? 99;
            if ($wilA !== $wilB) {
                return $wilA <=> $wilB;
            }
            if ($a['_urutan'] !== $b['_urutan']) {
                return $a['_urutan'] <=> $b['_urutan'];
            }

            return strcmp((string) $a['unit_kerja'], (string) $b['unit_kerja']);
        });

        $groupsMap = [];
        $grandTotal = $this->emptySummaryCounters();

        foreach ($unitsList as $unitRow) {
            unset($unitRow['_urutan']);
            $wilayah = $unitRow['wilayah'];
            if (! isset($groupsMap[$wilayah])) {
                $groupsMap[$wilayah] = [
                    'wilayah' => $wilayah,
                    'units' => [],
                    'subtotal' => $this->emptySummaryCounters(),
                ];
            }
            $groupsMap[$wilayah]['units'][] = $unitRow;
            foreach (array_keys($this->emptySummaryCounters()) as $metric) {
                $groupsMap[$wilayah]['subtotal'][$metric] += $unitRow[$metric];
                $grandTotal[$metric] += $unitRow[$metric];
            }
        }

        $cleanUnits = array_map(function (array $unitRow): array {
            unset($unitRow['_urutan']);

            return $unitRow;
        }, $unitsList);

        return [
            'groups' => array_values($groupsMap),
            'units' => $cleanUnits,
            'grand_total' => $grandTotal,
        ];
    }

    /** @return array<string, int> */
    private function emptySummaryCounters(): array
    {
        return [
            'rm1' => 0,
            'rm2' => 0,
            'rm3' => 0,
            'karpim' => 0,
            'karpel' => 0,
            'keu' => 0,
            'tan' => 0,
            'tek' => 0,
            'umu' => 0,
            'rangkap' => 0,
            'menjelang_pensiun' => 0,
            'total' => 0,
        ];
    }

    /**
     * @param  array<string, mixed>  $bucket
     * @param  array<string, mixed>  $row
     */
    private function accumulateSummaryCounters(array &$bucket, array $row): void
    {
        $bucket['total']++;

        match ($row['rm_level']) {
            'RM-1' => $bucket['rm1']++,
            'RM-2' => $bucket['rm2']++,
            'RM-3' => $bucket['rm3']++,
            default => null,
        };

        if ($row['level'] === Employee::LEVEL_KARPIM) {
            $bucket['karpim']++;
        } elseif ($row['level'] === Employee::LEVEL_KARPEL) {
            $bucket['karpel']++;
        }

        match ($row['bidang']) {
            'KEU' => $bucket['keu']++,
            'TAN' => $bucket['tan']++,
            'TEK' => $bucket['tek']++,
            'UMU' => $bucket['umu']++,
            default => null,
        };

        if (filled($row['tugas_rangkap'])) {
            $bucket['rangkap']++;
        }
        if ($row['status_kepegawaian'] === self::STATUS_MENJELANG_PENSIUN) {
            $bucket['menjelang_pensiun']++;
        }
    }

    /**
     * @return array<string, array{wilayah: string, urutan: int}>
     */
    private function unitMetaMap(): array
    {
        $map = [];

        foreach (Employee::GROUPED_UNITS as $wilayah => $unitNames) {
            foreach ($unitNames as $idx => $name) {
                $map[$name] = ['wilayah' => $wilayah, 'urutan' => 1000 + $idx];
            }
        }

        foreach (Unit::orderBy('urutan')->orderBy('nama')->get(['nama', 'wilayah', 'urutan']) as $unit) {
            $map[(string) $unit->nama] = [
                'wilayah' => (string) ($unit->wilayah ?: self::OTHER_WILAYAH),
                'urutan' => (int) ($unit->urutan ?? 500),
            ];
        }

        return $map;
    }

    /**
     * @param  array<string, array{wilayah: string, urutan: int}>  $unitMeta
     */
    private function resolveWilayah(string $unitKerja, array $unitMeta): string
    {
        return $unitMeta[$unitKerja]['wilayah'] ?? self::OTHER_WILAYAH;
    }

    private function resolveStrata(?string $explicitLevel, ?Position $position, ?string $rmLevel): string
    {
        if (in_array($explicitLevel, [Employee::LEVEL_KARPIM, Employee::LEVEL_KARPEL], true)) {
            return $explicitLevel;
        }
        if ($position && in_array($position->level, [Employee::LEVEL_KARPIM, Employee::LEVEL_KARPEL], true)) {
            return $position->level;
        }
        if (in_array($rmLevel, Position::KARPEL_RM_LEVELS, true)) {
            return Employee::LEVEL_KARPEL;
        }

        return Employee::LEVEL_KARPIM;
    }

    private function resolveEmploymentStatus(?Carbon $pensiun, Carbon $asOf): string
    {
        if ($pensiun !== null && $pensiun->lte($asOf)) {
            return self::STATUS_MELEWATI_BUP;
        }
        if ($pensiun !== null && $pensiun->lte($asOf->copy()->addMonthsNoOverflow(KepegawaianPolicy::PENSIUN_PERINGATAN_BULAN))) {
            return self::STATUS_MENJELANG_PENSIUN;
        }

        return self::STATUS_AKTIF;
    }

    private function isCkpPosition(string $jabatan, ?Position $position): bool
    {
        if ((bool) $position?->is_ckp) {
            return true;
        }

        if ($position === null && $jabatan !== '') {
            return preg_match('/\bCKP\b|Calon Karyawan Pimpinan/i', $jabatan) === 1;
        }

        return false;
    }

    private function isOverflowPosition(string $jabatan, ?Position $position): bool
    {
        if ($jabatan === '' || $this->isCkpPosition($jabatan, $position)) {
            return false;
        }
        if (str_contains($jabatan, 'Advisor')) {
            return true;
        }

        return $position ? ($position->is_overflow && ! $position->is_diperban) : false;
    }

    /** @param  Collection<int, JobHistory>  $rows */
    private function formatConcurrentDuties(Collection $rows): ?string
    {
        if ($rows->isEmpty()) {
            return null;
        }

        $items = [];
        foreach ($rows as $row) {
            $status = Employee::assignmentStatusBadge($row->status_penugasan ?: Employee::STATUS_PLT);
            $unit = filled($row->unit_kerja) ? " — {$row->unit_kerja}" : '';
            $items[] = "[{$status}] {$row->jabatan}{$unit}";
        }

        return implode('; ', array_values(array_unique($items)));
    }

    /** Enforces permission check inside the service boundary so non-Livewire callers are guarded (SECURITY.md §5.6c). */
    private function authorizeManage(?User $user): void
    {
        if ($user !== null && ! Gate::forUser($user)->allows(HrisPermission::KARYAWAN_MANAGE)) {
            throw new AuthorizationException('Anda tidak memiliki izin mengelola periode Bezetting.');
        }
    }

    private function assertSelectablePeriod(int $year, int $month): void
    {
        if ($year < self::MIN_YEAR || $month < 1 || $month > 12) {
            throw new BezettingPeriodRuleViolationException('Periode bulan atau tahun Bezetting tidak valid.');
        }

        if (Carbon::create($year, $month, 1)->startOfMonth()->gt(now()->startOfMonth())) {
            throw new BezettingPeriodRuleViolationException('Periode mendatang belum dapat ditampilkan pada rekap Bezetting.');
        }
    }

    private function assertClosable(int $year, int $month): void
    {
        $this->assertSelectablePeriod($year, $month);

        if (! $this->isClosable($year, $month)) {
            throw new BezettingPeriodRuleViolationException('Periode berjalan atau mendatang belum dapat direkam atau ditutup.');
        }
    }

    private function locked(int $year, int $month): ?BezettingPeriod
    {
        return BezettingPeriod::where('year', $year)->where('month', $month)->lockForUpdate()->first();
    }

    private function alreadyClosed(int $year, int $month): BezettingPeriodRuleViolationException
    {
        return new BezettingPeriodRuleViolationException('Periode '.$this->shortPeriodLabel($year, $month).' sudah ditutup. Buka kembali terlebih dulu.');
    }

    /** @return array{status: string, revision: int} */
    private function auditState(BezettingPeriod $period): array
    {
        return ['status' => $period->status, 'revision' => $period->revision];
    }

    private function audit(?User $user, string $action, BezettingPeriod $period, ?array $old, ?string $reason): void
    {
        MasterAuditLog::record(
            $user,
            $action,
            self::ENTITY_TYPE,
            $period->id,
            'Periode Bezetting '.$this->shortPeriodLabel($period->year, $period->month),
            $old,
            $this->auditState($period),
            $reason
        );
    }
}
