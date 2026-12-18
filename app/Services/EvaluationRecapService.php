<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\EmployeeAssessment;
use App\Models\Evaluation;
use App\Models\Position;
use App\Services\Formasi\FormasiCatalog;
use App\Support\NikMasker;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Layanan analitik manajemen kinerja, Matriks Talenta 9-Box Holding Perkebunan (BOD-1 s.d. BOD-3),
 * resolusi tahun sumber (carry-forward Kinerja & CLI), sebaran Bidang Fungsional & RM Band Karpim,
 * serta kepatuhan masa berlaku Asesmen Kompetensi Karpim.
 */
class EvaluationRecapService
{
    public const BENCH_SOURCE_RM_LEVELS = ['RM-1', 'RM-2'];

    public const BENCH_QUALIFYING_BOXES = ['I', 'II', 'III', 'IV'];

    public const BENCH_THRESHOLD_HEALTHY = 2.0;

    public const BENCH_THRESHOLD_MODERATE = 1.0;

    public const BENCH_STATUS_HEALTHY = 'healthy';

    public const BENCH_STATUS_MODERATE = 'moderate';

    public const BENCH_STATUS_CRITICAL = 'critical';

    public const BENCH_STATUS_NO_FORMATION = 'no_formation';

    public function __construct(
        private ?ManPowerPlanningService $planning = null,
        private ?TalentMatrixService $talentMatrix = null,
        private ?FormasiCatalog $formasiCatalog = null,
    ) {
        $this->planning ??= app(ManPowerPlanningService::class);
        $this->talentMatrix ??= app(TalentMatrixService::class);
        $this->formasiCatalog ??= app(FormasiCatalog::class);
    }

    /**
     * Daftar tahun evaluasi yang tersedia di basis data.
     * Menambahkan tahun berjalan apabila data tahun sebelumnya tersedia (untuk proyeksi carry-forward).
     *
     * @return list<int>
     */
    public function availableYears(): array
    {
        $years = Evaluation::query()
            ->select('tahun')
            ->distinct()
            ->orderByDesc('tahun')
            ->pluck('tahun')
            ->map(fn ($year): int => (int) $year)
            ->values()
            ->all();

        $currentYear = (int) now()->year;
        if ($years === []) {
            return [$currentYear];
        }

        if (! in_array($currentYear, $years, true) && in_array($currentYear - 1, $years, true)) {
            array_unshift($years, $currentYear);
        }

        return $years;
    }

    /**
     * Tentukan tahun sumber skor kinerja untuk tahun target 9-Box:
     * pakai tahun target bila siklusnya tersedia, atau carry-forward hingga PERF_CARRY_FORWARD_YEARS tahun ke belakang.
     *
     * @return array{year: int, is_carry_forward: bool}
     */
    public function resolvePerformanceSourceYear(int $targetYear): array
    {
        if ($this->scopedEvaluationsQuery($targetYear, null, null)->exists()) {
            return ['year' => $targetYear, 'is_carry_forward' => false];
        }

        for ($offset = 1; $offset <= TalentMatrixService::PERF_CARRY_FORWARD_YEARS; $offset++) {
            $candidate = $targetYear - $offset;
            if ($this->scopedEvaluationsQuery($candidate, null, null)->exists()) {
                return ['year' => $candidate, 'is_carry_forward' => true];
            }
        }

        return ['year' => $targetYear, 'is_carry_forward' => false];
    }

    /**
     * Tentukan satu tahun sumber skor CLI untuk tahun target 9-Box (satu angkatan seragam):
     * pakai tahun target bila ada data CLI Karpim, atau tahun CLI terbaru dalam jendela CLI_VALIDITY_YEARS.
     *
     * @return array{year: ?int, is_carry_forward: bool}
     */
    public function resolveCliSourceYear(int $targetYear): array
    {
        for ($offset = 0; $offset <= TalentMatrixService::CLI_VALIDITY_YEARS; $offset++) {
            $candidate = $targetYear - $offset;
            if ($this->scopedEvaluationsQuery($candidate, null, null)->whereNotNull('skor_cli_9box')->exists()) {
                return [
                    'year' => $candidate,
                    'is_carry_forward' => $candidate !== $targetYear,
                ];
            }
        }

        return [
            'year' => null,
            'is_carry_forward' => false,
        ];
    }

    /**
     * Kembalikan daftar ID evaluasi yang cocok dengan kuadran Romawi (I–IX) atau status N/A
     * menggunakan resolusi carry-forward yang identik dengan Matriks 9-Box.
     *
     * @return array{perf_source_year: int, ids: list<int>}
     */
    public function matchingEvaluationIdsForBox(int $targetYear, string $box, ?string $bidang = null, ?string $rmLevel = null): array
    {
        $resolved = $this->resolveYearEvaluations($targetYear, $bidang, $rmLevel);
        $ids = [];

        foreach ($resolved['evaluations'] as $evaluation) {
            $roman = $resolved['roman_by_id'][$evaluation->id] ?? null;
            if ($box === 'NA') {
                if ($roman === null) {
                    $ids[] = (int) $evaluation->id;
                }
            } elseif ($roman === $box) {
                $ids[] = (int) $evaluation->id;
            }
        }

        return [
            'perf_source_year' => $resolved['perf_source']['year'],
            'ids' => $ids,
        ];
    }

