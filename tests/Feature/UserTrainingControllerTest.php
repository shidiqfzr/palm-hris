<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Training;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * SUT: App\Http\Controllers\User\TrainingController (portal pelatihan khusus karyawan & isolasi privasi UU PDP).
 */
class UserTrainingControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_employee_sees_only_enrolled_trainings_without_budget_figures_and_can_download_own_certificate(): void
    {
        Storage::fake('local');

        $alice = Employee::factory()->create(['nik' => '13004521', 'nama' => 'ALICE']);
        $bob = Employee::factory()->create(['nik' => '13004522', 'nama' => 'BOB']);

        $aliceUser = User::factory()->create(['role' => 'user', 'employee_nik' => $alice->nik]);

        $enrolled = Training::create([
            'judul' => 'Pelatihan Alice',
            'jenis' => 'Soft Competency',
            'metode' => 'Online',
            'tanggal_mulai' => '2026-04-01',
            'tanggal_akhir' => '2026-04-02',
            'biaya_tiket_peserta' => 1500000,
            'biaya_pelatihan' => 7500000,
            'penyelenggara' => 'PTPN IV',
            'bidang_pelatihan' => 'UMU',
            'jam_belajar_per_hari' => 4,
            'jumlah_man_hours' => 8,
        ]);

        $other = Training::create([
            'judul' => 'Pelatihan Khusus Bob',
            'jenis' => 'Hard Competency',
            'metode' => 'Offline',
            'tanggal_mulai' => '2026-05-01',
            'tanggal_akhir' => '2026-05-02',
            'biaya_tiket_peserta' => 2000000,
            'biaya_pelatihan' => 9000000,
            'penyelenggara' => 'LPP',
            'bidang_pelatihan' => 'TAN',
            'jam_belajar_per_hari' => 8,
            'jumlah_man_hours' => 16,
        ]);

        Storage::disk('local')->put('sertifikat/alice-cert.pdf', UploadedFile::fake()->create('alice-cert.pdf', 50)->get());
        $enrolled->employees()->attach($alice->nik, ['sertifikat' => 'sertifikat/alice-cert.pdf']);
        $enrolled->employees()->attach($bob->nik);
        $other->employees()->attach($bob->nik);

        // Index hanya menampilkan pelatihan milik Alice
        $this->actingAs($aliceUser)
            ->get(route('user.trainings.index'))
            ->assertOk()
            ->assertSee('Pelatihan Alice')
            ->assertDontSee('Pelatihan Khusus Bob')
            ->assertDontSee('7.500.000');

        // Detail menampilkan pelatihan Alice tanpa anggaran maupun nama peserta lain (Bob)
        $this->actingAs($aliceUser)
            ->get(route('user.trainings.show', $enrolled))
            ->assertOk()
            ->assertSee('Pelatihan Alice')
            ->assertSee('8 JPL')
            ->assertDontSee('BOB')
            ->assertDontSee('7.500.000')
            ->assertDontSee('1.500.000');

        // Unduh sertifikat milik sendiri berhasil
        $this->actingAs($aliceUser)
            ->get(route('user.trainings.certificate', $enrolled))
            ->assertOk();

        // Akses pelatihan & sertifikat yang bukan miliknya ditolak (403)
        $this->actingAs($aliceUser)
            ->get(route('user.trainings.show', $other))
            ->assertForbidden();

        $this->actingAs($aliceUser)
            ->get(route('user.trainings.certificate', $other))
            ->assertForbidden();
    }

    public function test_unlinked_user_account_sees_notice_and_cannot_open_training_detail(): void
    {
        $unlinked = User::factory()->create(['role' => 'user', 'employee_nik' => null]);
        $training = Training::create([
            'judul' => 'Pelatihan Internal',
            'jenis' => 'Soft Competency',
            'metode' => 'Online',
            'tanggal_mulai' => '2026-04-01',
            'tanggal_akhir' => '2026-04-01',
            'biaya_tiket_peserta' => 0,
            'biaya_pelatihan' => 0,
            'penyelenggara' => 'PTPN IV',
            'bidang_pelatihan' => 'UMU',
            'jam_belajar_per_hari' => 2,
        ]);

        $this->actingAs($unlinked)
            ->get(route('user.trainings.index'))
            ->assertOk()
            ->assertSee('Akun belum tertaut ke NIK karyawan')
            ->assertDontSee('Pelatihan Internal');

        $this->actingAs($unlinked)
            ->get(route('user.trainings.show', $training))
            ->assertForbidden();
    }

    public function test_user_training_index_uses_participant_duration_override_for_jpl(): void
    {
        $employee = Employee::factory()->create(['nik' => '13009901']);
        $user = User::factory()->create(['role' => 'user', 'employee_nik' => $employee->nik]);

        $training = Training::create([
            'judul' => 'Pelatihan Override Durasi Portal',
            'jenis' => 'Hard Competency',
            'metode' => 'Offline',
            'tanggal_mulai' => '2026-05-01',
            'tanggal_akhir' => '2026-05-05',
            'biaya_tiket_peserta' => 0,
            'biaya_pelatihan' => 0,
            'penyelenggara' => 'PTPN IV',
            'bidang_pelatihan' => 'TAN',
            'jam_belajar_per_hari' => 8,
        ]);
        // Override peserta: 2 hari x 5 jam = 10 JPL (bukan 5 hari x 8 jam = 40 JPL)
        $training->employees()->attach($employee->nik, [
            'jumlah_hari' => 2,
            'jam_belajar_per_hari' => 5,
        ]);

        $this->actingAs($user)
            ->get(route('user.trainings.index'))
            ->assertOk()
            ->assertSee('Pelatihan Override Durasi Portal')
            ->assertSee('10 jam')
            ->assertDontSee('40 jam');
    }
}
