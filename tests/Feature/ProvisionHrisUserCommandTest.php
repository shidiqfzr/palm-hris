<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\MasterAuditLog;
use App\Models\Position;
use App\Models\Unit;
use App\Models\UnitAlias;
use App\Models\User;
use App\Services\Data\MutasiRequest;
use App\Services\MutasiService;
use App\Services\PensiunService;
use App\Services\PenugasanSementaraService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * SUT: App\Console\Commands\ProvisionHrisUserCommand & App\Services\Auth\HrAccountLifecycleService.
 */
class ProvisionHrisUserCommandTest extends TestCase
{
    use RefreshDatabase;

    private function seedUnitsAndPositions(): void
    {
        $sdm = Unit::factory()->create(['nama' => 'Bagian Sumber Daya Manusia', 'is_active' => true]);
        $kebun = Unit::factory()->create(['nama' => 'Kebun Parindu', 'is_active' => true]);

        $kasubbag = Position::factory()->create(['nama' => 'Kepala Sub Bagian Pengembangan SDM & Talenta', 'rm_level' => 'RM-2', 'level' => 'Karpim']);
        $ktu = Position::factory()->create(['nama' => 'Kepala Tata Usaha Kebun', 'rm_level' => 'RM-2', 'level' => 'Karpim']);
        $asisten = Position::factory()->create(['nama' => 'Asisten Kebun', 'rm_level' => 'RM-3', 'level' => 'Karpim']);

        $sdm->positions()->attach($kasubbag->id, ['kuota' => 1, 'bidang' => 'UMU']);
        $kebun->positions()->attach($ktu->id, ['kuota' => 1, 'bidang' => 'KEU']);
        $kebun->positions()->attach($asisten->id, ['kuota' => 2, 'bidang' => 'TAN']);
    }

    public function test_provisions_bagian_sdm_employee_with_nik_as_username_and_audit_log(): void
    {
        $this->seedUnitsAndPositions();

        $employee = Employee::factory()->create([
            'nik' => '12345678',
            'nama' => 'Rina Wijaya',
            'jabatan' => 'Kepala Sub Bagian Pengembangan SDM & Talenta',
            'unit_kerja' => 'Bagian Sumber Daya Manusia',
        ]);

        $this->artisan('hris:user-provision', [
            'nik' => $employee->nik,
            '--role' => 'kasubbag_sdm',
            '--email' => 'rina.wijaya@ptpn4.co.id',
            '--password' => 'StrongPass2026!',
        ])->assertExitCode(0);

        $user = User::where('username', '12345678')->firstOrFail();
        $this->assertSame('12345678', $user->employee_nik);
        $this->assertSame('Rina Wijaya', $user->name);
        $this->assertSame('kasubbag_sdm', $user->role);
        $this->assertTrue(Hash::check('StrongPass2026!', $user->password));

        $log = MasterAuditLog::where('action', 'user.provisioned')->where('entity_id', $user->id)->firstOrFail();
        $this->assertSame('kasubbag_sdm', $log->new_values['role']);
    }

    public function test_refuses_non_sdm_employee_without_force_unit_and_accepts_with_reason(): void
    {
        $this->seedUnitsAndPositions();

        Employee::factory()->create([
            'nik' => '23456789',
            'nama' => 'Tono Kebun',
            'jabatan' => 'Asisten Kebun',
            'unit_kerja' => 'Kebun Parindu',
        ]);

        $this->artisan('hris:user-provision', [
            'nik' => '23456789',
            '--role' => 'kasubbag_sdm',
            '--password' => 'StrongPass2026!',
        ])->assertExitCode(1);

        $this->assertNull(User::where('username', '23456789')->first());

        $this->artisan('hris:user-provision', [
            'nik' => '23456789',
            '--role' => 'kabag_sdm',
            '--force-unit' => true,
            '--reason' => 'Penugasan transisi sebelum SK penempatan terbit',
            '--password' => 'StrongPass2026!',
        ])->assertExitCode(0);

        $user = User::where('username', '23456789')->firstOrFail();
        $this->assertSame('kabag_sdm', $user->role);

        // Routine profile edit does not revoke an explicit --force-unit assignment that never moved out of SDM.
        Employee::where('nik', '23456789')->firstOrFail()->update(['pendidikan_terakhir' => 'S2']);
        $this->assertSame('kabag_sdm', $user->fresh()->role);
    }

    public function test_accepts_non_sdm_employee_holding_active_plt_duty_in_bagian_sdm_and_revokes_when_plt_ends(): void
    {
        $this->seedUnitsAndPositions();

        $employee = Employee::factory()->create([
            'nik' => '34567890',
            'nama' => 'Surya Plt',
            'jabatan' => 'Asisten Kebun',
            'unit_kerja' => 'Kebun Parindu',
        ]);

        $duty = app(PenugasanSementaraService::class)->tambahPenugasan($employee, [
            'jabatan' => 'Kepala Bagian Sumber Daya Manusia',
            'unit_kerja' => 'Bagian Sumber Daya Manusia',
            'status_penugasan' => Employee::STATUS_PLT,
            'tmt_awal' => now()->subMonth()->toDateString(),
        ]);

        $this->artisan('hris:user-provision', [
            'nik' => '34567890',
            '--role' => 'kabag_sdm',
            '--password' => 'StrongPass2026!',
        ])->assertExitCode(0);

        $user = User::where('username', '34567890')->firstOrFail();
        $this->assertSame('kabag_sdm', $user->role);
        $this->assertSame('Plt. Kepala Bagian Sumber Daya Manusia', $user->positionTitle());

        app(PenugasanSementaraService::class)->cabutPenugasan($duty, now()->toDateString());

        $this->assertSame('user', $user->fresh()->role);
        $this->assertDatabaseHas('master_audit_logs', [
            'action' => 'user.hr_access_revoked',
            'entity_id' => $user->id,
        ]);
    }