    /**
     * Selesaikan nilai CLI efektif dan hasil kuadran 9-Box (termasuk nilai CLI referensi tahun sebelumnya)
     * untuk sekumpulan baris Evaluation yang ditampilkan pada tabel detail.
     *
     * @param  Collection<int, Evaluation>  $evaluations
     * @return array<int, array{
     *     cli_score: ?float,
     *     cli_source_year: ?int,
     *     cli_is_carry_forward: bool,
     *     roman: ?string,
     *     category: ?string,
     *     is_computed: bool
     * }>
     */
    public function resolveEffectiveDisplayForEvaluations(Collection $evaluations, ?int $targetYearOverride = null): array
    {
        if ($evaluations->isEmpty()) {
            return [];
        }

        $cliCacheByYear = [];
        $niks = $evaluations->pluck('employee_nik')->unique()->values()->all();
        $result = [];

        foreach ($evaluations->groupBy(fn (Evaluation $e): int => $targetYearOverride ?? (int) $e->tahun) as $targetYear => $group) {
            $cliSource = $this->resolveCliSourceYear((int) $targetYear);
            $cliYear = $cliSource['year'];

            if ($cliYear !== null && ! array_key_exists($cliYear, $cliCacheByYear)) {
                $cliCacheByYear[$cliYear] = Evaluation::query()
                    ->whereIn('employee_nik', $niks)
                    ->where('tahun', $cliYear)
                    ->whereNotNull('skor_cli_9box')
                    ->pluck('skor_cli_9box', 'employee_nik')
                    ->map(fn ($v): float => (float) $v)
                    ->all();
            }

            $cliMap = $cliYear !== null ? ($cliCacheByYear[$cliYear] ?? []) : [];

            foreach ($group as $evaluation) {
                $perf = $evaluation->skor_smkbk_9box !== null ? (float) $evaluation->skor_smkbk_9box : null;
                $isKarpim = in_array((string) $evaluation->rm_level, Position::KARPIM_RM_LEVELS, true)
                    || ($evaluation->rm_level === null && $evaluation->employee?->level === Employee::LEVEL_KARPIM);
                $useOwnCli = $evaluation->skor_cli_9box !== null
                    && ($targetYearOverride === null || $targetYearOverride === (int) $evaluation->tahun);

                if ($useOwnCli) {
                    $cliScore = (float) $evaluation->skor_cli_9box;
                    $resolvedCliYear = (int) $evaluation->tahun;
                    $isCarryForward = false;
                } elseif ($isKarpim) {
                    $cliScore = $cliMap[$evaluation->employee_nik] ?? null;
                    $resolvedCliYear = $cliScore !== null ? $cliYear : null;
                    $isCarryForward = $cliScore !== null && $cliYear !== (int) $evaluation->tahun;
                } else {
                    $cliScore = null;
                    $resolvedCliYear = null;
                    $isCarryForward = false;
                }

                $mapped = $this->talentMatrix->mapScores($perf, $cliScore);

                $result[(int) $evaluation->id] = [
                    'cli_score' => $cliScore,
                    'cli_source_year' => $resolvedCliYear,
                    'cli_is_carry_forward' => $isCarryForward,
                    'roman' => $mapped['roman'] ?? null,
                    'category' => $mapped['category'] ?? null,
                    'is_computed' => $mapped !== null,
                ];
            }
        }

        return $result;
    }

