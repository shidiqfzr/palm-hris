<?php

namespace Tests\Unit;

use App\Models\User;
use App\Support\HrisPermission;
use Tests\TestCase;

class HrisPermissionTest extends TestCase
{
    public function test_kasubbag_sdm_is_maker_without_approver_or_permanent_delete_rights(): void
    {
        foreach ([
            HrisPermission::MUTASI_PREPARE,
            HrisPermission::STRUKTUR_PREPARE,
            HrisPermission::PENILAIAN_MANAGE,
            HrisPermission::PELATIHAN_MANAGE,
            HrisPermission::MPP_MANAGE,
            HrisPermission::KARYAWAN_MANAGE,
            HrisPermission::KARYAWAN_IMPORT,
            HrisPermission::KARYAWAN_EXPORT,
            HrisPermission::PENILAIAN_VIEW,
        ] as $allowed) {
            $this->assertTrue(HrisPermission::roleHas(HrisPermission::ROLE_KASUBBAG_SDM, $allowed), $allowed);
        }

        foreach ([
            HrisPermission::MUTASI_APPROVE,
            HrisPermission::STRUKTUR_APPROVE,
            HrisPermission::MPP_APPROVE,
            HrisPermission::KARYAWAN_DELETE,
        ] as $denied) {
            $this->assertFalse(HrisPermission::roleHas(HrisPermission::ROLE_KASUBBAG_SDM, $denied), $denied);
        }
    }

    public function test_kabag_sdm_is_approver_without_maker_or_draft_entry_rights(): void
    {
        foreach ([
            HrisPermission::MUTASI_APPROVE,
            HrisPermission::STRUKTUR_APPROVE,
            HrisPermission::MPP_APPROVE,
            HrisPermission::KARYAWAN_DELETE,
            HrisPermission::KARYAWAN_MANAGE,
            HrisPermission::KARYAWAN_IMPORT,
            HrisPermission::KARYAWAN_EXPORT,
            HrisPermission::PENILAIAN_VIEW,
        ] as $allowed) {
            $this->assertTrue(HrisPermission::roleHas(HrisPermission::ROLE_KABAG_SDM, $allowed), $allowed);
        }

        foreach ([
            HrisPermission::MUTASI_PREPARE,
            HrisPermission::STRUKTUR_PREPARE,
            HrisPermission::PENILAIAN_MANAGE,
            HrisPermission::PELATIHAN_MANAGE,
            HrisPermission::MPP_MANAGE,
        ] as $denied) {
            $this->assertFalse(HrisPermission::roleHas(HrisPermission::ROLE_KABAG_SDM, $denied), $denied);
        }
    }

    public function test_hr_portal_access_and_role_labels_cover_functional_sdm_roles(): void
    {
        $this->assertTrue(HrisPermission::canAccessHrPortal(User::factory()->make(['role' => HrisPermission::ROLE_KABAG_SDM])));
        $this->assertTrue(HrisPermission::canAccessHrPortal(User::factory()->make(['role' => HrisPermission::ROLE_KASUBBAG_SDM])));
        $this->assertFalse(HrisPermission::canAccessHrPortal(User::factory()->make(['role' => 'admin'])));
        $this->assertFalse(HrisPermission::canAccessHrPortal(User::factory()->make(['role' => HrisPermission::ROLE_USER])));
        $this->assertFalse(HrisPermission::canAccessHrPortal(null));

        $this->assertSame('Kepala Bagian SDM', User::factory()->make(['role' => 'kabag_sdm'])->roleLabel());
        $this->assertSame('Kepala Sub Bagian SDM', User::factory()->make(['role' => 'kasubbag_sdm'])->roleLabel());
        $this->assertSame('Karyawan', User::factory()->make(['role' => 'user'])->roleLabel());
    }

    public function test_unknown_or_missing_roles_hold_nothing(): void
    {
        $this->assertFalse(HrisPermission::roleHas('admin', HrisPermission::MUTASI_PREPARE));
        $this->assertFalse(HrisPermission::roleHas('admin', HrisPermission::MUTASI_APPROVE));
        $this->assertFalse(HrisPermission::roleHas('user', HrisPermission::MUTASI_PREPARE));
        $this->assertFalse(HrisPermission::roleHas(null, HrisPermission::MUTASI_APPROVE));
        $this->assertFalse(HrisPermission::roleHas('kabag_sdm', 'unknown.permission'));
    }

    public function test_a_new_role_is_granted_through_config_only(): void
    {
        config(['hris.permissions' => ['mutasi.approve' => ['kabag_sdm', 'hr_manager']] + config('hris.permissions')]);

        $this->assertTrue(HrisPermission::roleHas('hr_manager', HrisPermission::MUTASI_APPROVE));
        $this->assertFalse(HrisPermission::roleHas('hr_manager', HrisPermission::MUTASI_PREPARE));
    }
}
