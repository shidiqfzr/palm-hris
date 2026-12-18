<?php

namespace App\Services\Auth;

use App\Models\Employee;
use App\Models\JobHistory;
use App\Models\MasterAuditLog;
use App\Models\UnitAlias;
use App\Models\User;
use App\Support\HrisPermission;
use Illuminate\Support\Facades\DB;

/**
 * Coordinates employee-linked HR account eligibility across separation, transfers, and concurrent duties
 * (SECURITY.md §3, AGENTS.md rule 9).
 */
class HrAccountLifecycleService
{
    public function isHrUnit(?string $unitName): bool
    {
        if (blank($unitName)) {
            return false;
        }

        $targetKey = UnitAlias::keyFor((string) $unitName);
        $configuredKeys = array_map(
            fn (string $name): string => UnitAlias::keyFor($name),
            (array) config('hris.hr_unit_names', ['Bagian Sumber Daya Manusia'])
        );

        if (in_array($targetKey, $configuredKeys, true)) {
            return true;
        }

        $aliasMap = UnitAlias::activeMap();
        if (isset($aliasMap[$targetKey]) && in_array(UnitAlias::keyFor($aliasMap[$targetKey]), $configuredKeys, true)) {
            return true;
        }

        foreach ($aliasMap as $aliasKey => $canonicalName) {
            if (in_array($aliasKey, $configuredKeys, true) && UnitAlias::keyFor($canonicalName) === $targetKey) {
                return true;
            }
        }

        return false;
    }

    /** Active Plt/Pj concurrent assignment in an HR unit (excludes primary Definitif/Pjs rows). */
    public function activeHrConcurrentDuty(Employee $employee): ?JobHistory
    {
        $candidates = JobHistory::query()
            ->where('employee_nik', $employee->nik)
            ->where('is_applied', true)
            ->whereNull('tmt_akhir')
            ->where(function ($query): void {
                $query->whereIn('status_penugasan', [Employee::STATUS_PLT, Employee::STATUS_PJ])
                    ->orWhere('jenis_mutasi', 'PENUGASAN_SEMENTARA');
            })
            ->orderByDesc('tmt_awal')
            ->orderByDesc('id')
            ->get();

        foreach ($candidates as $duty) {
            if ($this->isHrUnit($duty->unit_kerja)) {
                return $duty;
            }
        }

        return null;
    }

    public function holdsHrAssignment(Employee $employee): bool
    {
        if ($employee->isSeparated()) {
            return false;
        }

        return $this->isHrUnit($employee->unit_kerja) || $this->activeHrConcurrentDuty($employee) !== null;
    }

    public function isLoginBlocked(User $user): bool
    {
        $employee = $user->employee;

        return $employee !== null && $employee->isSeparated();
    }

    public function revokeOnSeparation(Employee $employee, ?User $actor = null): bool
    {
        return $this->revokeHrPortalRole(
            $employee,
            $actor,
            'Akses portal SDM dicabut otomatis karena karyawan berhenti atau pensiun.'
        );
    }

    public function syncOnUnitChange(Employee $employee, ?string $previousUnit, ?User $actor = null): bool
    {
        if (! $this->isHrUnit($previousUnit) || $this->holdsHrAssignment($employee)) {
            return false;
        }

        return $this->revokeHrPortalRole(
            $employee,
            $actor,
            'Akses portal SDM dicabut otomatis karena mutasi keluar dari Bagian Sumber Daya Manusia.'
        );
    }

    public function syncOnConcurrentEnded(Employee $employee, ?string $closedUnit, ?User $actor = null): bool
    {
        if (! $this->isHrUnit($closedUnit) || $this->holdsHrAssignment($employee)) {
            return false;
        }

        return $this->revokeHrPortalRole(
            $employee,
            $actor,
            'Akses portal SDM dicabut otomatis karena penugasan sementara di Bagian Sumber Daya Manusia berakhir.'
        );
    }

    private function revokeHrPortalRole(Employee $employee, ?User $actor, string $reason): bool
    {
        $user = User::query()->where('employee_nik', $employee->nik)->first();
        if ($user === null || ! HrisPermission::canAccessHrPortal($user)) {
            return false;
        }

        $oldRole = $user->role;

        DB::transaction(function () use ($user, $oldRole, $actor, $reason): void {
            $user->role = HrisPermission::ROLE_USER;
            $user->save();

            MasterAuditLog::record(
                $actor,
                'user.hr_access_revoked',
                'user',
                $user->id,
                $user->displayName(),
                ['role' => $oldRole],
                ['role' => HrisPermission::ROLE_USER],
                $reason,
            );
        });

        return true;
    }
}
