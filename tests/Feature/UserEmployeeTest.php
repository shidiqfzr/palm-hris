<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Halaman karyawan untuk peran user: avatar foto asli atau inisial (tanpa gambar bawaan).
 */
class UserEmployeeTest extends TestCase
{
    use RefreshDatabase;

    private function staff(): User
    {
        return User::factory()->create(['role' => 'user']);
    }

    public function test_guest_is_redirected_to_login_from_the_staff_pages(): void
    {
        $employee = Employee::factory()->create();

        $this->get(route('user.employees.index'))->assertRedirect(route('login'));
        $this->get(route('user.employees.show', $employee->nik))->assertRedirect(route('login'));
        $this->get(route('user.trainings.index'))->assertRedirect(route('login'));
    }

    public function test_hr_portal_roles_cannot_open_the_staff_pages(): void
    {
        $kabag = User::factory()->create(['role' => 'kabag_sdm']);
        $kasubbag = User::factory()->create(['role' => 'kasubbag_sdm']);

        $this->actingAs($kabag)->get(route('user.employees.index'))->assertForbidden();
        $this->actingAs($kasubbag)->get(route('user.employees.index'))->assertForbidden();
    }

    public function test_profile_of_a_separated_employee_is_not_found(): void
    {
        $employee = Employee::factory()->create(['tanggal_berhenti' => '2026-01-01']);

        $this->actingAs($this->staff())
            ->get(route('user.employees.show', $employee->nik))
            ->assertNotFound();
    }

    public function test_employee_without_photo_shows_initials_instead_of_a_default_image(): void
    {
        $employee = Employee::factory()->create(['nama' => 'Budi Santoso', 'foto' => null]);

        $this->actingAs($this->staff())->get(route('user.employees.index'))
            ->assertOk()
            ->assertSee('BS')
            ->assertDontSee('images/default.png');

        $this->actingAs($this->staff())->get(route('user.employees.show', $employee->nik))
            ->assertOk()
            ->assertSee('BS')
            ->assertDontSee('images/default.png');
    }

    public function test_employee_with_existing_photo_file_shows_the_photo(): void
    {
        Storage::fake('public');
        $path = UploadedFile::fake()->image('foto.jpg')->store('foto', 'public');
        $employee = Employee::factory()->create(['nama' => 'Siti Aminah', 'foto' => $path]);

        $this->actingAs($this->staff())->get(route('user.employees.show', $employee->nik))
            ->assertOk()
            ->assertSee(Storage::disk('public')->url($path), false);
    }

    public function test_stale_photo_path_falls_back_to_initials(): void
    {
        Storage::fake('public');
        $employee = Employee::factory()->create(['nama' => 'Siti Aminah', 'foto' => 'foto/hilang.jpg']);

        $this->actingAs($this->staff())->get(route('user.employees.show', $employee->nik))
            ->assertOk()
            ->assertDontSee('foto/hilang.jpg')
            ->assertSee('SA');
    }

    public function test_confidential_personal_fields_are_hidden_from_other_employees(): void
    {
        $viewer = User::factory()->create(['role' => 'user', 'employee_nik' => '11110001']);
        $target = Employee::factory()->create([
            'nik' => '11110002',
            'tempat_lahir' => 'Pontianak Rahasia',
            'tanggal_lahir' => '1988-05-14',
            'susunan_keluarga' => 'K/2',
        ]);

        // Viewing someone else's profile hides Confidential personal info (UU PDP)
        $this->actingAs($viewer)->get(route('user.employees.show', $target->nik))
            ->assertOk()
            ->assertDontSee('Informasi Pribadi')
            ->assertDontSee('Pontianak Rahasia')
            ->assertDontSee('1988-05-14')
            ->assertDontSee('K/2')
            ->assertSee('Informasi Pekerjaan')
            ->assertSee('Job Grade')
            ->assertDontSee('Job Grader');

        // Viewing own profile allows seeing own personal info
        $self = Employee::factory()->create([
            'nik' => '11110001',
            'tempat_lahir' => 'Sintang Sendiri',
            'tanggal_lahir' => '1990-01-20',
            'susunan_keluarga' => 'K/1',
        ]);

        $this->actingAs($viewer)->get(route('user.employees.show', $self->nik))
            ->assertOk()
            ->assertSee('Informasi Pribadi')
            ->assertSee('Sintang Sendiri')
            ->assertSee('1990-01-20')
            ->assertSee('K/1');
    }
}
