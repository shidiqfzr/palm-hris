<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\EmployeeEducation;
use App\Models\User;
use App\Services\EmployeeEducationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * SUT: Admin EmployeeEducationController & integrasi profil karyawan Admin/User (RBAC, CRUD, validasi, tampilan S2+S1).
 */
class EmployeeEducationControllerTest extends TestCase
{
    use RefreshDatabase;

    private User $hrOperator;

    private User $regularUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->hrOperator = User::factory()->create(['role' => 'kasubbag_sdm']);
        $this->regularUser = User::factory()->create(['role' => 'user']);
    }

    public function test_hr_manager_can_add_update_and_delete_education_history_and_profile_shows_all_degrees(): void
    {
        $employee = Employee::factory()->create([
            'pendidikan_terakhir' => 'S2',
            'sekolah' => 'Institut Teknologi Pembangunan Surabaya',
            'jurusan' => 'Magister Kenotariatan',
        ]);

        // Add S1 behind existing S2
        $this->actingAs($this->hrOperator)
            ->post(route('admin.employees.educations.store', $employee), [
                'jenjang' => 'D4 / S1',
                'institusi' => 'Universitas Airlangga',
                'jurusan' => 'Ilmu Hukum',
                'tahun_lulus' => 2002,
                'gelar' => 'S.H.',
                'nomor_ijazah' => 'IJZ-S1-2002',
            ])
            ->assertRedirect(route('admin.employees.show', $employee))
            ->assertSessionHasNoErrors();

        $s1 = EmployeeEducation::where('employee_nik', $employee->nik)
            ->where('jenjang', 'D4 / S1')
            ->firstOrFail();

        // Both S2 (highest) and S1 (tracked history) must appear on Admin profile
        $this->actingAs($this->hrOperator)
            ->get(route('admin.employees.show', $employee))
            ->assertOk()
            ->assertSee('Pendidikan Formal')
            ->assertSee('Institut Teknologi Pembangunan Surabaya')
            ->assertSee('Magister Kenotariatan')
            ->assertSee('Universitas Airlangga')
            ->assertSee('Ilmu Hukum')
            ->assertSee('Pendidikan Terakhir')
            ->assertSee('openEduEdit('.$s1->id.')', false)
            ->assertSee('openEduDelete('.$s1->id.')', false)
            ->assertDontSee('@json(', false);

        // Highest projection remains S2
        $this->assertSame('S2', $employee->fresh()->pendidikan_terakhir);

        // Update S1
        $this->actingAs($this->hrOperator)
            ->put(route('admin.employees.educations.update', [$employee, $s1]), [
                'jenjang' => 'D4 / S1',
                'institusi' => 'Universitas Brawijaya',
                'jurusan' => 'Ilmu Hukum Bisnis',
                'tahun_lulus' => 2003,
                'gelar' => 'S.H.',
            ])
            ->assertRedirect(route('admin.employees.show', $employee))
            ->assertSessionHasNoErrors();

        $this->assertSame('Universitas Brawijaya', $s1->fresh()->institusi);

        // User self-service profile shows read-only education history
        $this->actingAs($this->regularUser)
            ->get(route('user.employees.show', $employee))
            ->assertOk()
            ->assertSee('Pendidikan Formal')
            ->assertSee('Institut Teknologi Pembangunan Surabaya')
            ->assertSee('Universitas Brawijaya');

        // Delete S1
        $this->actingAs($this->hrOperator)
            ->delete(route('admin.employees.educations.destroy', [$employee, $s1]))
            ->assertRedirect(route('admin.employees.show', $employee));

        $this->assertDatabaseMissing('employee_educations', ['id' => $s1->id]);
        $this->assertSame('S2', $employee->fresh()->pendidikan_terakhir);
    }

    public function test_regular_user_is_forbidden_from_mutating_education_history(): void
    {
        $employee = Employee::factory()->create([
            'pendidikan_terakhir' => 'D4 / S1',
            'sekolah' => 'Universitas Gadjah Mada',
        ]);

        $this->actingAs($this->regularUser)
            ->post(route('admin.employees.educations.store', $employee), [
                'jenjang' => 'S2',
                'institusi' => 'Universitas Indonesia',
            ])
            ->assertForbidden();
    }

    public function test_validates_jenjang_and_graduation_year_and_blocks_cross_employee_access(): void
    {
        $employeeA = Employee::factory()->create([
            'pendidikan_terakhir' => 'D4 / S1',
            'sekolah' => 'Universitas A',
        ]);
        $employeeB = Employee::factory()->create([
            'pendidikan_terakhir' => 'S2',
            'sekolah' => 'Universitas B',
        ]);

        $educationB = app(EmployeeEducationService::class)->highestForEmployee($employeeB);
        $this->assertNotNull($educationB);

        // Cross-employee update/delete must return 404
        $this->actingAs($this->hrOperator)
            ->put(route('admin.employees.educations.update', [$employeeA, $educationB]), [
                'jenjang' => 'S2',
                'institusi' => 'Tampered',
            ])
            ->assertNotFound();

        $this->actingAs($this->hrOperator)
            ->delete(route('admin.employees.educations.destroy', [$employeeA, $educationB]))
            ->assertNotFound();

        // Invalid jenjang & tahun_lulus rejected
        $this->actingAs($this->hrOperator)
            ->post(route('admin.employees.educations.store', $employeeA), [
                'jenjang' => 'PhD Invalid',
                'institusi' => '',
                'tahun_lulus' => 1800,
            ])
            ->assertSessionHasErrors(['jenjang', 'institusi', 'tahun_lulus']);
    }
}