    /**
     * Ringkasan KPI kinerja, distribusi Matriks Talenta 9-Box Romawi (I–IX) untuk Karpim (BOD-1 s.d. BOD-3),
     * resolusi carry-forward Kinerja & CLI, status N/A, perbandingan YoY, serta sebaran Bidang & RM Band.
     *
     * @return array<string, mixed>
     */
    public function talentOverview(int $year, ?string $bidang = null, ?string $rmLevel = null): array
    {
        $headcount = Employee::activeHeadcountBreakdown();
        $activeHeadcount = $headcount['total'];

        $eligibleNiks = $this->eligibleActiveKarpimNiks($bidang, $rmLevel);
        $eligibleHeadcount = count($eligibleNiks);

        $resolved = $this->resolveYearEvaluations($year, $bidang, $rmLevel);
        $evaluations = $resolved['evaluations'];
        $romanById = $resolved['roman_by_id'];
        $effectiveCliById = $resolved['effective_cli_by_id'];
        $perfSource = $resolved['perf_source'];

        $totalEvaluated = $evaluations->count();
        $activeEvaluatedCount = $eligibleHeadcount > 0
            ? $evaluations->whereIn('employee_nik', $eligibleNiks)->count()
            : 0;

        $boxCounts = array_fill_keys(array_keys(TalentMatrixService::NINE_BOX_DEFINITIONS), 0);
        $categorizedCount = 0;

        foreach ($romanById as $roman) {
            if ($roman !== null) {
                $boxCounts[$roman]++;
                $categorizedCount++;
            }
        }

        $naCount = $totalEvaluated - $categorizedCount;
        $talentPoolCount = $boxCounts['I'] + $boxCounts['II'] + $boxCounts['III'] + $boxCounts['IV'];
        $solidCount = $boxCounts['VII'] + $boxCounts['VIII'];
        $pembinaanCount = $boxCounts['V'] + $boxCounts['VI'] + $boxCounts['IX'];

        $perfScores = $evaluations->pluck('skor_smkbk_9box')->filter(fn ($v): bool => $v !== null);
        $cliScores = collect($effectiveCliById)->filter(fn ($v): bool => $v !== null);

        $avgPerformance = $perfScores->isNotEmpty() ? round((float) $perfScores->avg(), 2) : null;
        $avgCli = $cliScores->isNotEmpty() ? round((float) $cliScores->avg(), 2) : null;
        $talentPoolRate = $categorizedCount > 0 ? round(($talentPoolCount / $categorizedCount) * 100, 1) : 0.0;
        $pembinaanRate = $categorizedCount > 0 ? round(($pembinaanCount / $categorizedCount) * 100, 1) : 0.0;

        $matrix = [];
        foreach (TalentMatrixService::MATRIX_ROWS as $spec) {
            $cells = [];
            foreach ($spec['boxes'] as $roman) {
                $meta = TalentMatrixService::NINE_BOX_DEFINITIONS[$roman];
                $count = $boxCounts[$roman];
                $cells[] = [
                    'roman' => $roman,
                    'box' => $roman,
                    'category' => $meta['category'],
                    'title' => $meta['category'],
                    'meaning' => $meta['meaning'],
                    'group' => $meta['group'],
                    'perf_band' => $meta['perf_band'],
                    'cap_band' => $meta['cap_band'],
                    'count' => $count,
                    'percentage' => $categorizedCount > 0 ? round(($count / $categorizedCount) * 100, 1) : 0.0,
                    'cell_class' => $meta['cell_class'],
                ];
            }
            $matrix[] = [
                'row_label' => $spec['row_label'],
                'sub_label' => $spec['sub_label'],
                'cells' => $cells,
            ];
        }

        $byBox = [];
        foreach (TalentMatrixService::NINE_BOX_DEFINITIONS as $roman => $meta) {
            $count = $boxCounts[$roman];
            $byBox[] = [
                'roman' => $roman,
                'box' => $roman,
                'category' => $meta['category'],
                'meaning' => $meta['meaning'],
                'group' => $meta['group'],
                'count' => $count,
                'percentage' => $categorizedCount > 0 ? round(($count / $categorizedCount) * 100, 1) : 0.0,
            ];
        }

        $byCategory = [];
        foreach (Evaluation::BOX_CATEGORIES as $name => $meta) {
            $count = 0;
            foreach ($meta['boxes'] as $roman) {
                $count += $boxCounts[$roman] ?? 0;
            }
            $byCategory[] = [
                'category' => $name,
                'box' => $meta['box'],
                'boxes' => $meta['boxes'],
                'meaning' => $meta['meaning'],
                'group' => $meta['group'],
                'count' => $count,
                'percentage' => $categorizedCount > 0 ? round(($count / $categorizedCount) * 100, 1) : 0.0,
            ];
        }

        $byBidang = [];
        foreach (['KEU', 'TAN', 'TEK', 'UMU'] as $code) {
            $subset = $evaluations->where('bidang_tugas', $code);
            $byBidang[] = $this->summarizeGroup(
                ['code' => $code, 'label' => Position::BIDANG_LIST[$code] ?? $code],
                $subset,
                $romanById,
                $effectiveCliById,
            );
        }
        $missingBidang = $evaluations->filter(
            fn (Evaluation $e): bool => ! in_array((string) $e->bidang_tugas, ['KEU', 'TAN', 'TEK', 'UMU'], true)
        );
        if ($missingBidang->isNotEmpty()) {
            $byBidang[] = $this->summarizeGroup(
                ['code' => '__MISSING__', 'label' => 'Belum Tercatat'],
                $missingBidang,
                $romanById,
                $effectiveCliById,
            );
        }

        $rmOrder = Position::KARPIM_RM_LEVELS;
        $byRmBand = [];
        foreach ($rmOrder as $rm) {
            $subset = $evaluations->where('rm_level', $rm);
            $byRmBand[] = $this->summarizeGroup(
                ['rm_level' => $rm, 'filter_value' => $rm],
                $subset,
                $romanById,
                $effectiveCliById,
            );
        }
        $missingRm = $evaluations->filter(
            fn (Evaluation $e): bool => ! in_array((string) $e->rm_level, $rmOrder, true)
        );
        if ($missingRm->isNotEmpty()) {
            $byRmBand[] = $this->summarizeGroup(
                ['rm_level' => 'Belum Tercatat', 'filter_value' => '__MISSING__'],
                $missingRm,
                $romanById,
                $effectiveCliById,
            );
        }

        $byRating = [];
        foreach (Evaluation::PERFORMANCE_RATINGS as $rating) {
            $count = $evaluations->where('performance_rating', $rating)->count();
            $byRating[] = [
                'rating' => $rating,
                'count' => $count,
                'percentage' => $totalEvaluated > 0 ? round(($count / $totalEvaluated) * 100, 1) : 0.0,
            ];
        }
        foreach (Evaluation::HISTORICAL_PERFORMANCE_RATINGS as $histRating) {
            if (in_array($histRating, Evaluation::PERFORMANCE_RATINGS, true)) {
                continue;
            }
            $count = $evaluations->where('performance_rating', $histRating)->count();
            if ($count > 0) {
                $byRating[] = [
                    'rating' => $histRating,
                    'count' => $count,
                    'percentage' => $totalEvaluated > 0 ? round(($count / $totalEvaluated) * 100, 1) : 0.0,
                ];
            }
        }

        $yoy = $perfSource['is_carry_forward']
            ? [
                'prev_year' => $year - 1,
                'has_prev_year' => false,
                'talent_pool_rate_delta' => null,
                'avg_performance_delta' => null,
                'avg_cli_delta' => null,
            ]
            : $this->computeYoyComparison(
                $year - 1,
                $bidang,
                $rmLevel,
                $categorizedCount > 0 ? $talentPoolRate : null,
                $avgPerformance,
                $avgCli,
            );

        return [
            'year' => $year,
            'basis' => [
                'target_year' => $year,
                'perf_source_year' => $perfSource['year'],
                'perf_is_carry_forward' => $perfSource['is_carry_forward'],
                'cli_source_year' => $resolved['cli_source']['year'],
                'cli_is_carry_forward' => $resolved['cli_source']['is_carry_forward'],
                'cli_source_years' => $resolved['cli_source_years'],
                'cli_carry_forward_count' => $resolved['cli_carry_forward_count'],
                'cli_validity_years' => TalentMatrixService::CLI_VALIDITY_YEARS,
            ],
            'kpi' => [
                'total_evaluated' => $totalEvaluated,
                'active_evaluated_count' => $activeEvaluatedCount,
                'categorized_count' => $categorizedCount,
                'uncategorized_count' => $naCount,
                'na_count' => $naCount,
                'missing_cli_count' => $resolved['missing_cli_count'],
                'missing_performance_count' => $resolved['missing_performance_count'],
                'eligible_headcount' => $eligibleHeadcount,
                'active_headcount' => $activeHeadcount,
                'karpim_count' => $headcount['karpim'],
                'karpel_count' => $headcount['karpel'],
                'coverage_rate' => $eligibleHeadcount > 0 ? round(($activeEvaluatedCount / $eligibleHeadcount) * 100, 1) : 0.0,
                'talent_pool_count' => $talentPoolCount,
                'talent_pool_rate' => $talentPoolRate,
                'solid_count' => $solidCount,
                'pembinaan_count' => $pembinaanCount,
                'pembinaan_rate' => $pembinaanRate,
                'avg_performance' => $avgPerformance,
                'avg_cli' => $avgCli,
            ],
            'yoy' => $yoy,
            'matrix' => $matrix,
            'by_box' => $byBox,
            'by_category' => $byCategory,
            'by_bidang' => $byBidang,
            'by_rm_band' => $byRmBand,
            'by_rating' => $byRating,
        ];
    }

