<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\EmployeeAssessment;
use App\Models\Evaluation;
use App\Models\Position;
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
    public function __construct(
        private ?ManPowerPlanningService $planning = null,
        private ?TalentMatrixService $talentMatrix = null,
    ) {
        $this->planning ??= app(ManPowerPlanningService::class);
        $this->talentMatrix ??= app(TalentMatrixService::class);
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
        $employees = Employee::aktif()
            ->where('level', Employee::LEVEL_KARPIM)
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
        if ($rmLevel === '__MISSING__') {
            $employees = Employee::aktif()
                ->where('level', Employee::LEVEL_KARPIM)
                ->where(fn (Builder $q) => $q->whereNull('rm_level')->orWhereNotIn('rm_level', Position::KARPIM_RM_LEVELS))
                ->get(['nik', 'jabatan', 'unit_kerja', 'rm_level', 'level']);
        } else {
            $employees = Employee::aktif()
                ->where('level', Employee::LEVEL_KARPIM)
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
}
