<?php

namespace App\Services\Succession;

use App\Models\Employee;
use App\Models\EmployeeAssessment;
use App\Models\Evaluation;
use App\Models\JobHistory;
use App\Models\Position;
use App\Services\EvaluationPositionResolver;
use App\Services\EvaluationRecapService;
use App\Services\KepegawaianPolicy;
use App\Services\ManPowerPlanningService;
use App\Services\TalentMatrixService;
use App\Support\NikMasker;
use App\Support\SearchTerms;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Mesin evaluasi kandidat suksesor BOD-1 / RM-1 terhadap 8 kriteria wajib dan
 * 1 kriteria prioritas (Experience) berdasarkan tanggal penetapan daftar suksesor.
 */
class SuccessionScreeningService
{
    public function __construct(
        private ?ManPowerPlanningService $planning = null,
        private ?EvaluationPositionResolver $positionResolver = null,
        private ?EvaluationRecapService $recapService = null,
        private ?TalentMatrixService $talentMatrix = null,
    ) {
        $this->planning ??= app(ManPowerPlanningService::class);
        $this->positionResolver ??= app(EvaluationPositionResolver::class);
        $this->recapService ??= app(EvaluationRecapService::class);
        $this->talentMatrix ??= app(TalentMatrixService::class);
    }

    /**
     * Mengevaluasi seluruh karyawan aktif pada jenjang RM-1 dan RM-2 lalu menyaring & mengurutkan hasil.
     *
     * @return array{
     *     cutoff_date: string,
     *     evaluation_years: list<int>,
     *     nine_box_years: list<int>,
     *     nine_box_end_year: int,
     *     assessment_mode: string,
     *     assessment_mode_label: string,
     *     target_bidang: ?string,
     *     bidang: ?string,
     *     kpi: array<string, int|float>,
     *     candidates: list<array<string, mixed>>,
     * }
     */
    public function screen(
        ?CarbonInterface $cutoffDate = null,
        ?string $targetBidang = null,
        ?string $movement = null,
        ?string $status = null,
        ?string $search = null,
        ?int $nineBoxEndYear = null,
        string $assessmentMode = SuccessionPolicy::ASSESSMENT_MODE_STRICT_2Y,
        ?string $bidang = null,
    ): array {
        $cutoff = ($cutoffDate ? Carbon::instance($cutoffDate) : today())->copy()->startOfDay();
        $evalYears = SuccessionPolicy::evaluationWindowYears($cutoff);
        $resolvedNineBoxEndYear = $this->resolveNineBoxEndYear($cutoff, $nineBoxEndYear);
        $nineBoxYears = SuccessionPolicy::nineBoxWindowYears($cutoff, $resolvedNineBoxEndYear);
        $normalizedAssessmentMode = array_key_exists($assessmentMode, SuccessionPolicy::ASSESSMENT_MODE_LABELS)
            ? $assessmentMode
            : SuccessionPolicy::ASSESSMENT_MODE_STRICT_2Y;
        $normalizedTargetBidang = $this->normalizeBidang($targetBidang);
        $normalizedBidang = $this->normalizeBidang($bidang);
        $normalizedMovement = in_array($movement, [SuccessionPolicy::MOVEMENT_LATERAL, SuccessionPolicy::MOVEMENT_VERTICAL], true)
            ? $movement
            : null;
        $normalizedStatus = array_key_exists((string) $status, SuccessionPolicy::OVERALL_LABELS)
            ? (string) $status
            : null;

        $positions = Position::getAllCached();
        $positionsLower = $positions->mapWithKeys(fn (Position $pos): array => [mb_strtolower(trim((string) $pos->nama)) => $pos]);

        $eligibleEmployees = Employee::aktif()
            ->orderBy('nama')
            ->get()
            ->map(function (Employee $emp) use ($positions): array {
                return [
                    'employee' => $emp,
                    'rm_level' => $this->planning->determineRmLevel($emp, $positions),
                ];
            })
            ->filter(fn (array $item): bool => in_array($item['rm_level'], SuccessionPolicy::ELIGIBLE_RM_LEVELS, true))
            ->values();

        if ($eligibleEmployees->isEmpty()) {
            return [
                'cutoff_date' => $cutoff->toDateString(),
                'cutoff_date_label' => $cutoff->copy()->locale('id')->translatedFormat('d M Y'),
                'evaluation_years' => $evalYears,
                'nine_box_years' => $nineBoxYears,
                'nine_box_end_year' => $resolvedNineBoxEndYear,
                'assessment_mode' => $normalizedAssessmentMode,
                'assessment_mode_label' => SuccessionPolicy::ASSESSMENT_MODE_LABELS[$normalizedAssessmentMode],
                'target_bidang' => $normalizedTargetBidang,
                'bidang' => $normalizedBidang,
                'kpi' => $this->emptyKpi(),
                'candidates' => [],
            ];
        }

        $niks = $eligibleEmployees->pluck('employee.nik')->all();
        $preloadYears = array_values(array_unique(array_merge($evalYears, $nineBoxYears)));

        $historiesByNik = $this->preloadHistories($niks);
        $evaluationsByNik = $this->preloadEvaluations($niks, $preloadYears);
        $cliByNikAndTargetYear = $this->preloadCliScoresByTargetYear($niks, $nineBoxYears);
        $assessmentsByNik = $this->preloadAssessments($niks);

        $allCandidates = $eligibleEmployees->map(function (array $item) use (
            $cutoff,
            $evalYears,
            $nineBoxYears,
            $normalizedAssessmentMode,
            $normalizedTargetBidang,
            $positions,
            $positionsLower,
            $historiesByNik,
            $evaluationsByNik,
            $cliByNikAndTargetYear,
            $assessmentsByNik,
        ): array {
            /** @var Employee $employee */
            $employee = $item['employee'];
            $rmLevel = $item['rm_level'];
            $nik = (string) $employee->nik;

            return $this->evaluateEmployee(
                employee: $employee,
                rmLevel: $rmLevel,
                cutoff: $cutoff,
                evalYears: $evalYears,
                nineBoxYears: $nineBoxYears,
                assessmentMode: $normalizedAssessmentMode,
                targetBidang: $normalizedTargetBidang,
                histories: $historiesByNik->get($nik, collect()),
                evaluations: $evaluationsByNik->get($nik, collect()),
                assessments: $assessmentsByNik->get($nik, collect()),
                positions: $positions,
                positionsLower: $positionsLower,
                cliByTargetYear: $cliByNikAndTargetYear[$nik] ?? [],
            );
        });

        $sortedPool = $allCandidates
            ->sort(function (array $a, array $b) use ($normalizedTargetBidang): int {
                $aQualified = $a['overall_status'] === SuccessionPolicy::OVERALL_QUALIFIED ? 0 : 1;
                $bQualified = $b['overall_status'] === SuccessionPolicy::OVERALL_QUALIFIED ? 0 : 1;
                if ($aQualified !== $bQualified) {
                    return $aQualified <=> $bQualified;
                }

                $sanctionCmp = ($a['is_sanctioned'] ? 1 : 0) <=> ($b['is_sanctioned'] ? 1 : 0);
                if ($sanctionCmp !== 0) {
                    return $sanctionCmp;
                }

                $passedCmp = $b['passed_count'] <=> $a['passed_count'];
                if ($passedCmp !== 0) {
                    return $passedCmp;
                }

                // Untuk jumlah lulus sama, data_gap (failed_count lebih kecil) lebih diprioritaskan daripada fail permanen.
                $failedCmp = $a['failed_count'] <=> $b['failed_count'];
                if ($failedCmp !== 0) {
                    return $failedCmp;
                }

                if ($normalizedTargetBidang !== null) {
                    $expMatch = ($b['experience']['matched'] ? 1 : 0) <=> ($a['experience']['matched'] ? 1 : 0);
                    if ($expMatch !== 0) {
                        return $expMatch;
                    }
                }

                // Merit-first tie-breaker: asesmen resmi (<= 2 tahun) selalu unggul atas mode transisi.
                $aInWindow = (bool) ($a['criteria']['hasil_asesmen']['details']['in_window'] ?? false);
                $bInWindow = (bool) ($b['criteria']['hasil_asesmen']['details']['in_window'] ?? false);
                if ($aInWindow !== $bInWindow) {
                    return ($bInWindow ? 1 : 0) <=> ($aInWindow ? 1 : 0);
                }

                $aAssessLevel = (int) ($a['criteria']['hasil_asesmen']['details']['level'] ?? 99);
                $bAssessLevel = (int) ($b['criteria']['hasil_asesmen']['details']['level'] ?? 99);
                if ($aAssessLevel !== $bAssessLevel) {
                    return $aAssessLevel <=> $bAssessLevel;
                }

                $aAssessRaw = $a['criteria']['hasil_asesmen']['details']['skor'] ?? null;
                $bAssessRaw = $b['criteria']['hasil_asesmen']['details']['skor'] ?? null;
                $aAssessScore = is_numeric($aAssessRaw) ? (float) $aAssessRaw : -1.0;
                $bAssessScore = is_numeric($bAssessRaw) ? (float) $bAssessRaw : -1.0;
                if ($aAssessScore !== $bAssessScore) {
                    return $bAssessScore <=> $aAssessScore;
                }

                $aHighPot = (int) ($a['criteria']['posisi_9box']['details']['high_potential_count'] ?? 0);
                $bHighPot = (int) ($b['criteria']['posisi_9box']['details']['high_potential_count'] ?? 0);
                if ($aHighPot !== $bHighPot) {
                    return $bHighPot <=> $aHighPot;
                }

                $aPerfAvg = $this->averagePerformanceScore($a);
                $bPerfAvg = $this->averagePerformanceScore($b);
                if ($aPerfAvg !== $bPerfAvg) {
                    return $bPerfAvg <=> $aPerfAvg;
                }

                $expDays = $b['experience']['days_in_target'] <=> $a['experience']['days_in_target'];
                if ($expDays !== 0) {
                    return $expDays;
                }

                $rmCmp = Position::rmRank($a['rm_level']) <=> Position::rmRank($b['rm_level']);
                if ($rmCmp !== 0) {
                    return $rmCmp;
                }

                return strcmp($a['nama'], $b['nama']);
            })
            ->values()
            ->map(function (array $candidate, int $index): array {
                $candidate['rank'] = $index + 1;

                return $candidate;
            });

        $kpi = $this->buildKpi($sortedPool, $normalizedTargetBidang);

        $filtered = $sortedPool
            ->when($normalizedBidang !== null, fn (Collection $rows) => $rows->where('bidang', $normalizedBidang))
            ->when($normalizedMovement !== null, fn (Collection $rows) => $rows->where('movement', $normalizedMovement))
            ->when($normalizedStatus !== null, fn (Collection $rows) => $rows->where('overall_status', $normalizedStatus))
            ->when(SearchTerms::tokens((string) $search) !== [], function (Collection $rows) use ($search): Collection {
                return $rows->filter(fn (array $row): bool => SearchTerms::matchesAll((string) $search, [
                    $row['nama'],
                    $row['nik'],
                    $row['jabatan'],
                    $row['unit_kerja'],
                ]));
            })
            ->values()
            ->all();

        return [
            'cutoff_date' => $cutoff->toDateString(),
            'cutoff_date_label' => $cutoff->copy()->locale('id')->translatedFormat('d M Y'),
            'evaluation_years' => $evalYears,
            'nine_box_years' => $nineBoxYears,
            'nine_box_end_year' => $resolvedNineBoxEndYear,
            'assessment_mode' => $normalizedAssessmentMode,
            'assessment_mode_label' => SuccessionPolicy::ASSESSMENT_MODE_LABELS[$normalizedAssessmentMode],
            'target_bidang' => $normalizedTargetBidang,
            'bidang' => $normalizedBidang,
            'kpi' => $kpi,
            'candidates' => $filtered,
        ];
    }