    /**
     * Matriks kepatuhan Asesmen Kompetensi (siklus 3 tahun) bagi Karyawan Pimpinan (Karpim) aktif.
     *
     * @return array{
     *     summary: array{total_karpim: int, active: int, expiring_soon: int, expired: int, never: int, compliant_rate: float},
     *     rows: Collection<int, array<string, mixed>>
     * }
     */
    public function assessmentComplianceSummary(?string $rmFilter = null, ?string $bidangFilter = null, ?string $statusFilter = null): array
    {
        $ckpNames = $this->ckpPositionNames();
        $employees = Employee::aktif()
            ->where('level', Employee::LEVEL_KARPIM)
            ->when($ckpNames !== [], fn (Builder $q) => $q->whereNotIn('jabatan', $ckpNames))
            ->orderBy('rm_level')
            ->orderBy('nama')
            ->get(['nik', 'nama', 'jabatan', 'unit_kerja', 'rm_level']);

        $niks = $employees->pluck('nik')->all();

        $assessmentsByNik = $niks === []
            ? collect()
            : EmployeeAssessment::query()
                ->whereIn('employee_nik', $niks)
                ->orderByDesc('tanggal_pelaksanaan')
                ->orderByDesc('id')
                ->get()
                ->groupBy('employee_nik');

        $summary = [
            'total_karpim' => $employees->count(),
            'active' => 0,
            'expiring_soon' => 0,
            'expired' => 0,
            'never' => 0,
            'compliant_rate' => 0.0,
        ];

        $allRows = collect();

        foreach ($employees as $emp) {
            /** @var EmployeeAssessment|null $latest */
            $latest = $assessmentsByNik->get($emp->nik, collect())->first();
            $bidang = $this->planning->determineBidang($emp);

            if ($latest === null) {
                $status = 'never';
                $badge = [
                    'label' => 'Belum Asesmen',
                    'class' => 'bg-surface-100 text-surface-600 border-surface-200',
                    'dot' => 'bg-surface-400',
                ];
                $summary['never']++;
            } else {
                $status = $latest->validityStatus();
                $badge = $latest->validityBadge();

                if ($status === EmployeeAssessment::STATUS_ACTIVE) {
                    $summary['active']++;
                } elseif ($status === EmployeeAssessment::STATUS_EXPIRING_SOON) {
                    $summary['expiring_soon']++;
                } elseif ($status === EmployeeAssessment::STATUS_EXPIRED) {
                    $summary['expired']++;
                } else {
                    $summary['active']++;
                }
            }

            $allRows->push([
                'nik' => $emp->nik,
                'masked_nik' => NikMasker::mask($emp->nik),
                'nama' => $emp->nama,
                'jabatan' => $emp->jabatan,
                'unit_kerja' => $emp->unit_kerja,
                'rm_level' => (string) ($emp->rm_level ?? ''),
                'bidang' => $bidang,
                'tanggal_pelaksanaan' => $latest?->tanggal_pelaksanaan?->copy()->locale('id')->translatedFormat('d M Y') ?? '-',
                'expired_at' => $latest?->expired_at?->copy()->locale('id')->translatedFormat('d M Y') ?? '-',
                'skor' => $latest?->skor,
                'kategori_hasil' => $latest?->kategori_hasil,
                'lembaga_asesmen' => $latest?->lembaga_asesmen,
                'status' => $status,
                'badge' => $badge,
            ]);
        }

        $compliant = $summary['active'] + $summary['expiring_soon'];
        $summary['compliant_rate'] = $summary['total_karpim'] > 0
            ? round(($compliant / $summary['total_karpim']) * 100, 1)
            : 0.0;

        $filtered = $allRows
            ->when(filled($rmFilter), fn (Collection $c) => $c->where('rm_level', $rmFilter))
            ->when(filled($bidangFilter), fn (Collection $c) => $c->where('bidang', $bidangFilter))
            ->when(filled($statusFilter), fn (Collection $c) => $c->where('status', $statusFilter))
            ->values();

        return [
            'summary' => $summary,
            'rows' => $filtered,
        ];
    }

    /**
     * Selesaikan daftar evaluasi dan skor CLI efektif (satu tahun referensi CLI seragam) untuk tahun target.
     *
     * @return array{
     *     perf_source: array{year: int, is_carry_forward: bool},
     *     cli_source: array{year: ?int, is_carry_forward: bool},
     *     evaluations: Collection<int, Evaluation>,
     *     roman_by_id: array<int, string|null>,
     *     effective_cli_by_id: array<int, float|null>,
     *     cli_source_years: list<int>,
     *     cli_carry_forward_count: int,
     *     missing_cli_count: int,
     *     missing_performance_count: int
     * }
     */
    private function resolveYearEvaluations(int $targetYear, ?string $bidang, ?string $rmLevel): array
    {
        $perfSource = $this->resolvePerformanceSourceYear($targetYear);
        $cliSource = $this->resolveCliSourceYear($targetYear);

        $evaluations = $this->scopedEvaluationsQuery($perfSource['year'], $bidang, $rmLevel)->get([
            'id',
            'employee_nik',
            'tahun',
            'skor_smkbk_9box',
            'performance_rating',
            'skor_cli_9box',
            'kategori_9box',
            'bidang_tugas',
            'rm_level',
        ]);

        $niks = $evaluations->pluck('employee_nik')->unique()->values()->all();
        $cliByNik = [];

        if ($niks !== [] && $cliSource['year'] !== null) {
            $cliRows = Evaluation::query()
                ->whereIn('employee_nik', $niks)
                ->where('tahun', $cliSource['year'])
                ->whereNotNull('skor_cli_9box')
                ->get(['employee_nik', 'skor_cli_9box']);

            foreach ($cliRows as $row) {
                $cliByNik[$row->employee_nik] = (float) $row->skor_cli_9box;
            }
        }

        $romanById = [];
        $effectiveCliById = [];
        $cliCarryForwardCount = 0;
        $missingCliCount = 0;
        $missingPerfCount = 0;

        foreach ($evaluations as $evaluation) {
            $perf = $evaluation->skor_smkbk_9box !== null ? (float) $evaluation->skor_smkbk_9box : null;
            if ($perf === null) {
                $missingPerfCount++;
            }

            $effectiveCli = $cliByNik[$evaluation->employee_nik] ?? null;
            $effectiveCliById[$evaluation->id] = $effectiveCli;

            if ($effectiveCli === null) {
                $missingCliCount++;
            } elseif ($cliSource['is_carry_forward']) {
                $cliCarryForwardCount++;
            }

            $romanById[$evaluation->id] = $this->talentMatrix->mapScores($perf, $effectiveCli)['roman'] ?? null;
        }

        $cliSourceYears = $cliSource['year'] !== null ? [$cliSource['year']] : [];

        return [
            'perf_source' => $perfSource,
            'cli_source' => $cliSource,
            'evaluations' => $evaluations,
            'roman_by_id' => $romanById,
            'effective_cli_by_id' => $effectiveCliById,
            'cli_source_years' => $cliSourceYears,
            'cli_carry_forward_count' => $cliCarryForwardCount,
            'missing_cli_count' => $missingCliCount,
            'missing_performance_count' => $missingPerfCount,
        ];
    }

    /**
     * Daftar NIK Karpim aktif (BOD-1 s.d. BOD-3) yang sesuai filter Bidang Fungsional & RM Band.
     *
     * @return list<string>
     */
    private function eligibleActiveKarpimNiks(?string $bidang, ?string $rmLevel): array
    {
        $ckpNames = $this->ckpPositionNames();

        if ($rmLevel === '__MISSING__') {
            $employees = Employee::aktif()
                ->where('level', Employee::LEVEL_KARPIM)
                ->when($ckpNames !== [], fn (Builder $q) => $q->whereNotIn('jabatan', $ckpNames))
                ->where(fn (Builder $q) => $q->whereNull('rm_level')->orWhereNotIn('rm_level', Position::KARPIM_RM_LEVELS))
                ->get(['nik', 'jabatan', 'unit_kerja', 'rm_level', 'level']);
        } else {
            $employees = Employee::aktif()
                ->where('level', Employee::LEVEL_KARPIM)
                ->when($ckpNames !== [], fn (Builder $q) => $q->whereNotIn('jabatan', $ckpNames))
                ->when(filled($rmLevel), fn (Builder $q) => $q->where('rm_level', $rmLevel))
                ->get(['nik', 'jabatan', 'unit_kerja', 'rm_level', 'level']);
        }

        if (filled($bidang)) {
            $employees = $employees->filter(function (Employee $emp) use ($bidang): bool {
                $empBidang = $this->planning->determineBidang($emp);

                return $bidang === '__MISSING__'
                    ? ! in_array($empBidang, array_keys(Position::BIDANG_LIST), true)
                    : $empBidang === $bidang;
            });
        }

        return $employees->pluck('nik')->values()->all();
    }