    public function test_mutating_an_sdm_user_out_of_bagian_sdm_automatically_revokes_hr_role(): void
    {
        $this->seedUnitsAndPositions();

        $employee = Employee::factory()->create([
            'nik' => '45678901',
            'nama' => 'Mutasi SDM',
            'jabatan' => 'Kepala Sub Bagian Pengembangan SDM & Talenta',
            'unit_kerja' => 'Bagian Sumber Daya Manusia',
            'tmt_unit_kerja' => now()->subYears(3)->toDateString(),
            'tanggal_dalam_jabatan' => now()->subYears(3)->toDateString(),
        ]);

        $user = User::factory()->create([
            'username' => '45678901',
            'employee_nik' => '45678901',
            'name' => 'Mutasi SDM',
        ]);
        $user->role = 'kasubbag_sdm';
        $user->save();

        app(MutasiService::class)->processMutasi(new MutasiRequest(
            employeeNik: '45678901',
            targetJabatan: 'Kepala Tata Usaha Kebun',
            targetUnitKerja: 'Kebun Parindu',
            tmtAwal: now()->toDateString(),
            jenisMutasi: 'MUTASI_UNIT',
            nomorSk: 'SK/DIR/2026/901',
            tanggalSk: now()->toDateString(),
            statusJabatan: 'Definitif',
            isDispensasi: true,
            alasanDispensasi: 'Nota Dinas Direksi PTPN IV Regional V',
        ));

        $this->assertSame('user', $user->fresh()->role);
        $this->assertDatabaseHas('master_audit_logs', [
            'action' => 'user.hr_access_revoked',
            'entity_id' => $user->id,
        ]);
    }

    public function test_unit_alias_recognizes_renamed_bagian_sdm(): void
    {
        $sdm = Unit::factory()->create(['nama' => 'Bagian SDM & Manajemen Talenta', 'is_active' => true]);
        UnitAlias::remember($sdm, 'Bagian Sumber Daya Manusia', 'test');

        $employee = Employee::factory()->create([
            'nik' => '56789012',
            'nama' => 'Alias SDM',
            'jabatan' => 'Kepala Bagian',
            'unit_kerja' => 'Bagian SDM & Manajemen Talenta',
        ]);

        $this->artisan('hris:user-provision', [
            'nik' => '56789012',
            '--role' => 'kabag_sdm',
            '--password' => 'StrongPass2026!',
        ])->assertExitCode(0);

        $this->assertSame('kabag_sdm', User::where('username', '56789012')->value('role'));
    }

    public function test_separation_revokes_hr_role_blocks_login_and_terminates_active_session(): void
    {
        $employee = Employee::factory()->create([
            'nik' => '67890123',
            'nama' => 'Pensiun SDM',
            'jabatan' => 'Kepala Bagian Sumber Daya Manusia',
            'unit_kerja' => 'Bagian Sumber Daya Manusia',
            'tanggal_lahir' => '1970-01-01',
        ]);

        $user = User::factory()->create([
            'username' => '67890123',
            'employee_nik' => '67890123',
            'name' => 'Pensiun SDM',
            'password' => Hash::make('StrongPass2026!'),
        ]);
        $user->role = 'kabag_sdm';
        $user->save();

        // Provision command rejects separated employees once separated.
        app(PensiunService::class)->separate($employee, Employee::ALASAN_PENSIUN, now()->subDay(), 'SK/PEN/2026/01', now()->subDay());

        $this->assertSame('user', $user->fresh()->role);
        $this->assertDatabaseHas('master_audit_logs', [
            'action' => 'user.hr_access_revoked',
            'entity_id' => $user->id,
        ]);

        // Separated account cannot log in (even with valid credentials).
        $this->from(route('login'))
            ->post(route('login.submit'), ['username' => '67890123', 'password' => 'StrongPass2026!'])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('username');
        $this->assertGuest();

        // Active session on staff or HR routes is terminated cleanly.
        $this->actingAs($user->fresh())
            ->get(route('user.employees.index'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('username');
        $this->assertGuest();

        $this->artisan('hris:user-provision', [
            'nik' => '67890123',
            '--role' => 'user',
            '--password' => 'StrongPass2026!',
        ])->assertExitCode(1);
    }

    public function test_provisioning_rejects_weak_passwords(): void
    {
        $this->artisan('hris:user-provision', [
            'nik' => '78901234',
            '--role' => 'kasubbag_sdm',
            '--name' => 'Pre Import Admin',
            '--password' => 'ptpn4reg5',
        ])->assertExitCode(1);

        $this->assertNull(User::where('username', '78901234')->first());
    }
}
