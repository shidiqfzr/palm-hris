<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Role-based permissions (SECURITY.md §3). The role => permission map lives in config('hris.permissions'),
 * so a new role only needs a config entry; code always checks a permission, never a role name.
 */
final class HrisPermission
{
    public const ROLE_KABAG_SDM = 'kabag_sdm';

    public const ROLE_KASUBBAG_SDM = 'kasubbag_sdm';

    public const ROLE_USER = 'user';

    /** Prepare, save and submit chain mutation proposals. */
    public const MUTASI_PREPARE = 'mutasi.prepare';

    /** Approve or reject proposals, or issue the SK directly when approval is not required. */
    public const MUTASI_APPROVE = 'mutasi.approve';

    /** Whole employee import flow: upload, preview, commit, reports, and batch approval, rejection and rollback. */
    public const KARYAWAN_IMPORT = 'karyawan.import';

    /** Manage employee profile records, job histories, separations, and concurrent duties. */
    public const KARYAWAN_MANAGE = 'karyawan.manage';

    /** Permanently delete employee master records (approver oversight action). */
    public const KARYAWAN_DELETE = 'karyawan.delete';

    /** Export employee, formasi, and bezetting reports. */
    public const KARYAWAN_EXPORT = 'karyawan.export';

    /** Draft, review, submit and cancel organisation structure decrees (SK). */
    public const STRUKTUR_PREPARE = 'struktur.prepare';

    /** Approve or reject organisation structure decrees (SK). */
    public const STRUKTUR_APPROVE = 'struktur.approve';

    /** View confidential employee evaluations, 9-box talent grid, and assessments. */
    public const PENILAIAN_VIEW = 'penilaian.view';

    /** Create, edit, and delete employee evaluations and assessments. */
    public const PENILAIAN_MANAGE = 'penilaian.manage';

    /** Manage employee training records, participants, and certificates. */
    public const PELATIHAN_MANAGE = 'pelatihan.manage';

    /** Manage MPP supply plans and capture/refresh monthly period drafts. */
    public const MPP_MANAGE = 'mpp.manage';

    /** Close and reopen official monthly MPP periods. */
    public const MPP_APPROVE = 'mpp.approve';

    /** Register every configured permission as a Gate ability. */
    public static function register(): void
    {
        foreach (array_keys((array) config('hris.permissions', [])) as $ability) {
            Gate::define($ability, fn (User $user) => self::roleHas($user->role, $ability));
        }
    }

    /**
     * Roles permitted to access the HR management workspace (`/admin/*`).
     *
     * @return list<string>
     */
    public static function hrPortalRoles(): array
    {
        return array_values((array) config('hris.hr_portal_roles', [self::ROLE_KABAG_SDM, self::ROLE_KASUBBAG_SDM]));
    }

    public static function canAccessHrPortal(?User $user): bool
    {
        return $user !== null && in_array($user->role, self::hrPortalRoles(), true);
    }

    public static function roleHas(?string $role, string $ability): bool
    {
        // Read the whole map: ability names contain a dot, which config() would treat as a nested path
        $roles = (array) (((array) config('hris.permissions', []))[$ability] ?? []);

        return $role !== null && in_array($role, $roles, true);
    }
}