    /**
     * @return list<string>
     */
    private function ckpPositionNames(): array
    {
        return Position::getAllCached()
            ->where('is_ckp', true)
            ->pluck('nama')
            ->values()
            ->all();
    }

    /**
     * Query evaluasi tahunan yang dibatasi pada lingkup Karpim (BOD-1 s.d. BOD-3) dan filter aktif.
     *
     * @return Builder<Evaluation>
     */
    private function scopedEvaluationsQuery(int $year, ?string $bidang, ?string $rmLevel): Builder
    {
        return Evaluation::query()
            ->where('tahun', $year)
            ->where(function (Builder $q): void {
                $q->whereIn('rm_level', Position::KARPIM_RM_LEVELS)
                    ->orWhere(function (Builder $q2): void {
                        $q2->where(fn (Builder $inner) => $inner->whereNull('rm_level')->orWhere('rm_level', ''))
                            ->whereHas('employee', fn (Builder $e) => $e->where('level', Employee::LEVEL_KARPIM));
                    });
            })
            ->when(filled($bidang), function (Builder $q) use ($bidang): void {
                if ($bidang === '__MISSING__') {
                    $q->where(fn (Builder $inner) => $inner->whereNull('bidang_tugas')->orWhereNotIn('bidang_tugas', array_keys(Position::BIDANG_LIST)));
                } else {
                    $q->where('bidang_tugas', $bidang);
                }
            })
            ->when(filled($rmLevel), function (Builder $q) use ($rmLevel): void {
                if ($rmLevel === '__MISSING__') {
                    $q->where(fn (Builder $inner) => $inner->whereNull('rm_level')->orWhereNotIn('rm_level', Position::KARPIM_RM_LEVELS));
                } else {
                    $q->where('rm_level', $rmLevel);
                }
            });
    }