    /**
     * Daftar tahun akhir 9-Box yang memiliki data kategori 9-Box tersimpan atau dapat dihitung otomatis
     * dari skor kinerja & tahun referensi CLI (<= tahun sebelum penetapan), terurut terbaru.
     *
     * @return list<int>
     */
    public function availableNineBoxEndYears(CarbonInterface $cutoffDate): array
    {
        $maxYear = (int) $cutoffDate->year - 1;

        $storedYears = Evaluation::query()
            ->whereNotNull('kategori_9box')
            ->where('kategori_9box', '!=', '')
            ->where('tahun', '<=', $maxYear)
            ->distinct()
            ->pluck('tahun')
            ->map(fn ($year): int => (int) $year)
            ->all();

        $perfYears = Evaluation::query()
            ->whereNotNull('skor_smkbk_9box')
            ->where('tahun', '<=', $maxYear)
            ->distinct()
            ->pluck('tahun')
            ->map(fn ($year): int => (int) $year)
            ->all();

        $computableYears = array_values(array_filter(
            $perfYears,
            fn (int $yr): bool => $this->recapService->resolveCliSourceYear($yr)['year'] !== null,
        ));

        $years = array_values(array_unique(array_merge($storedYears, $computableYears)));
        rsort($years);

        return $years !== [] ? $years : [$maxYear];
    }

    /**
     * Menentukan tahun akhir jendela 3 tahun 9-Box: memakai pilihan eksplisit bila sah, atau otomatis
     * berjangkar ke tahun evaluasi terbaru yang sudah memiliki data / perhitungan 9-Box (<= tahun sebelum penetapan).
     */
    public function resolveNineBoxEndYear(CarbonInterface $cutoffDate, ?int $requestedEndYear = null): int
    {
        if ($requestedEndYear !== null && $requestedEndYear >= Evaluation::TAHUN_MIN && $requestedEndYear <= Evaluation::TAHUN_MAX) {
            return $requestedEndYear;
        }

        $available = $this->availableNineBoxEndYears($cutoffDate);

        return $available[0] ?? ((int) $cutoffDate->year - 1);
    }

    /**
     * Mengambil hasil evaluasi lengkap satu kandidat berdasarkan NIK tanpa memindai ulang seluruh populasi.
     *
     * @return array<string, mixed>|null
     */
    public function findCandidate(
        string $nik,
        ?CarbonInterface $cutoffDate = null,
        ?string $targetBidang = null,
        ?int $nineBoxEndYear = null,
        string $assessmentMode = SuccessionPolicy::ASSESSMENT_MODE_STRICT_2Y,
    ): ?array {
        $employee = Employee::aktif()->where('nik', $nik)->first();
        if ($employee === null) {
            return null;
        }

        $positions = Position::getAllCached();
        $rmLevel = $this->planning->determineRmLevel($employee, $positions);
        if (! in_array($rmLevel, SuccessionPolicy::ELIGIBLE_RM_LEVELS, true)) {
            return null;
        }

        $cutoff = ($cutoffDate ? Carbon::instance($cutoffDate) : today())->copy()->startOfDay();
        $evalYears = SuccessionPolicy::evaluationWindowYears($cutoff);
        $resolvedNineBoxEndYear = $this->resolveNineBoxEndYear($cutoff, $nineBoxEndYear);
        $nineBoxYears = SuccessionPolicy::nineBoxWindowYears($cutoff, $resolvedNineBoxEndYear);
        $normalizedAssessmentMode = array_key_exists($assessmentMode, SuccessionPolicy::ASSESSMENT_MODE_LABELS)
            ? $assessmentMode
            : SuccessionPolicy::ASSESSMENT_MODE_STRICT_2Y;
        $preloadYears = array_values(array_unique(array_merge($evalYears, $nineBoxYears)));
        $normalizedTargetBidang = $this->normalizeBidang($targetBidang);
        $positionsLower = $positions->mapWithKeys(fn (Position $pos): array => [mb_strtolower(trim((string) $pos->nama)) => $pos]);

        $histories = JobHistory::query()
            ->applied()
            ->where('employee_nik', $nik)
            ->orderBy('tmt_awal')
            ->orderBy('id')
            ->get();

        $evaluations = Evaluation::query()
            ->where('employee_nik', $nik)
            ->whereIn('tahun', $preloadYears)
            ->get();

        $cliByNikAndTargetYear = $this->preloadCliScoresByTargetYear([$nik], $nineBoxYears);

        $assessments = EmployeeAssessment::query()
            ->where('employee_nik', $nik)
            ->orderByDesc('tanggal_pelaksanaan')
            ->orderByDesc('id')
            ->get();

        return $this->evaluateEmployee(
            employee: $employee,
            rmLevel: $rmLevel,
            cutoff: $cutoff,
            evalYears: $evalYears,
            nineBoxYears: $nineBoxYears,
            assessmentMode: $normalizedAssessmentMode,
            targetBidang: $normalizedTargetBidang,
            histories: $histories,
            evaluations: $evaluations,
            assessments: $assessments,
            positions: $positions,
            positionsLower: $positionsLower,
            cliByTargetYear: $cliByNikAndTargetYear[$nik] ?? [],
        );
    }

