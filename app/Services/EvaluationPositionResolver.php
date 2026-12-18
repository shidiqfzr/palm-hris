<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\JobHistory;
use App\Models\Position;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Resolves historical organizational position snapshots (jabatan, unit_kerja, rm_level, bidang_tugas)
 * strictly from Riwayat Karir (`job_histories`), never fabricating history from current `employees`
 * (DOMAIN.md §2.3 & §9.5a).
 */
class EvaluationPositionResolver
{
    /** @var Collection<string, Position>|null */
    private ?Collection $positionsCache = null;

    /** @var array<string, string> */
    private array $rmLevelCache = [];

    public function __construct(
        private ?ManPowerPlanningService $planning = null,
    ) {
        $this->planning ??= app(ManPowerPlanningService::class);
    }

    /**
     * Preloads applied career history rows grouped by employee_nik for bulk operations.
     *
     * @param  array<int, string>  $niks
     * @return Collection<string, Collection<int, JobHistory>>
     */
    public function preloadHistoriesForNiks(array $niks): Collection
    {
        $uniqueNiks = array_values(array_unique(array_filter(array_map('strval', $niks), fn (string $nik): bool => $nik !== '')));

        if ($uniqueNiks === []) {
            return collect();
        }

        $rows = collect();
        foreach (array_chunk($uniqueNiks, 500) as $nikChunk) {
            $chunkRows = JobHistory::query()
                ->applied()
                ->whereIn('employee_nik', $nikChunk)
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
                    'sumber',
                    'jenis_perubahan_terdeteksi',
                    'is_applied',
                    'deleted_at',
                ]);
            $rows = $rows->concat($chunkRows);
        }

        return $rows->groupBy('employee_nik');
    }

    /**
     * Resolves the snapshot for an annual evaluation year using longest-tenure within [Jan 1 .. Dec 31]
     * (tie-breaker: latest tmt_awal, then highest id), prioritizing primary seats over concurrent duties.
     *
     * @param  Collection<int, JobHistory>|null  $preloadedHistories
     * @return array{jabatan: ?string, unit_kerja: ?string, rm_level: ?string, bidang_tugas: ?string}
     */
    public function resolveForEvaluationYear(string $nik, int $tahun, ?Collection $preloadedHistories = null): array
    {
        $yearStart = Carbon::create($tahun, 1, 1)->startOfDay();
        $yearEnd = Carbon::create($tahun, 12, 31)->startOfDay();

        $histories = $this->eligibleHistories($nik, $preloadedHistories);

        $overlapping = $histories->filter(function (JobHistory $row) use ($yearStart, $yearEnd): bool {
            $rowStart = $this->startOf($row);
            $rowEnd = $this->endOf($row, $yearEnd);

            return $rowStart->lte($yearEnd) && $rowEnd->gte($yearStart);
        });

        if ($overlapping->isEmpty()) {
            return [
                'jabatan' => null,
                'unit_kerja' => null,
                'rm_level' => null,
                'bidang_tugas' => null,
            ];
        }

        $candidates = $this->prioritizePrimary($overlapping);

        /** @var JobHistory $winner */
        $winner = $candidates
            ->sort(function (JobHistory $a, JobHistory $b) use ($yearStart, $yearEnd): int {
                $daysA = $this->overlapDays($a, $yearStart, $yearEnd);
                $daysB = $this->overlapDays($b, $yearStart, $yearEnd);

                if ($daysA !== $daysB) {
                    return $daysB <=> $daysA;
                }

                $startA = $this->startOf($a)->getTimestamp();
                $startB = $this->startOf($b)->getTimestamp();

                if ($startA !== $startB) {
                    return $startB <=> $startA;
                }

                return (int) $b->id <=> (int) $a->id;
            })
            ->first();

        $derived = $this->deriveClassification($winner);

        return [
            'jabatan' => filled($winner->jabatan) ? (string) $winner->jabatan : null,
            'unit_kerja' => filled($winner->unit_kerja) ? (string) $winner->unit_kerja : null,
            'rm_level' => $derived['rm_level'],
            'bidang_tugas' => $derived['bidang_tugas'],
        ];
    }

    /**
     * Resolves the point-in-time snapshot active on the assessment execution date
     * (tie-breaker: latest tmt_awal, then highest id), prioritizing primary seats over concurrent duties.
     *
     * @param  Collection<int, JobHistory>|null  $preloadedHistories
     * @return array{jabatan: ?string, unit_kerja: ?string, rm_level: ?string}
     */
    public function resolveForAssessmentDate(
        string $nik,
        CarbonInterface|string|null $tanggalPelaksanaan,
        ?Collection $preloadedHistories = null,
    ): array {
        $dateStr = $this->dateString($tanggalPelaksanaan);
        if ($dateStr === null) {
            return [
                'jabatan' => null,
                'unit_kerja' => null,
                'rm_level' => null,
            ];
        }

        $histories = $this->eligibleHistories($nik, $preloadedHistories);

        $covering = $histories->filter(function (JobHistory $row) use ($dateStr): bool {
            $rowStart = $this->dateString($row->tmt_awal);
            if ($rowStart === null) {
                return false;
            }

            $rowEnd = $this->dateString($row->tmt_akhir);
            if ($rowEnd !== null && $rowEnd < $rowStart) {
                $rowEnd = $rowStart;
            }

            return $rowStart <= $dateStr && ($rowEnd === null || $rowEnd >= $dateStr);
        });

        if ($covering->isEmpty()) {
            return [
                'jabatan' => null,
                'unit_kerja' => null,
                'rm_level' => null,
            ];
        }

        $candidates = $this->prioritizePrimary($covering);

        /** @var JobHistory $winner */
        $winner = $candidates
            ->sort(function (JobHistory $a, JobHistory $b): int {
                $startA = $this->dateString($a->tmt_awal) ?? '';
                $startB = $this->dateString($b->tmt_awal) ?? '';

                if ($startA !== $startB) {
                    return $startB <=> $startA;
                }

                return (int) $b->id <=> (int) $a->id;
            })
            ->first();

        return [
            'jabatan' => filled($winner->jabatan) ? (string) $winner->jabatan : null,
            'unit_kerja' => filled($winner->unit_kerja) ? (string) $winner->unit_kerja : null,
            'rm_level' => $this->deriveRmLevel($winner),
        ];
    }

    /**
     * @param  Collection<int, JobHistory>|null  $preloadedHistories
     * @return Collection<int, JobHistory>
     */
    private function eligibleHistories(string $nik, ?Collection $preloadedHistories): Collection
    {
        if ($nik === '') {
            return collect();
        }

        $rows = $preloadedHistories ?? $this->preloadHistoriesForNiks([$nik])->get($nik, collect());

        return $rows->filter(function (JobHistory $row): bool {
            if (! $row->is_applied) {
                return false;
            }

            if ($row->deleted_at !== null) {
                return false;
            }

            if ($row->tmt_awal === null) {
                return false;
            }

            return filled($row->jabatan) || filled($row->unit_kerja);
        })->values();
    }

    /**
     * Prefers primary seat rows over concurrent Tugas Rangkap (`TUGAS_RANGKAP`, `impor`, `Plt`, `Pj`).
     *
     * @param  Collection<int, JobHistory>  $rows
     * @return Collection<int, JobHistory>
     */
    private function prioritizePrimary(Collection $rows): Collection
    {
        $primary = $rows->filter(fn (JobHistory $row): bool => ! $row->isConcurrent());

        return $primary->isNotEmpty() ? $primary : $rows;
    }

    private function startOf(JobHistory $row): Carbon
    {
        return Carbon::parse($row->tmt_awal)->startOfDay();
    }

    private function endOf(JobHistory $row, Carbon $openFallback): Carbon
    {
        $start = $this->startOf($row);
        $end = $row->tmt_akhir ? Carbon::parse($row->tmt_akhir)->startOfDay() : $openFallback->copy();

        return $end->lt($start) ? $start : $end;
    }

    private function overlapDays(JobHistory $row, Carbon $windowStart, Carbon $windowEnd): int
    {
        $rowStart = $this->startOf($row);
        $rowEnd = $this->endOf($row, $windowEnd);

        $overlapStart = $rowStart->gt($windowStart) ? $rowStart : $windowStart;
        $overlapEnd = $rowEnd->lt($windowEnd) ? $rowEnd : $windowEnd;

        if ($overlapEnd->lt($overlapStart)) {
            return 0;
        }

        return (int) $overlapStart->diffInDays($overlapEnd) + 1;
    }

    /**
     * Resolves RM Band and Bidang Fungsional for a historical JobHistory row via ManPowerPlanningService.
     *
     * @return array{rm_level: ?string, bidang_tugas: ?string}
     */
    public function classifyHistoryRow(JobHistory $row): array
    {
        return $this->deriveClassification($row);
    }

    /**
     * Delegates RM Band and Bidang Fungsional calculation to ManPowerPlanningService (AGENTS.md / DOMAIN.md §9.1).
     *
     * @return array{rm_level: ?string, bidang_tugas: ?string}
     */
    private function deriveClassification(JobHistory $row): array
    {
        if (blank($row->jabatan)) {
            return [
                'rm_level' => null,
                'bidang_tugas' => null,
            ];
        }

        $synthetic = new Employee([
            'jabatan' => (string) $row->jabatan,
            'unit_kerja' => (string) ($row->unit_kerja ?? ''),
            'level' => $row->level,
            'golongan' => $row->golongan,
            'job_grade' => $row->job_grade,
            'rm_level' => null,
        ]);

        return [
            'rm_level' => $this->deriveRmLevel($row),
            'bidang_tugas' => $this->planning->determineBidang($synthetic),
        ];
    }

    private function deriveRmLevel(JobHistory $row): ?string
    {
        if (blank($row->jabatan)) {
            return null;
        }

        $cacheKey = "{$row->jabatan}|{$row->level}|{$row->golongan}|{$row->job_grade}";
        if (isset($this->rmLevelCache[$cacheKey])) {
            return $this->rmLevelCache[$cacheKey];
        }

        $synthetic = new Employee([
            'jabatan' => (string) $row->jabatan,
            'unit_kerja' => (string) ($row->unit_kerja ?? ''),
            'level' => $row->level,
            'golongan' => $row->golongan,
            'job_grade' => $row->job_grade,
            'rm_level' => null,
        ]);

        return $this->rmLevelCache[$cacheKey] = $this->planning->determineRmLevel($synthetic, $this->positions());
    }

    /**
     * @return Collection<string, Position>
     */
    private function positions(): Collection
    {
        return $this->positionsCache ??= Position::getAllCached();
    }

    private function dateString(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof CarbonInterface) {
            return $value->format('Y-m-d');
        }

        $str = trim((string) $value);
        if ($str === '') {
            return null;
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}/', $str) === 1) {
            return substr($str, 0, 10);
        }

        return Carbon::parse($str)->format('Y-m-d');
    }
}