    /**
     * Ringkasan perbandingan Year-over-Year (tahun sebelumnya) untuk filter aktif.
     *
     * @return array<string, mixed>
     */
    private function computeYoyComparison(
        int $prevYear,
        ?string $bidang,
        ?string $rmLevel,
        ?float $currentTalentPoolRate,
        ?float $currentAvgPerf,
        ?float $currentAvgCli,
    ): array {
        $prevResolved = $this->resolveYearEvaluations($prevYear, $bidang, $rmLevel);
        $prevEvaluations = $prevResolved['evaluations'];

        if ($prevEvaluations->isEmpty() || $prevResolved['perf_source']['is_carry_forward']) {
            return [
                'prev_year' => $prevYear,
                'has_prev_year' => false,
                'talent_pool_rate_delta' => null,
                'avg_performance_delta' => null,
                'avg_cli_delta' => null,
            ];
        }

        $prevCategorized = 0;
        $prevTalentPool = 0;

        foreach ($prevResolved['roman_by_id'] as $roman) {
            if ($roman !== null) {
                $prevCategorized++;
                if (in_array($roman, ['I', 'II', 'III', 'IV'], true)) {
                    $prevTalentPool++;
                }
            }
        }

        $prevTalentPoolRate = $prevCategorized > 0 ? round(($prevTalentPool / $prevCategorized) * 100, 1) : null;
        $prevPerfScores = $prevEvaluations->pluck('skor_smkbk_9box')->filter(fn ($v): bool => $v !== null);
        $prevCliScores = collect($prevResolved['effective_cli_by_id'])->filter(fn ($v): bool => $v !== null);
        $prevAvgPerf = $prevPerfScores->isNotEmpty() ? round((float) $prevPerfScores->avg(), 2) : null;
        $prevAvgCli = $prevCliScores->isNotEmpty() ? round((float) $prevCliScores->avg(), 2) : null;

        return [
            'prev_year' => $prevYear,
            'has_prev_year' => true,
            'talent_pool_rate_delta' => ($currentTalentPoolRate !== null && $prevTalentPoolRate !== null)
                ? round($currentTalentPoolRate - $prevTalentPoolRate, 1)
                : null,
            'avg_performance_delta' => ($currentAvgPerf !== null && $prevAvgPerf !== null)
                ? round($currentAvgPerf - $prevAvgPerf, 2)
                : null,
            'avg_cli_delta' => ($currentAvgCli !== null && $prevAvgCli !== null)
                ? round($currentAvgCli - $prevAvgCli, 2)
                : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $base
     * @param  Collection<int, Evaluation>  $subset
     * @param  array<int, string|null>  $romanById
     * @param  array<int, float|null>  $effectiveCliById
     * @return array<string, mixed>
     */
    private function summarizeGroup(
        array $base,
        Collection $subset,
        array $romanById,
        array $effectiveCliById,
    ): array {
        $perf = $subset->pluck('skor_smkbk_9box')->filter(fn ($v): bool => $v !== null);
        $cli = $subset
            ->map(fn (Evaluation $e): ?float => $effectiveCliById[$e->id] ?? null)
            ->filter(fn (?float $v): bool => $v !== null);

        $talentPool = 0;
        $solid = 0;
        $pembinaan = 0;
        $na = 0;

        foreach ($subset as $eval) {
            $roman = $romanById[$eval->id] ?? null;
            if ($roman === null) {
                $na++;
            } elseif (in_array($roman, ['I', 'II', 'III', 'IV'], true)) {
                $talentPool++;
            } elseif (in_array($roman, ['VII', 'VIII'], true)) {
                $solid++;
            } else {
                $pembinaan++;
            }
        }

        return $base + [
            'total' => $subset->count(),
            'talent_pool' => $talentPool,
            'solid' => $solid,
            'pembinaan' => $pembinaan,
            'na_count' => $na,
            'avg_performance' => $perf->isNotEmpty() ? round((float) $perf->avg(), 2) : null,
            'avg_cli' => $cli->isNotEmpty() ? round((float) $cli->avg(), 2) : null,
        ];
    }

    /**
     * Hitung KPI Talent Bench Strength untuk formasi jabatan RM-1 aktif:
     * (Jumlah karyawan aktif RM-1 & RM-2 kategori 9-Box High Potential + Promotable) / Jumlah Formasi RM-1 aktif.
     *
     * @return array{
     *     year: int,
     *     basis: array{
     *         target_year: int,
     *         perf_source_year: int,
     *         perf_is_carry_forward: bool,
     *         cli_source_year: ?int,
     *         cli_is_carry_forward: bool,
     *         cli_validity_years: int
     *     },
     *     summary: array{
     *         active_rm1_positions: int,
     *         bench_count: int,
     *         ratio: ?float,
     *         percentage: ?float,
     *         status: string,
     *         status_label: string,
     *         status_badge_class: string,
     *         status_dot_class: string,
     *         kpi_theme: string,
     *         high_potential_count: int,
     *         promotable_count: int,
     *         rm1_count: int,
     *         rm2_count: int,
     *         rm1_high_po: int,
     *         rm1_promotable: int,
     *         rm2_high_po: int,
     *         rm2_promotable: int,
     *         eligible_rm1_rm2_total: int,
     *         na_count: int,
     *         menjelang_pensiun_count: int,
     *         has_prev_year: bool,
     *         prev_year: int,
     *         prev_ratio: ?float,
     *         ratio_delta: ?float
     *     },
     *     by_bidang: list<array<string, mixed>>,
     *     rows: Collection<int, array<string, mixed>>
     * }
     */
    public function talentBenchStrength(
        int $year,
        ?string $bidang = null,
        ?string $rmFilter = null,
        ?string $categoryFilter = null,
    ): array {
        $bidangCodes = array_keys(Position::BIDANG_LIST);
        $normalizedBidang = ($bidang !== null && in_array($bidang, $bidangCodes, true)) ? $bidang : null;
        $normalizedRm = ($rmFilter !== null && in_array($rmFilter, self::BENCH_SOURCE_RM_LEVELS, true)) ? $rmFilter : null;
        $normalizedCategory = ($categoryFilter !== null && in_array($categoryFilter, ['High Potential', 'Promotable'], true))
            ? $categoryFilter
            : null;

        $standarRm1 = $this->formasiCatalog->standarFormasi()['RM-1'] ?? array_fill_keys($bidangCodes, 0);
        $positions = Position::getAllCached();

        $eligibleEmployees = Employee::aktif()
            ->orderBy('nama')
            ->get(['nik', 'nama', 'jabatan', 'unit_kerja', 'level', 'rm_level', 'tanggal_lahir', 'tanggal_pensiun', 'status_karyawan'])
            ->map(function (Employee $emp) use ($positions): ?array {
                $rm = $this->planning->determineRmLevel($emp, $positions);
                if (! in_array($rm, self::BENCH_SOURCE_RM_LEVELS, true)) {
                    return null;
                }

                $pos = filled($emp->jabatan) ? $positions->get((string) $emp->jabatan) : null;
                if ($pos !== null && $pos->is_diperban) {
                    return null;
                }

                return [
                    'employee' => $emp,
                    'rm_level' => $rm,
                    'bidang' => $this->planning->determineBidang($emp),
                ];
            })
            ->filter()
            ->values();

        $niks = $eligibleEmployees->pluck('employee.nik')->all();
        $resolved = $this->resolveBenchYearBoxes($year, $niks);

        $bidangStats = [];
        foreach ($bidangCodes as $code) {
            $bidangStats[$code] = [
                'code' => $code,
                'label' => Position::BIDANG_LIST[$code] ?? $code,
                'active_rm1_positions' => (int) ($standarRm1[$code] ?? 0),
                'high_potential' => 0,
                'promotable' => 0,
                'rm1_count' => 0,
                'rm2_count' => 0,
                'bench_count' => 0,
                'na_count' => 0,
            ];
        }

        $scopedTotalEligible = 0;
        $scopedNaCount = 0;
        $scopedRm1HighPo = 0;
        $scopedRm1Promotable = 0;
        $scopedRm2HighPo = 0;
        $scopedRm2Promotable = 0;
        $scopedMenjelangPensiun = 0;
        $qualifyingRows = collect();

        $boxSortOrder = ['I' => 1, 'II' => 2, 'III' => 3, 'IV' => 4];

        foreach ($eligibleEmployees as $item) {
            /** @var Employee $emp */
            $emp = $item['employee'];
            $rm = $item['rm_level'];
            $empBidang = $item['bidang'];
            $mapped = $resolved['by_nik'][$emp->nik] ?? null;
            $roman = $mapped['roman'] ?? null;

            $matchesBidang = $normalizedBidang === null || $empBidang === $normalizedBidang;
            if ($matchesBidang) {
                $scopedTotalEligible++;
            }

            if ($roman === null) {
                if (isset($bidangStats[$empBidang])) {
                    $bidangStats[$empBidang]['na_count']++;
                }
                if ($matchesBidang) {
                    $scopedNaCount++;
                }

                continue;
            }

            if (! in_array($roman, self::BENCH_QUALIFYING_BOXES, true)) {
                continue;
            }

            $isHighPo = $roman === 'I';
            $category = $isHighPo ? 'High Potential' : 'Promotable';

            if (isset($bidangStats[$empBidang])) {
                $bidangStats[$empBidang]['bench_count']++;
                if ($isHighPo) {
                    $bidangStats[$empBidang]['high_potential']++;
                } else {
                    $bidangStats[$empBidang]['promotable']++;
                }
                if ($rm === 'RM-1') {
                    $bidangStats[$empBidang]['rm1_count']++;
                } else {
                    $bidangStats[$empBidang]['rm2_count']++;
                }
            }

            $pensiun = $emp->effective_tanggal_pensiun;
            $isApproaching = $emp->isApproachingPension() || $emp->isPensionReached();

            if ($matchesBidang) {
                if ($rm === 'RM-1') {
                    if ($isHighPo) {
                        $scopedRm1HighPo++;
                    } else {
                        $scopedRm1Promotable++;
                    }
                } elseif ($isHighPo) {
                    $scopedRm2HighPo++;
                } else {
                    $scopedRm2Promotable++;
                }

                if ($isApproaching) {
                    $scopedMenjelangPensiun++;
                }
            }

            if (! $matchesBidang) {
                continue;
            }
            if ($normalizedRm !== null && $rm !== $normalizedRm) {
                continue;
            }
            if ($normalizedCategory !== null && $category !== $normalizedCategory) {
                continue;
            }

            $qualifyingRows->push([
                'nik' => $emp->nik,
                'masked_nik' => NikMasker::mask($emp->nik),
                'nama' => $emp->nama,
                'jabatan' => $emp->jabatan,
                'unit_kerja' => $emp->unit_kerja,
                'rm_level' => $rm,
                'bidang' => $empBidang,
                'movement_label' => $rm === 'RM-1' ? 'Lateral (RM-1)' : 'Vertikal (RM-2)',
                'roman' => $roman,
                'box_order' => $boxSortOrder[$roman] ?? 99,
                'category' => $category,
                'skor_kinerja' => $mapped['skor_kinerja'],
                'skor_cli' => $mapped['skor_cli'],
                'tanggal_pensiun' => $pensiun?->copy()->locale('id')->translatedFormat('d M Y') ?? '-',
                'is_menjelang_pensiun' => $isApproaching,
            ]);
        }

        $sortedRows = $qualifyingRows
            ->sort(function (array $a, array $b): int {
                return ($a['box_order'] <=> $b['box_order'])
                    ?: (($a['rm_level'] === 'RM-1' ? 0 : 1) <=> ($b['rm_level'] === 'RM-1' ? 0 : 1))
                    ?: ((float) ($b['skor_kinerja'] ?? 0.0) <=> (float) ($a['skor_kinerja'] ?? 0.0))
                    ?: strcasecmp((string) $a['nama'], (string) $b['nama']);
            })
            ->values();

        $byBidang = [];
        foreach ($bidangStats as $row) {
            $activePositions = $row['active_rm1_positions'];
            $ratio = $activePositions > 0 ? round($row['bench_count'] / $activePositions, 2) : null;
            $percentage = $activePositions > 0 ? round(($row['bench_count'] / $activePositions) * 100, 1) : null;
            $statusMeta = $this->classifyBenchStatus($ratio, $activePositions);

            $byBidang[] = $row + [
                'ratio' => $ratio,
                'percentage' => $percentage,
            ] + $statusMeta;
        }

        $activeRm1Positions = $normalizedBidang !== null
            ? (int) ($standarRm1[$normalizedBidang] ?? 0)
            : array_sum(array_map('intval', $standarRm1));

        $highPoCount = $scopedRm1HighPo + $scopedRm2HighPo;
        $promotableCount = $scopedRm1Promotable + $scopedRm2Promotable;
        $rm1Count = $scopedRm1HighPo + $scopedRm1Promotable;
        $rm2Count = $scopedRm2HighPo + $scopedRm2Promotable;
        $benchCount = $highPoCount + $promotableCount;

        $ratio = $activeRm1Positions > 0 ? round($benchCount / $activeRm1Positions, 2) : null;
        $percentage = $activeRm1Positions > 0 ? round(($benchCount / $activeRm1Positions) * 100, 1) : null;
        $statusMeta = $this->classifyBenchStatus($ratio, $activeRm1Positions);

        $yoy = $this->computeBenchYoyComparison(
            $year,
            $resolved['perf_source']['is_carry_forward'],
            $eligibleEmployees,
            $normalizedBidang,
            $activeRm1Positions,
            $ratio,
        );

        $regionalFormasi = array_sum(array_column($byBidang, 'active_rm1_positions'));
        $regionalHighPo = array_sum(array_column($byBidang, 'high_potential'));
        $regionalPromotable = array_sum(array_column($byBidang, 'promotable'));
        $regionalRm1 = array_sum(array_column($byBidang, 'rm1_count'));
        $regionalRm2 = array_sum(array_column($byBidang, 'rm2_count'));
        $regionalCount = array_sum(array_column($byBidang, 'bench_count'));
        $regionalNa = array_sum(array_column($byBidang, 'na_count'));
        $regionalRatio = $regionalFormasi > 0 ? round($regionalCount / $regionalFormasi, 2) : null;
        $regionalPercentage = $regionalFormasi > 0 ? round(($regionalCount / $regionalFormasi) * 100, 1) : null;
        $regionalStatus = $this->classifyBenchStatus($regionalRatio, $regionalFormasi);

        $regionalTotal = [
            'active_rm1_positions' => $regionalFormasi,
            'high_potential' => $regionalHighPo,
            'promotable' => $regionalPromotable,
            'rm1_count' => $regionalRm1,
            'rm2_count' => $regionalRm2,
            'bench_count' => $regionalCount,
            'na_count' => $regionalNa,
            'ratio' => $regionalRatio,
            'percentage' => $regionalPercentage,
        ] + $regionalStatus;

        return [
            'year' => $year,
            'basis' => [
                'target_year' => $year,
                'perf_source_year' => $resolved['perf_source']['year'],
                'perf_is_carry_forward' => $resolved['perf_source']['is_carry_forward'],
                'cli_source_year' => $resolved['cli_source']['year'],
                'cli_is_carry_forward' => $resolved['cli_source']['is_carry_forward'],
                'cli_validity_years' => TalentMatrixService::CLI_VALIDITY_YEARS,
            ],
            'summary' => [
                'active_rm1_positions' => $activeRm1Positions,
                'bench_count' => $benchCount,
                'ratio' => $ratio,
                'percentage' => $percentage,
                'high_potential_count' => $highPoCount,
                'promotable_count' => $promotableCount,
                'rm1_count' => $rm1Count,
                'rm2_count' => $rm2Count,
                'rm1_high_po' => $scopedRm1HighPo,
                'rm1_promotable' => $scopedRm1Promotable,
                'rm2_high_po' => $scopedRm2HighPo,
                'rm2_promotable' => $scopedRm2Promotable,
                'eligible_rm1_rm2_total' => $scopedTotalEligible,
                'na_count' => $scopedNaCount,
                'menjelang_pensiun_count' => $scopedMenjelangPensiun,
            ] + $statusMeta + $yoy,
            'by_bidang' => $byBidang,
            'regional_total' => $regionalTotal,
            'rows' => $sortedRows,
        ];
    }

    /**
     * Selesaikan pemetaan 9-Box (Kinerja × CLI dengan aturan carry-forward) per NIK untuk daftar NIK tertentu.
     *
     * @param  list<string>  $niks
     * @return array{
     *     perf_source: array{year: int, is_carry_forward: bool},
     *     cli_source: array{year: ?int, is_carry_forward: bool},
     *     by_nik: array<string, array{roman: ?string, skor_kinerja: ?float, skor_cli: ?float}>
     * }
     */
    private function resolveBenchYearBoxes(int $targetYear, array $niks): array
    {
        $perfSource = $this->resolvePerformanceSourceYear($targetYear);
        $cliSource = $this->resolveCliSourceYear($targetYear);

        if ($niks === []) {
            return [
                'perf_source' => $perfSource,
                'cli_source' => $cliSource,
                'by_nik' => [],
            ];
        }

        $perfRows = Evaluation::query()
            ->whereIn('employee_nik', $niks)
            ->where('tahun', $perfSource['year'])
            ->get(['employee_nik', 'skor_smkbk_9box'])
            ->keyBy('employee_nik');

        $cliByNik = [];
        if ($cliSource['year'] !== null) {
            $cliRows = Evaluation::query()
                ->whereIn('employee_nik', $niks)
                ->where('tahun', $cliSource['year'])
                ->whereNotNull('skor_cli_9box')
                ->get(['employee_nik', 'skor_cli_9box']);

            foreach ($cliRows as $row) {
                $cliByNik[$row->employee_nik] = (float) $row->skor_cli_9box;
            }
        }

        $byNik = [];
        foreach ($niks as $nik) {
            $perfEval = $perfRows->get($nik);
            $perfScore = $perfEval && $perfEval->skor_smkbk_9box !== null ? (float) $perfEval->skor_smkbk_9box : null;
            $cliScore = $cliByNik[$nik] ?? null;
            $roman = $this->talentMatrix->mapScores($perfScore, $cliScore)['roman'] ?? null;

            $byNik[$nik] = [
                'roman' => $roman,
                'skor_kinerja' => $perfScore,
                'skor_cli' => $cliScore,
            ];
        }

        return [
            'perf_source' => $perfSource,
            'cli_source' => $cliSource,
            'by_nik' => $byNik,
        ];
    }

    /**
     * @param  Collection<int, array{employee: Employee, rm_level: string, bidang: string}>  $eligibleEmployees
     * @return array{has_prev_year: bool, prev_year: int, prev_ratio: ?float, ratio_delta: ?float}
     */
    private function computeBenchYoyComparison(
        int $year,
        bool $currentIsCarryForward,
        Collection $eligibleEmployees,
        ?string $normalizedBidang,
        int $activeRm1Positions,
        ?float $currentRatio,
    ): array {
        $prevYear = $year - 1;
        $empty = [
            'has_prev_year' => false,
            'prev_year' => $prevYear,
            'prev_ratio' => null,
            'ratio_delta' => null,
        ];

        if ($currentIsCarryForward || $activeRm1Positions <= 0 || $currentRatio === null || $eligibleEmployees->isEmpty()) {
            return $empty;
        }

        $scopedNiks = $eligibleEmployees
            ->filter(fn (array $item): bool => $normalizedBidang === null || $item['bidang'] === $normalizedBidang)
            ->pluck('employee.nik')
            ->values()
            ->all();

        if ($scopedNiks === []) {
            return $empty;
        }

        $prevResolved = $this->resolveBenchYearBoxes($prevYear, $scopedNiks);
        if ($prevResolved['perf_source']['is_carry_forward']) {
            return $empty;
        }

        $hasPrevEval = Evaluation::query()
            ->whereIn('employee_nik', $scopedNiks)
            ->where('tahun', $prevYear)
            ->exists();

        if (! $hasPrevEval) {
            return $empty;
        }

        $prevBenchCount = 0;
        foreach ($prevResolved['by_nik'] as $mapped) {
            if (in_array($mapped['roman'] ?? null, self::BENCH_QUALIFYING_BOXES, true)) {
                $prevBenchCount++;
            }
        }

        $prevRatio = round($prevBenchCount / $activeRm1Positions, 2);

        return [
            'has_prev_year' => true,
            'prev_year' => $prevYear,
            'prev_ratio' => $prevRatio,
            'ratio_delta' => round($currentRatio - $prevRatio, 2),
        ];
    }

    /**
     * Klasifikasi ambang batas KPI Talent Bench Strength dan token tampilan semantiknya.
     *
     * @return array{
     *     status: string,
     *     status_label: string,
     *     status_badge_class: string,
     *     status_dot_class: string,
     *     kpi_theme: string
     * }
     */
    private function classifyBenchStatus(?float $ratio, int $activeRm1Positions): array
    {
        if ($activeRm1Positions <= 0 || $ratio === null) {
            return [
                'status' => self::BENCH_STATUS_NO_FORMATION,
                'status_label' => 'Belum Ada Formasi',
                'status_badge_class' => 'bg-surface-100 text-surface-600 border-surface-200',
                'status_dot_class' => 'bg-surface-400',
                'kpi_theme' => 'neutral',
            ];
        }

        if ($ratio >= self::BENCH_THRESHOLD_HEALTHY) {
            return [
                'status' => self::BENCH_STATUS_HEALTHY,
                'status_label' => 'Kuat',
                'status_badge_class' => 'bg-primary-100 text-primary-800 border-primary-200',
                'status_dot_class' => 'bg-primary-600',
                'kpi_theme' => 'primary',
            ];
        }

        if ($ratio >= self::BENCH_THRESHOLD_MODERATE) {
            return [
                'status' => self::BENCH_STATUS_MODERATE,
                'status_label' => 'Moderat',
                'status_badge_class' => 'bg-warning-100 text-warning-800 border-warning-200',
                'status_dot_class' => 'bg-warning',
                'kpi_theme' => 'warning',
            ];
        }

        return [
            'status' => self::BENCH_STATUS_CRITICAL,
            'status_label' => 'Kritis',
            'status_badge_class' => 'bg-danger-100 text-danger-800 border-danger-200',
            'status_dot_class' => 'bg-danger',
            'kpi_theme' => 'danger',
        ];
    }

    /**
     * Daftar rincian formasi jabatan RM-1 aktif (unit & jabatan aktif, di luar jabatan penampungan)
     * yang menjadi penyebut pada perhitungan Talent Bench Strength.
     *
     * @return array{
     *     bidang: ?string,
     *     bidang_label: string,
     *     total_kuota: int,
     *     total_all: int,
     *     counts_by_bidang: array<string, int>,
     *     items: list<array{unit: string, jabatan: string, bidang: string, bidang_label: string, kuota: int}>
     * }
     */
    public function activeRm1Formasi(?string $bidang = null): array
    {
        $bidangCodes = array_keys(Position::BIDANG_LIST);
        $normalizedBidang = ($bidang !== null && in_array($bidang, $bidangCodes, true)) ? $bidang : null;

        $standarRm1 = $this->formasiCatalog->standarFormasi()['RM-1'] ?? array_fill_keys($bidangCodes, 0);
        $countsByBidang = [];
        foreach ($bidangCodes as $code) {
            $countsByBidang[$code] = (int) ($standarRm1[$code] ?? 0);
        }

        $seats = $this->formasiCatalog->activeStructuralSeats('RM-1', $normalizedBidang);
        $items = array_map(fn (array $seat): array => [
            'unit' => $seat['unit'],
            'jabatan' => $seat['jabatan'],
            'bidang' => $seat['bidang'],
            'bidang_label' => Position::BIDANG_LIST[$seat['bidang']] ?? $seat['bidang'],
            'kuota' => $seat['kuota'],
        ], $seats);

        $totalKuota = array_sum(array_column($items, 'kuota'));

        return [
            'bidang' => $normalizedBidang,
            'bidang_label' => $normalizedBidang !== null
                ? (Position::BIDANG_LIST[$normalizedBidang] ?? $normalizedBidang)
                : 'Semua Bidang',
            'total_kuota' => $totalKuota,
            'total_all' => array_sum($countsByBidang),
            'counts_by_bidang' => $countsByBidang,
            'items' => $items,
        ];
    }
}
