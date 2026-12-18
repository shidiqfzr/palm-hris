<?php

namespace App\Services\Mutasi;

use App\Models\Employee;
use App\Models\JobHistory;
use App\Services\Auth\HrAccountLifecycleService;
use App\Services\Data\MutasiRequest;
use App\Services\JobVacancyService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The only write path of a placement: mirrors it onto the employee master record
 * and appends the job history row (audit trail, SECURITY.md §5).
 */
class PlacementWriter
{
    /**
     * Single write path that mirrors a placement onto the employee master record.
     * Bypasses EmployeeObserver (which would otherwise open a duplicate history row).
     * Public so manual history maintenance reuses it instead of copying the payload.
     *
     * @param  array<string, mixed>  $attributes  rm_level, level, golongan, job_grade, status_penugasan, ...
     */
    public function apply(
        Employee $employee,
        string $jabatan,
        string $unitKerja,
        string $tmt,
        array $attributes = []
    ): void {
        $payload = array_merge([
            'jabatan' => $jabatan,
            'unit_kerja' => $unitKerja,
            'tanggal_dalam_jabatan' => $tmt,
            'tmt_unit_kerja' => $tmt,
        ], $attributes);

        // A missing job grade must never overwrite the one on record
        if (blank($payload['job_grade'] ?? null)) {
            unset($payload['job_grade']);
        }

        $previousUnit = $employee->unit_kerja;

        Employee::withoutEvents(fn () => $employee->update($payload));

        app(HrAccountLifecycleService::class)->syncOnUnitChange($employee, $previousUnit, auth()->user());
    }

    /**
     * Record a new job history entry (audit trail, SECURITY.md §5).
     *
     * @param  array<string, mixed>  $profile  level, golongan, job_grade the employee holds in the new position
     * @param  array<string, mixed>  $overrides  columns that differ from the request (catatan, batch_id, ...)
     */
    public function recordHistory(
        Employee $employee,
        string $jabatan,
        string $unitKerja,
        MutasiRequest $request,
        array $profile,
        array $overrides = []
    ): JobHistory {
        return JobHistory::create(array_merge([
            'batch_id' => null,
            'chain_order' => null,
            'is_applied' => ! $request->isFuture(),
            'employee_nik' => $employee->nik,
            'created_by' => $request->createdBy,
            'jabatan' => $jabatan,
            'unit_kerja' => $unitKerja,
            'level' => $profile['level'] ?? $employee->level,
            'golongan' => $profile['golongan'] ?? $employee->golongan,
            'job_grade' => filled($profile['job_grade'] ?? null) ? (int) $profile['job_grade'] : $employee->job_grade,
            'tmt_awal' => $request->tmtAwal,
            'tmt_akhir' => null,
            'tmt_akhir_estimasi' => $request->tmtAkhirEstimasi,
            'tanggal_berakhir_sanksi' => $request->tanggalBerakhirSanksi,
            'status_penugasan' => $request->statusJabatan,
            'jenis_mutasi' => $request->jenisMutasi,
            'nomor_sk' => $request->nomorSk,
            'tanggal_sk' => $request->tanggalSk,
            'file_sk' => $request->fileSk,
            'catatan' => $request->catatan ?? $request->defaultCatatan(),
            'is_dispensasi' => $request->isDispensasi,
            'alasan_dispensasi' => $request->alasanDispensasi,
            'catatan_kepatuhan' => $request->catatanKepatuhan,
        ], $overrides));
    }

    /**
     * Close open acting (Pj/Plt/Pjs) histories superseded by a Definitif appointment on the target seat
     * (always closes the incoming employee's own acting assignment on that seat, plus the oldest excess
     * acting rows whenever definitive + acting holders would exceed seat quota). Must run in DB::transaction().
     */
    public function closeSupersededActingAssignments(
        string $jabatan,
        string $unitKerja,
        string $tmtAwal,
        string $incomingNik,
        ?int $kuota = null,
    ): int {
        $actingRows = JobHistory::query()
            ->where('jabatan', $jabatan)
            ->where('unit_kerja', $unitKerja)
            ->where('is_applied', true)
            ->whereNull('tmt_akhir')
            ->whereIn(DB::raw('lower(trim(status_penugasan))'), JobVacancyService::ACTING_STATUSES)
            ->orderBy('tmt_awal')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        if ($actingRows->isEmpty()) {
            return 0;
        }

        $tmtAkhir = Carbon::parse($tmtAwal)->subDay()->toDateString();
        $closed = 0;

        $remaining = collect();
        foreach ($actingRows as $row) {
            if ((string) $row->employee_nik === $incomingNik) {
                $row->update(['tmt_akhir' => $tmtAkhir]);
                $closed++;
            } else {
                $remaining->push($row);
            }
        }

        if ($remaining->isEmpty()) {
            return $closed;
        }

        if ($kuota === null) {
            $quotaRow = DB::table('position_unit')
                ->join('units', 'units.id', '=', 'position_unit.unit_id')
                ->join('positions', 'positions.id', '=', 'position_unit.position_id')
                ->where('units.nama', $unitKerja)
                ->where('positions.nama', $jabatan)
                ->first(['position_unit.kuota']);
            $kuota = $quotaRow === null ? 1 : (int) $quotaRow->kuota;
        }

        $definitiveCount = Employee::query()
            ->aktif()
            ->where('jabatan', $jabatan)
            ->where('unit_kerja', $unitKerja)
            ->get(['nik', 'status_penugasan'])
            ->reject(fn (Employee $emp) => JobVacancyService::isActing($emp->status_penugasan))
            ->count();

        $excess = max(0, ($definitiveCount + $remaining->count()) - max(0, $kuota));
        foreach ($remaining->take($excess) as $row) {
            $row->update(['tmt_akhir' => $tmtAkhir]);
            $closed++;
        }

        return $closed;
    }
}