    /**
     * @param  list<int>  $evalYears
     * @param  list<int>  $nineBoxYears
     * @param  Collection<int, JobHistory>  $histories
     * @param  Collection<int, Evaluation>  $evaluations
     * @param  Collection<int, EmployeeAssessment>  $assessments
     * @param  Collection<string, Position>  $positions
     * @param  Collection<string, Position>  $positionsLower
     * @param  array<int, float>  $cliByTargetYear
     * @return array<string, mixed>
     */
    private function evaluateEmployee(
        Employee $employee,
        string $rmLevel,
        Carbon $cutoff,
        array $evalYears,
        array $nineBoxYears,
        string $assessmentMode,
        ?string $targetBidang,
        Collection $histories,
        Collection $evaluations,
        Collection $assessments,
        Collection $positions,
        Collection $positionsLower,
        array $cliByTargetYear = [],
    ): array {
        $movement = SuccessionPolicy::movementForRmLevel($rmLevel) ?? SuccessionPolicy::MOVEMENT_LATERAL;
        $currentBidang = $this->planning->determineBidang($employee);

        $criteria = [
            'level_jabatan_asal' => $this->checkLevel($rmLevel, $movement),
            'pengalaman_level' => $this->checkLevelExperience($employee, $rmLevel, $cutoff, $histories, $positions, $positionsLower),
            'pendidikan' => $this->checkEducation($employee),
            'sisa_masa_dinas' => $this->checkRemainingService($employee, $cutoff),
            'kinerja' => $this->checkPerformance($evaluations, $evalYears),
            'posisi_9box' => $this->checkNineBox($evaluations, $nineBoxYears, $cliByTargetYear),
            'hasil_asesmen' => $this->checkAssessment($assessments, $cutoff, $assessmentMode),
            'disiplin' => $this->checkDiscipline($employee, $cutoff, $histories, $positions, $positionsLower),
        ];

        $experience = $this->evaluateExperience($employee, $currentBidang, $cutoff, $histories, $targetBidang);

        $passedCount = 0;
        $failedCount = 0;
        $dataGapCount = 0;
        foreach ($criteria as $criterion) {
            match ($criterion['status']) {
                SuccessionPolicy::STATUS_PASS => $passedCount++,
                SuccessionPolicy::STATUS_FAIL => $failedCount++,
                default => $dataGapCount++,
            };
        }

        $overallStatus = match (true) {
            $failedCount > 0 => SuccessionPolicy::OVERALL_NOT_QUALIFIED,
            $dataGapCount > 0 => SuccessionPolicy::OVERALL_DATA_GAP,
            default => SuccessionPolicy::OVERALL_QUALIFIED,
        };

        $totalMandatory = count($criteria);
        $readinessScore = $totalMandatory > 0 ? round(($passedCount / $totalMandatory) * 100, 1) : 0.0;

        return [
            'rank' => null,
            'nik' => (string) $employee->nik,
            'masked_nik' => NikMasker::mask((string) $employee->nik),
            'nama' => (string) $employee->nama,
            'jabatan' => (string) $employee->jabatan,
            'unit_kerja' => (string) $employee->unit_kerja,
            'golongan' => (string) ($employee->golongan ?? '–'),
            'status_penugasan' => (string) ($employee->status_penugasan ?? Employee::STATUS_DEFINITIF),
            'rm_level' => $rmLevel,
            'movement' => $movement,
            'movement_label' => SuccessionPolicy::MOVEMENT_LABELS[$movement] ?? $rmLevel,
            'bidang' => $currentBidang,
            'overall_status' => $overallStatus,
            'overall_label' => SuccessionPolicy::OVERALL_LABELS[$overallStatus],
            'is_sanctioned' => $criteria['disiplin']['status'] === SuccessionPolicy::STATUS_FAIL,
            'readiness_score' => $readinessScore,
            'passed_count' => $passedCount,
            'failed_count' => $failedCount,
            'data_gap_count' => $dataGapCount,
            'total_mandatory' => $totalMandatory,
            'criteria' => $criteria,
            'experience' => $experience,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function checkLevel(string $rmLevel, string $movement): array
    {
        $movementText = $movement === SuccessionPolicy::MOVEMENT_LATERAL ? 'Lateral Movement' : 'Vertical Movement';

        return [
            'status' => SuccessionPolicy::STATUS_PASS,
            'summary' => "{$rmLevel} ({$movementText})",
            'actual' => $rmLevel,
            'requirement' => 'RM-1 (Lateral) / RM-2 (Vertical)',
            'details' => [
                'movement' => $movement,
                'movement_text' => $movementText,
            ],
        ];
    }

    /**
     * @param  Collection<int, JobHistory>  $histories
     * @param  Collection<string, Position>  $positions
     * @param  Collection<string, Position>  $positionsLower
     * @return array<string, mixed>
     */
    private function checkLevelExperience(
        Employee $employee,
        string $rmLevel,
        Carbon $cutoff,
        Collection $histories,
        Collection $positions,
        Collection $positionsLower,
    ): array {
        if ($rmLevel === 'RM-1') {
            $tmtJabatan = $employee->tanggal_dalam_jabatan ? $employee->tanggal_dalam_jabatan->copy()->startOfDay() : null;
            if ($tmtJabatan === null) {
                return [
                    'status' => SuccessionPolicy::STATUS_DATA_GAP,
                    'summary' => 'Tanggal dalam jabatan belum tercatat',
                    'actual' => 'Tidak tersedia',
                    'requirement' => 'Min. '.SuccessionPolicy::RM1_MIN_CURRENT_YEARS.' tahun di jabatan saat ini',
                    'details' => ['mode' => 'rm1_current', 'tmt_jabatan' => null, 'intervals' => []],
                ];
            }

            if ($tmtJabatan->gt($cutoff)) {
                return [
                    'status' => SuccessionPolicy::STATUS_FAIL,
                    'summary' => '0 bln (belum menjabat per tanggal penetapan)',
                    'actual' => '0 tahun 0 bulan',
                    'requirement' => 'Min. '.SuccessionPolicy::RM1_MIN_CURRENT_YEARS.' tahun di jabatan saat ini',
                    'details' => ['mode' => 'rm1_current', 'tmt_jabatan' => $tmtJabatan->toDateString(), 'intervals' => []],
                ];
            }

            $durationText = $this->formatDateDiff($tmtJabatan, $cutoff);
            $meets = $tmtJabatan->copy()->addYearsNoOverflow(SuccessionPolicy::RM1_MIN_CURRENT_YEARS)->lte($cutoff);

            return [
                'status' => $meets ? SuccessionPolicy::STATUS_PASS : SuccessionPolicy::STATUS_FAIL,
                'summary' => $durationText.' di jabatan saat ini',
                'actual' => $durationText,
                'requirement' => 'Min. '.SuccessionPolicy::RM1_MIN_CURRENT_YEARS.' tahun di jabatan saat ini',
                'details' => [
                    'mode' => 'rm1_current',
                    'tmt_jabatan' => $tmtJabatan->toDateString(),
                    'intervals' => [
                        [
                            'jabatan' => (string) $employee->jabatan,
                            'unit_kerja' => (string) $employee->unit_kerja,
                            'start' => $tmtJabatan->toDateString(),
                            'end' => $cutoff->toDateString(),
                            'days' => (int) $tmtJabatan->diffInDays($cutoff) + 1,
                        ],
                    ],
                ],
            ];
        }

        // RM-2: kumulatif seluruh periode jabatan berlevel RM-2 hingga tanggal penetapan (gabungan irisan tanpa hitung ganda).
        $intervals = [];
        $displayItems = [];
        $earliestRecordedStart = null;

        foreach ($histories as $row) {
            if ($row->isConcurrent() || $row->tmt_awal === null) {
                continue;
            }

            $rowStart = $row->tmt_awal->copy()->startOfDay();
            if ($rowStart->gt($cutoff)) {
                continue;
            }

            if ($earliestRecordedStart === null || $rowStart->lt($earliestRecordedStart)) {
                $earliestRecordedStart = $rowStart->copy();
            }

            $rowRm = $this->resolveHistoryRmLevel($row, $positions, $positionsLower);
            if ($rowRm !== 'RM-2') {
                continue;
            }

            $rowEnd = $row->tmt_akhir ? $row->tmt_akhir->copy()->startOfDay() : $cutoff->copy();
            if ($rowEnd->gt($cutoff)) {
                $rowEnd = $cutoff->copy();
            }
            if ($rowEnd->lt($rowStart)) {
                $rowEnd = $rowStart->copy();
            }

            $intervals[] = [$rowStart, $rowEnd];
            $displayItems[] = [
                'jabatan' => (string) $row->jabatan,
                'unit_kerja' => (string) $row->unit_kerja,
                'start' => $rowStart->toDateString(),
                'end' => $rowEnd->toDateString(),
                'days' => (int) $rowStart->diffInDays($rowEnd) + 1,
            ];
        }

        if ($employee->tanggal_dalam_jabatan !== null) {
            $curStart = $employee->tanggal_dalam_jabatan->copy()->startOfDay();
            if ($curStart->lte($cutoff)) {
                $intervals[] = [$curStart, $cutoff->copy()];
                if ($earliestRecordedStart === null || $curStart->lt($earliestRecordedStart)) {
                    $earliestRecordedStart = $curStart->copy();
                }
                if ($displayItems === []) {
                    $displayItems[] = [
                        'jabatan' => (string) $employee->jabatan,
                        'unit_kerja' => (string) $employee->unit_kerja,
                        'start' => $curStart->toDateString(),
                        'end' => $cutoff->toDateString(),
                        'days' => (int) $curStart->diffInDays($cutoff) + 1,
                    ];
                }
            }
        }

        if ($intervals === []) {
            return [
                'status' => SuccessionPolicy::STATUS_DATA_GAP,
                'summary' => 'Riwayat & TMT jabatan RM-2 belum tercatat',
                'actual' => 'Tidak tersedia',
                'requirement' => 'Min. '.SuccessionPolicy::RM2_MIN_CUMULATIVE_YEARS.' tahun kumulatif RM-2',
                'details' => ['mode' => 'rm2_cumulative', 'total_days' => 0, 'intervals' => []],
            ];
        }

        $totalDays = $this->sumMergedIntervalDays($intervals);
        $durationText = $this->formatDaysAsYearsMonths($totalDays);
        $meets = $totalDays >= SuccessionPolicy::RM2_MIN_CUMULATIVE_DAYS;

        if (! $meets) {
            $twoYearsAgo = $cutoff->copy()->subYearsNoOverflow(SuccessionPolicy::RM2_MIN_CUMULATIVE_YEARS);
            $careerStart = ($employee->tanggal_diangkat_staf ?? $employee->tmt_bekerja)?->copy()->startOfDay();
            $hasUnrecordedPreHistory = $earliestRecordedStart !== null
                && $earliestRecordedStart->gt($twoYearsAgo)
                && (
                    $careerStart === null
                    || (
                        $careerStart->lt($earliestRecordedStart)
                        && ($totalDays + (int) $careerStart->diffInDays($earliestRecordedStart)) >= SuccessionPolicy::RM2_MIN_CUMULATIVE_DAYS
                    )
                );

            if ($hasUnrecordedPreHistory) {
                return [
                    'status' => SuccessionPolicy::STATUS_DATA_GAP,
                    'summary' => "{$durationText} tercatat (riwayat sebelum ".$earliestRecordedStart->format('d/m/Y').' belum lengkap)',
                    'actual' => "{$durationText} ({$totalDays} hari) tercatat; riwayat karir sebelum ".$earliestRecordedStart->format('d/m/Y').' belum tercatat — lengkapi Riwayat Karir',
                    'requirement' => 'Min. '.SuccessionPolicy::RM2_MIN_CUMULATIVE_YEARS.' tahun kumulatif RM-2',
                    'details' => [
                        'mode' => 'rm2_cumulative',
                        'total_days' => $totalDays,
                        'history_incomplete' => true,
                        'earliest_history_date' => $earliestRecordedStart->toDateString(),
                        'intervals' => $displayItems,
                    ],
                ];
            }
        }

        return [
            'status' => $meets ? SuccessionPolicy::STATUS_PASS : SuccessionPolicy::STATUS_FAIL,
            'summary' => $durationText.' kumulatif RM-2',
            'actual' => $durationText." ({$totalDays} hari)",
            'requirement' => 'Min. '.SuccessionPolicy::RM2_MIN_CUMULATIVE_YEARS.' tahun kumulatif RM-2',
            'details' => [
                'mode' => 'rm2_cumulative',
                'total_days' => $totalDays,
                'history_incomplete' => false,
                'intervals' => $displayItems,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function checkEducation(Employee $employee): array
    {
        $edu = trim((string) ($employee->pendidikan_terakhir ?? ''));
        $details = [
            'sekolah' => $employee->sekolah,
            'jurusan' => $employee->jurusan,
        ];

        if ($edu === '') {
            return [
                'status' => SuccessionPolicy::STATUS_DATA_GAP,
                'summary' => 'Pendidikan belum tercatat',
                'actual' => 'Belum diisi',
                'requirement' => 'Minimal S1 / D4',
                'details' => $details,
            ];
        }

        $meets = SuccessionPolicy::isQualifyingEducation($edu);
        $detailParts = array_values(array_filter([
            trim((string) ($employee->sekolah ?? '')),
            trim((string) ($employee->jurusan ?? '')),
        ]));

        return [
            'status' => $meets ? SuccessionPolicy::STATUS_PASS : SuccessionPolicy::STATUS_FAIL,
            'summary' => $edu,
            'actual' => $detailParts !== [] ? $edu.' · '.implode(' — ', $detailParts) : $edu,
            'requirement' => 'Minimal S1 / D4',
            'details' => $details,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function checkRemainingService(Employee $employee, Carbon $cutoff): array
    {
        $retirementDate = $employee->tanggal_pensiun
            ? $employee->tanggal_pensiun->copy()->startOfDay()
            : ($employee->tanggal_lahir
                ? $employee->tanggal_lahir->copy()->addYearsNoOverflow(KepegawaianPolicy::BUP_USIA_TAHUN)->startOfMonth()
                : null);

        if ($retirementDate === null) {
            return [
                'status' => SuccessionPolicy::STATUS_DATA_GAP,
                'summary' => 'Tanggal lahir / pensiun belum tercatat',
                'actual' => 'Tidak tersedia',
                'requirement' => 'Min. '.SuccessionPolicy::MIN_REMAINING_SERVICE_YEARS.' tahun sebelum pensiun',
                'details' => ['tanggal_pensiun' => null],
            ];
        }

        $minDate = $cutoff->copy()->addYearsNoOverflow(SuccessionPolicy::MIN_REMAINING_SERVICE_YEARS);
        $meets = $retirementDate->gte($minDate);
        $remainingText = $retirementDate->lte($cutoff)
            ? 'Sudah memasuki BUP'
            : $this->formatDateDiff($cutoff, $retirementDate);

        return [
            'status' => $meets ? SuccessionPolicy::STATUS_PASS : SuccessionPolicy::STATUS_FAIL,
            'summary' => $remainingText.' (BUP '.$retirementDate->format('d/m/Y').')',
            'actual' => $remainingText,
            'requirement' => 'Min. '.SuccessionPolicy::MIN_REMAINING_SERVICE_YEARS.' tahun sebelum pensiun',
            'details' => ['tanggal_pensiun' => $retirementDate->toDateString()],
        ];
    }

    /**
     * @param  Collection<int, Evaluation>  $evaluations
     * @param  list<int>  $evalYears
     * @return array<string, mixed>
     */
    private function checkPerformance(Collection $evaluations, array $evalYears): array
    {
        $byYear = $evaluations->keyBy('tahun');
        $records = [];
        $missingYears = [];
        $failedYears = [];

        foreach ($evalYears as $year) {
            /** @var Evaluation|null $eval */
            $eval = $byYear->get($year);
            $rating = $eval?->performance_rating ? trim((string) $eval->performance_rating) : null;
            $qualifies = $rating !== null && in_array($rating, SuccessionPolicy::QUALIFYING_PERFORMANCE_RATINGS, true);

            if ($rating === null || $rating === '') {
                $missingYears[] = $year;
            } elseif (! $qualifies) {
                $failedYears[] = "{$year} ({$rating})";
            }

            $records[] = [
                'tahun' => $year,
                'sistem_kinerja' => $eval?->sistem_kinerja,
                'skor' => $eval?->skor_smkbk_9box,
                'rating' => $rating,
                'qualifies' => $rating === null ? null : $qualifies,
            ];
        }

        if ($failedYears !== []) {
            return [
                'status' => SuccessionPolicy::STATUS_FAIL,
                'summary' => 'Di bawah On Target: '.implode(', ', $failedYears),
                'actual' => implode(', ', array_map(fn (array $r): string => "{$r['tahun']}: ".($r['rating'] ?? '–'), $records)),
                'requirement' => 'Min. "On Target" pada 3 periode terakhir ('.implode(', ', $evalYears).')',
                'details' => ['records' => $records, 'missing_years' => $missingYears],
            ];
        }

        if ($missingYears !== []) {
            return [
                'status' => SuccessionPolicy::STATUS_DATA_GAP,
                'summary' => 'Data kinerja belum lengkap ('.implode(', ', $missingYears).')',
                'actual' => implode(', ', array_map(fn (array $r): string => "{$r['tahun']}: ".($r['rating'] ?? 'Kosong'), $records)),
                'requirement' => 'Min. "On Target" pada 3 periode terakhir ('.implode(', ', $evalYears).')',
                'details' => ['records' => $records, 'missing_years' => $missingYears],
            ];
        }

        return [
            'status' => SuccessionPolicy::STATUS_PASS,
            'summary' => '3 periode ≥ On Target',
            'actual' => implode(', ', array_map(fn (array $r): string => "{$r['tahun']}: {$r['rating']}", $records)),
            'requirement' => 'Min. "On Target" pada 3 periode terakhir ('.implode(', ', $evalYears).')',
            'details' => ['records' => $records, 'missing_years' => []],
        ];
    }

    /**
     * @param  Collection<int, Evaluation>  $evaluations
     * @param  list<int>  $nineBoxYears
     * @param  array<int, float>  $cliByTargetYear
     * @return array<string, mixed>
     */
    private function checkNineBox(Collection $evaluations, array $nineBoxYears, array $cliByTargetYear = []): array
    {
        $byYear = $evaluations->keyBy('tahun');
        $records = [];
        $highPotentialCount = 0;
        $promotableCount = 0;
        $otherCount = 0;
        $missingYears = [];

        foreach ($nineBoxYears as $year) {
            /** @var Evaluation|null $eval */
            $eval = $byYear->get($year);
            $kat = $eval?->kategori_9box ? trim((string) $eval->kategori_9box) : null;
            $effectiveCli = $eval?->skor_cli_9box !== null
                ? (float) $eval->skor_cli_9box
                : ($cliByTargetYear[$year] ?? null);

            if (($kat === null || $kat === '') && $eval?->skor_smkbk_9box !== null && $effectiveCli !== null) {
                $kat = $this->talentMatrix->resolveCategory((float) $eval->skor_smkbk_9box, $effectiveCli);
            }

            $group = Evaluation::boxGroup($kat);

            if ($kat === null || $kat === '') {
                $missingYears[] = $year;
            } elseif ($group === 'high_potential') {
                $highPotentialCount++;
            } elseif ($group === 'promotable') {
                $promotableCount++;
            } else {
                $otherCount++;
            }

            $records[] = [
                'tahun' => $year,
                'kategori_9box' => $kat,
                'group' => $group,
                'skor_cli' => $effectiveCli,
            ];
        }

        $missingCount = count($missingYears);
        $requirementText = 'Min. 2× High Potential & 1× Promotable ('.implode(', ', $nineBoxYears).')';

        if (
            $otherCount > 0
            || ($highPotentialCount + $missingCount) < SuccessionPolicy::MIN_HIGH_POTENTIAL_COUNT
            || ($highPotentialCount + $promotableCount + $missingCount) < SuccessionPolicy::MIN_TALENT_POOL_COUNT
        ) {
            return [
                'status' => SuccessionPolicy::STATUS_FAIL,
                'summary' => "{$highPotentialCount}× High Potential, {$promotableCount}× Promotable",
                'actual' => implode(', ', array_map(fn (array $r): string => "{$r['tahun']}: ".($r['kategori_9box'] ?? 'Kosong'), $records)),
                'requirement' => $requirementText,
                'details' => [
                    'records' => $records,
                    'high_potential_count' => $highPotentialCount,
                    'promotable_count' => $promotableCount,
                    'missing_years' => $missingYears,
                ],
            ];
        }

        if ($missingCount > 0) {
            return [
                'status' => SuccessionPolicy::STATUS_DATA_GAP,
                'summary' => 'Data 9-Box belum lengkap ('.implode(', ', $missingYears).')',
                'actual' => implode(', ', array_map(fn (array $r): string => "{$r['tahun']}: ".($r['kategori_9box'] ?? 'Kosong'), $records)),
                'requirement' => $requirementText,
                'details' => [
                    'records' => $records,
                    'high_potential_count' => $highPotentialCount,
                    'promotable_count' => $promotableCount,
                    'missing_years' => $missingYears,
                ],
            ];
        }

        $meets = $highPotentialCount >= SuccessionPolicy::MIN_HIGH_POTENTIAL_COUNT
            && ($highPotentialCount + $promotableCount) >= SuccessionPolicy::MIN_TALENT_POOL_COUNT;

        return [
            'status' => $meets ? SuccessionPolicy::STATUS_PASS : SuccessionPolicy::STATUS_FAIL,
            'summary' => "{$highPotentialCount}× High Potential, {$promotableCount}× Promotable",
            'actual' => implode(', ', array_map(fn (array $r): string => "{$r['tahun']}: {$r['kategori_9box']}", $records)),
            'requirement' => $requirementText,
            'details' => [
                'records' => $records,
                'high_potential_count' => $highPotentialCount,
                'promotable_count' => $promotableCount,
                'missing_years' => [],
            ],
        ];
    }

    /**
     * @param  Collection<int, EmployeeAssessment>  $assessments
     * @return array<string, mixed>
     */
    private function checkAssessment(
        Collection $assessments,
        Carbon $cutoff,
        string $assessmentMode = SuccessionPolicy::ASSESSMENT_MODE_STRICT_2Y,
    ): array {
        $windowStart = $cutoff->copy()->subYearsNoOverflow(SuccessionPolicy::ASSESSMENT_WINDOW_YEARS);
        $isLatestMode = $assessmentMode === SuccessionPolicy::ASSESSMENT_MODE_LATEST;
        $requirementText = $isLatestMode
            ? 'Min. Disarankan / Disarankan Dengan Pertimbangan (Asesmen terakhir · Mode Transisi)'
            : 'Min. Disarankan / Disarankan Dengan Pertimbangan (2 tahun terakhir)';

        /** @var EmployeeAssessment|null $latestRecorded */
        $latestRecorded = $assessments->first(
            fn (EmployeeAssessment $item): bool => $item->tanggal_pelaksanaan !== null
                && $item->tanggal_pelaksanaan->copy()->startOfDay()->lte($cutoff)
        );

        if ($isLatestMode) {
            if ($latestRecorded === null) {
                return [
                    'status' => SuccessionPolicy::STATUS_DATA_GAP,
                    'summary' => 'Belum pernah mengikuti asesmen',
                    'actual' => 'Belum ada data asesmen',
                    'requirement' => $requirementText,
                    'details' => [
                        'tanggal_pelaksanaan' => null,
                        'tanggal_pelaksanaan_label' => null,
                        'kategori_hasil' => null,
                        'level' => null,
                        'skor' => null,
                        'lembaga_asesmen' => null,
                        'in_window' => false,
                        'mode' => $assessmentMode,
                    ],
                ];
            }

            $inWindow = $latestRecorded->tanggal_pelaksanaan->copy()->startOfDay()->gte($windowStart);
            $dateLabel = $latestRecorded->tanggal_pelaksanaan->copy()->locale('id')->translatedFormat('d M Y');
            $kategori = trim((string) ($latestRecorded->kategori_hasil ?? ''));

            if ($kategori === '') {
                return [
                    'status' => SuccessionPolicy::STATUS_DATA_GAP,
                    'summary' => 'Kategori hasil asesmen belum diisi',
                    'actual' => "Kosong · {$dateLabel}",
                    'requirement' => $requirementText,
                    'details' => [
                        'tanggal_pelaksanaan' => $latestRecorded->tanggal_pelaksanaan->toDateString(),
                        'tanggal_pelaksanaan_label' => $dateLabel,
                        'kategori_hasil' => null,
                        'level' => null,
                        'skor' => $latestRecorded->skor,
                        'lembaga_asesmen' => $latestRecorded->lembaga_asesmen,
                        'in_window' => $inWindow,
                        'mode' => $assessmentMode,
                    ],
                ];
            }

            $level = EmployeeAssessment::kategoriLevel($kategori);
            $meets = $level !== null && $level <= SuccessionPolicy::MAX_QUALIFYING_ASSESSMENT_LEVEL;
            $scoreSuffix = is_numeric($latestRecorded->skor)
                ? ' · Skor '.number_format((float) $latestRecorded->skor, 2, ',', '.')
                : '';
            $transitionTag = $inWindow ? '' : ' · Transisi (> 2 thn)';

            return [
                'status' => $meets ? SuccessionPolicy::STATUS_PASS : SuccessionPolicy::STATUS_FAIL,
                'summary' => "{$kategori} ({$dateLabel}".($inWindow ? ')' : ' · Transisi)'),
                'actual' => "{$kategori} · {$dateLabel}{$scoreSuffix}{$transitionTag}",
                'requirement' => $requirementText,
                'details' => [
                    'tanggal_pelaksanaan' => $latestRecorded->tanggal_pelaksanaan->toDateString(),
                    'tanggal_pelaksanaan_label' => $dateLabel,
                    'kategori_hasil' => $kategori,
                    'level' => $level,
                    'skor' => $latestRecorded->skor,
                    'lembaga_asesmen' => $latestRecorded->lembaga_asesmen,
                    'in_window' => $inWindow,
                    'mode' => $assessmentMode,
                ],
            ];
        }

        /** @var EmployeeAssessment|null $inWindow */
        $inWindow = $assessments->first(function (EmployeeAssessment $item) use ($windowStart, $cutoff): bool {
            if ($item->tanggal_pelaksanaan === null) {
                return false;
            }
            $date = $item->tanggal_pelaksanaan->copy()->startOfDay();

            return $date->gte($windowStart) && $date->lte($cutoff);
        });

        if ($inWindow === null) {
            $olderLevel = EmployeeAssessment::kategoriLevel($latestRecorded?->kategori_hasil);
            $latestDateLabel = $latestRecorded?->tanggal_pelaksanaan?->copy()?->locale('id')?->translatedFormat('d M Y');

            return [
                'status' => SuccessionPolicy::STATUS_DATA_GAP,
                'summary' => $latestDateLabel
                    ? "Asesmen terakhir > 2 thn ({$latestDateLabel})"
                    : 'Belum ada asesmen dalam 2 tahun terakhir',
                'actual' => $latestDateLabel
                    ? ($latestRecorded->kategori_hasil ?? 'Tanpa kategori')." · {$latestDateLabel} (> 2 tahun)"
                    : 'Belum ada data',
                'requirement' => $requirementText,
                'details' => [
                    'tanggal_pelaksanaan' => $latestRecorded?->tanggal_pelaksanaan?->toDateString(),
                    'tanggal_pelaksanaan_label' => $latestDateLabel,
                    'kategori_hasil' => $latestRecorded?->kategori_hasil,
                    'level' => $olderLevel,
                    'skor' => $latestRecorded?->skor,
                    'lembaga_asesmen' => $latestRecorded?->lembaga_asesmen,
                    'in_window' => false,
                    'mode' => $assessmentMode,
                ],
            ];
        }

        $dateLabel = $inWindow->tanggal_pelaksanaan->copy()->locale('id')->translatedFormat('d M Y');
        $kategori = trim((string) ($inWindow->kategori_hasil ?? ''));
        if ($kategori === '') {
            return [
                'status' => SuccessionPolicy::STATUS_DATA_GAP,
                'summary' => 'Kategori hasil asesmen belum diisi',
                'actual' => "Kosong · {$dateLabel}",
                'requirement' => $requirementText,
                'details' => [
                    'tanggal_pelaksanaan' => $inWindow->tanggal_pelaksanaan->toDateString(),
                    'tanggal_pelaksanaan_label' => $dateLabel,
                    'kategori_hasil' => null,
                    'level' => null,
                    'skor' => $inWindow->skor,
                    'lembaga_asesmen' => $inWindow->lembaga_asesmen,
                    'in_window' => true,
                    'mode' => $assessmentMode,
                ],
            ];
        }

        $level = EmployeeAssessment::kategoriLevel($kategori);
        $meets = $level !== null && $level <= SuccessionPolicy::MAX_QUALIFYING_ASSESSMENT_LEVEL;
        $scoreSuffix = is_numeric($inWindow->skor)
            ? ' · Skor '.number_format((float) $inWindow->skor, 2, ',', '.')
            : '';

        return [
            'status' => $meets ? SuccessionPolicy::STATUS_PASS : SuccessionPolicy::STATUS_FAIL,
            'summary' => "{$kategori} ({$dateLabel})",
            'actual' => "{$kategori} · {$dateLabel}{$scoreSuffix}",
            'requirement' => $requirementText,
            'details' => [
                'tanggal_pelaksanaan' => $inWindow->tanggal_pelaksanaan->toDateString(),
                'tanggal_pelaksanaan_label' => $dateLabel,
                'kategori_hasil' => $kategori,
                'level' => $level,
                'skor' => $inWindow->skor,
                'lembaga_asesmen' => $inWindow->lembaga_asesmen,
                'in_window' => true,
                'mode' => $assessmentMode,
            ],
        ];
    }

    /**
     * @param  Collection<int, JobHistory>  $histories
     * @param  Collection<string, Position>  $positions
     * @param  Collection<string, Position>  $positionsLower
     * @return array<string, mixed>
     */
    private function checkDiscipline(
        Employee $employee,
        Carbon $cutoff,
        Collection $histories,
        Collection $positions,
        Collection $positionsLower,
    ): array {
        $reasons = [];

        if ($employee->tanggal_berakhir_sanksi !== null && $employee->tanggal_berakhir_sanksi->copy()->startOfDay()->gte($cutoff)) {
            $reasons[] = 'Masa sanksi aktif s.d. '.$employee->tanggal_berakhir_sanksi->format('d/m/Y');
        }

        if ($employee->status_penugasan === Employee::STATUS_DIPERBANTUKAN) {
            $reasons[] = 'Status penugasan Diperbantukan';
        }

        $currentPos = $this->findPosition((string) $employee->jabatan, $positions, $positionsLower);
        if ($currentPos && (bool) $currentPos->is_diperban) {
            $reasons[] = 'Menempati jabatan indisipliner ('.$employee->jabatan.')';
        }

        $activeSanctionHistory = $histories->first(function (JobHistory $row) use ($cutoff): bool {
            if ($row->tmt_akhir !== null || $row->jenis_mutasi !== 'SANKSI_INDISIPLINER') {
                return false;
            }

            return $row->tanggal_berakhir_sanksi === null
                || $row->tanggal_berakhir_sanksi->copy()->startOfDay()->gte($cutoff);
        });

        if ($activeSanctionHistory !== null) {
            $reasons[] = 'Riwayat sanksi indisipliner masih terbuka';
        }

        $reasons = array_values(array_unique($reasons));

        if ($reasons !== []) {
            return [
                'status' => SuccessionPolicy::STATUS_FAIL,
                'summary' => implode('; ', $reasons),
                'actual' => implode('; ', $reasons),
                'requirement' => 'Tidak sedang menjalani hukuman disiplin',
                'details' => ['reasons' => $reasons],
            ];
        }

        return [
            'status' => SuccessionPolicy::STATUS_PASS,
            'summary' => 'Bebas hukuman disiplin',
            'actual' => 'Tidak ada sanksi aktif',
            'requirement' => 'Tidak sedang menjalani hukuman disiplin',
            'details' => ['reasons' => []],
        ];
    }

    /**
     * @param  Collection<int, JobHistory>  $histories
     * @return array<string, mixed>
     */
    private function evaluateExperience(
        Employee $employee,
        string $currentBidang,
        Carbon $cutoff,
        Collection $histories,
        ?string $targetBidang,
    ): array {
        $intervalsByBidang = [];

        foreach ($histories as $row) {
            if ($row->isConcurrent() || $row->tmt_awal === null || blank($row->jabatan)) {
                continue;
            }

            $start = $row->tmt_awal->copy()->startOfDay();
            if ($start->gt($cutoff)) {
                continue;
            }

            $end = $row->tmt_akhir ? $row->tmt_akhir->copy()->startOfDay() : $cutoff->copy();
            if ($end->gt($cutoff)) {
                $end = $cutoff->copy();
            }
            if ($end->lt($start)) {
                $end = $start->copy();
            }

            $classified = $this->positionResolver->classifyHistoryRow($row);
            $bidang = $classified['bidang_tugas'] ?? 'UMU';
            $intervalsByBidang[$bidang][] = [$start, $end];
        }

        $currentSince = $employee->tanggal_dalam_jabatan ?? $employee->tmt_unit_kerja;
        if ($currentSince !== null) {
            $curStart = $currentSince->copy()->startOfDay();
            if ($curStart->lte($cutoff)) {
                $intervalsByBidang[$currentBidang][] = [$curStart, $cutoff->copy()];
            }
        }

        $daysByBidang = [];
        foreach ($intervalsByBidang as $bidang => $intervals) {
            $daysByBidang[$bidang] = $this->sumMergedIntervalDays($intervals);
        }

        if (! array_key_exists($currentBidang, $daysByBidang)) {
            $daysByBidang[$currentBidang] = 0;
        }

        arsort($daysByBidang);
        $journeyBidang = array_keys($daysByBidang);
        $journeySummary = [];
        foreach ($daysByBidang as $bidangCode => $days) {
            $journeySummary[] = [
                'bidang' => $bidangCode,
                'days' => $days,
                'duration_label' => $days > 0 ? $this->formatDaysAsYearsMonths($days) : 'Durasi belum tercatat',
            ];
        }

        $matched = $targetBidang === null
            ? true
            : ($currentBidang === $targetBidang || (($daysByBidang[$targetBidang] ?? 0) > 0));

        $currentDays = $daysByBidang[$currentBidang] ?? 0;
        $daysInTarget = $targetBidang !== null ? ($daysByBidang[$targetBidang] ?? 0) : $currentDays;

        return [
            'current_bidang' => $currentBidang,
            'current_duration_label' => $currentDays > 0 ? $this->formatDaysAsYearsMonths($currentDays) : 'Durasi belum tercatat',
            'journey_bidang' => $journeyBidang,
            'journey_summary' => $journeySummary,
            'days_by_bidang' => $daysByBidang,
            'matched' => $matched,
            'days_in_target' => $daysInTarget,
            'target_duration_label' => $daysInTarget > 0 ? $this->formatDaysAsYearsMonths($daysInTarget) : ($currentBidang === $targetBidang ? 'Saat ini' : '–'),
        ];
    }

    /**
     * @param  list<string>  $niks
     * @return Collection<string, Collection<int, JobHistory>>
     */
    private function preloadHistories(array $niks): Collection
    {
        $rows = collect();
        foreach (array_chunk($niks, 500) as $chunk) {
            $rows = $rows->concat(
                JobHistory::query()
                    ->applied()
                    ->whereIn('employee_nik', $chunk)
                    ->orderBy('tmt_awal')
                    ->orderBy('id')
                    ->get()
            );
        }

        return $rows->groupBy('employee_nik');
    }

    /**
     * @param  list<string>  $niks
     * @param  list<int>  $evalYears
     * @return Collection<string, Collection<int, Evaluation>>
     */
    private function preloadEvaluations(array $niks, array $evalYears): Collection
    {
        $rows = collect();
        foreach (array_chunk($niks, 500) as $chunk) {
            $rows = $rows->concat(
                Evaluation::query()
                    ->whereIn('employee_nik', $chunk)
                    ->whereIn('tahun', $evalYears)
                    ->get()
            );
        }

        return $rows->groupBy('employee_nik');
    }

    /**
     * Muat skor CLI referensi per NIK untuk setiap tahun pada jendela 9-Box (menghindari query N+1).
     *
     * @param  list<string>  $niks
     * @param  list<int>  $nineBoxYears
     * @return array<string, array<int, float>>
     */
    private function preloadCliScoresByTargetYear(array $niks, array $nineBoxYears): array
    {
        if ($niks === [] || $nineBoxYears === []) {
            return [];
        }

        $targetYearToCliYear = [];
        foreach ($nineBoxYears as $yr) {
            $cliYear = $this->recapService->resolveCliSourceYear($yr)['year'];
            if ($cliYear !== null) {
                $targetYearToCliYear[$yr] = $cliYear;
            }
        }

        if ($targetYearToCliYear === []) {
            return [];
        }

        $scoresByCliYear = [];
        foreach (array_unique(array_values($targetYearToCliYear)) as $cliYear) {
            $scoresByCliYear[$cliYear] = [];
            foreach (array_chunk($niks, 500) as $chunk) {
                $rows = Evaluation::query()
                    ->whereIn('employee_nik', $chunk)
                    ->where('tahun', $cliYear)
                    ->whereNotNull('skor_cli_9box')
                    ->get(['employee_nik', 'skor_cli_9box']);

                foreach ($rows as $row) {
                    $scoresByCliYear[$cliYear][$row->employee_nik] = (float) $row->skor_cli_9box;
                }
            }
        }

        $result = [];
        foreach ($targetYearToCliYear as $targetYear => $cliYear) {
            foreach ($scoresByCliYear[$cliYear] ?? [] as $nik => $score) {
                $result[$nik][$targetYear] = $score;
            }
        }

        return $result;
    }

    /**
     * @param  list<string>  $niks
     * @return Collection<string, Collection<int, EmployeeAssessment>>
     */
    private function preloadAssessments(array $niks): Collection
    {
        $rows = collect();
        foreach (array_chunk($niks, 500) as $chunk) {
            $rows = $rows->concat(
                EmployeeAssessment::query()
                    ->whereIn('employee_nik', $chunk)
                    ->orderByDesc('tanggal_pelaksanaan')
                    ->orderByDesc('id')
                    ->get()
            );
        }

        return $rows->groupBy('employee_nik');
    }

    /**
     * @param  Collection<string, Position>  $positions
     * @param  Collection<string, Position>  $positionsLower
     */
    private function resolveHistoryRmLevel(JobHistory $row, Collection $positions, Collection $positionsLower): ?string
    {
        if (blank($row->jabatan)) {
            return null;
        }

        $matchedPos = $this->findPosition((string) $row->jabatan, $positions, $positionsLower);
        if ($matchedPos && filled($matchedPos->rm_level)) {
            return (string) $matchedPos->rm_level;
        }

        return $this->positionResolver->classifyHistoryRow($row)['rm_level'];
    }

    /**
     * @param  Collection<string, Position>  $positions
     * @param  Collection<string, Position>  $positionsLower
     */
    private function findPosition(string $jabatan, Collection $positions, Collection $positionsLower): ?Position
    {
        $trimmed = trim($jabatan);
        if ($trimmed === '') {
            return null;
        }

        return $positions->get($trimmed) ?? $positionsLower->get(mb_strtolower($trimmed));
    }

    /**
     * Menggabungkan interval [start, end] yang tumpang tindih atau berurutan lalu menghitung total hari inklusif.
     *
     * @param  list<array{0: Carbon, 1: Carbon}>  $intervals
     */
    private function sumMergedIntervalDays(array $intervals): int
    {
        if ($intervals === []) {
            return 0;
        }

        usort($intervals, fn (array $a, array $b): int => $a[0]->getTimestamp() <=> $b[0]->getTimestamp());

        $merged = [];
        foreach ($intervals as [$start, $end]) {
            if ($merged === []) {
                $merged[] = [$start->copy(), $end->copy()];

                continue;
            }

            $lastIndex = count($merged) - 1;
            [$lastStart, $lastEnd] = $merged[$lastIndex];

            if ($start->lte($lastEnd->copy()->addDay())) {
                if ($end->gt($lastEnd)) {
                    $merged[$lastIndex][1] = $end->copy();
                }
            } else {
                $merged[] = [$start->copy(), $end->copy()];
            }
        }

        $totalDays = 0;
        foreach ($merged as [$start, $end]) {
            $totalDays += (int) $start->diffInDays($end) + 1;
        }

        return $totalDays;
    }

    private function formatDateDiff(Carbon $from, Carbon $to): string
    {
        $diff = $from->diff($to);
        $parts = [];
        if ($diff->y > 0) {
            $parts[] = $diff->y.' thn';
        }
        if ($diff->m > 0 || $diff->y === 0) {
            $parts[] = $diff->m.' bln';
        }

        return implode(' ', $parts);
    }

    private function formatDaysAsYearsMonths(int $days): string
    {
        $years = intdiv($days, 365);
        $remainingDays = $days % 365;
        $months = intdiv($remainingDays, 30);

        $parts = [];
        if ($years > 0) {
            $parts[] = $years.' thn';
        }
        if ($months > 0 || $years === 0) {
            $parts[] = $months.' bln';
        }

        return implode(' ', $parts);
    }

    /**
     * Rata-rata skor kinerja SMK-BK/APMS pada jendela 3 tahun sebagai tie-breaker meritokratis.
     *
     * @param  array<string, mixed>  $candidate
     */
    private function averagePerformanceScore(array $candidate): float
    {
        $records = $candidate['criteria']['kinerja']['details']['records'] ?? [];
        $scores = [];

        foreach ($records as $record) {
            $skor = $record['skor'] ?? null;
            if (is_numeric($skor)) {
                $scores[] = (float) $skor;
            }
        }

        if ($scores === []) {
            return -1.0;
        }

        return array_sum($scores) / count($scores);
    }

    private function normalizeBidang(?string $bidang): ?string
    {
        $clean = strtoupper(trim((string) $bidang));

        return array_key_exists($clean, Position::BIDANG_LIST) ? $clean : null;
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $candidates
     * @return array<string, int|float>
     */
    private function buildKpi(Collection $candidates, ?string $targetBidang): array
    {
        $total = $candidates->count();
        $qualified = $candidates->where('overall_status', SuccessionPolicy::OVERALL_QUALIFIED);
        $qualifiedCount = $qualified->count();
        $cleanCandidates = $candidates->where('is_sanctioned', false);
        $bestFitMaxPassed = $cleanCandidates->isNotEmpty()
            ? (int) $cleanCandidates->max('passed_count')
            : 0;
        $bestFitTopCount = $bestFitMaxPassed > 0
            ? $cleanCandidates->where('passed_count', $bestFitMaxPassed)->count()
            : 0;

        return [
            'total_candidates' => $total,
            'qualified_count' => $qualifiedCount,
            'qualified_rate' => $total > 0 ? round(($qualifiedCount / $total) * 100, 1) : 0.0,
            'lateral_qualified' => $qualified->where('movement', SuccessionPolicy::MOVEMENT_LATERAL)->count(),
            'vertical_qualified' => $qualified->where('movement', SuccessionPolicy::MOVEMENT_VERTICAL)->count(),
            'data_gap_count' => $candidates->where('overall_status', SuccessionPolicy::OVERALL_DATA_GAP)->count(),
            'not_qualified_count' => $candidates->where('overall_status', SuccessionPolicy::OVERALL_NOT_QUALIFIED)->count(),
            'experience_matched_qualified' => $targetBidang !== null
                ? $qualified->filter(fn (array $row): bool => (bool) ($row['experience']['matched'] ?? false))->count()
                : $qualifiedCount,
            'best_fit_max_passed' => $bestFitMaxPassed,
            'best_fit_top_count' => $bestFitTopCount,
        ];
    }

    /**
     * @return array<string, int|float>
     */
    private function emptyKpi(): array
    {
        return [
            'total_candidates' => 0,
            'qualified_count' => 0,
            'qualified_rate' => 0.0,
            'lateral_qualified' => 0,
            'vertical_qualified' => 0,
            'data_gap_count' => 0,
            'not_qualified_count' => 0,
            'experience_matched_qualified' => 0,
            'best_fit_max_passed' => 0,
            'best_fit_top_count' => 0,
        ];
    }
}
