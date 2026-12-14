<?php

namespace Tests\Feature;

use App\Livewire\Tables\AssessmentTable;
use App\Models\Employee;
use App\Models\EmployeeAssessment;
use App\Models\User;
use App\Support\HrisPermission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * SUT: App\Livewire\Tables\AssessmentTable (employee profile, competency assessment history).
 */
class AssessmentTableTest extends TestCase
{
    use RefreshDatabase;

    private Employee $employee;

    private Employee $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create(['role' => 'kasubbag_sdm']));

        $this->employee = Employee::factory()->create();
        $this->other = Employee::factory()->create();

        EmployeeAssessment::create([
            'employee_nik' => $this->employee->nik,
            'tanggal_pelaksanaan' => '2025-06-18',
            'expired_at' => '2028-06-18',
            'jabatan' => 'Asisten Afdeling I',
            'unit_kerja' => 'Kebun Parindu',
            'rm_level' => 'RM-3',
            'skor' => 4.25,
            'kategori_hasil' => 'Disarankan',
            'keterangan_kompetensi' => '14 Kompetensi',
            'lembaga_asesmen' => 'Holding Assessment Center',
        ]);

        EmployeeAssessment::create([
            'employee_nik' => $this->other->nik,
            'tanggal_pelaksanaan' => '2024-01-10',
            'expired_at' => '2027-01-10',
            'skor' => 2.50,
            'kategori_hasil' => 'Tidak Disarankan',
            'keterangan_kompetensi' => 'Psikotes',
        ]);
    }

    private function table()
    {
        return Livewire::test(AssessmentTable::class, ['employeeId' => $this->employee->nik]);
    }

    public function test_lists_only_this_employees_assessments_and_masks_other_employees(): void
    {
        $component = $this->table()
            ->assertSeeHtml("sortBy('expired_at')")
            ->assertSee('Asisten Afdeling I')
            ->assertSee('Kebun Parindu')
            ->assertSee('Masih Berlaku')
            ->assertSee('bg-primary-600', false)
            ->assertSee('Disarankan')
            ->assertSee('bg-primary-100 text-primary-800 border-primary-200', false)
            ->assertSee('4,25')
            ->assertSee('18 Jun 2025')
            ->assertSee('Berlaku s.d. 18 Jun 2028')
            ->assertDontSee('4.25')
            ->assertSee('14 Kompetensi')
            ->assertDontSee('Tidak Disarankan');

        $this->assertSame(1, $component->instance()->rows->total());
    }

    public function test_row_delete_only_deletes_owned_record_and_writes_audit_log(): void
    {
        $owned = EmployeeAssessment::where('employee_nik', $this->employee->nik)->firstOrFail();
        $foreign = EmployeeAssessment::where('employee_nik', $this->other->nik)->firstOrFail();

        $this->table()
            ->set('deleteReason', 'Data asesmen ganda perlu dihapus')
            ->call('deleteRow', $owned->id)
            ->assertDispatched('assessment-row-deleted');

        $this->assertNull(EmployeeAssessment::find($owned->id));
        $this->assertDatabaseHas('master_audit_logs', [
            'action' => 'assessment.deleted',
            'entity_type' => 'assessment',
            'entity_id' => $owned->id,
            'reason' => 'Data asesmen ganda perlu dihapus',
        ]);

        $this->table()
            ->set('deleteReason', 'Data asesmen ganda perlu dihapus')
            ->call('deleteRow', $foreign->id)
            ->assertStatus(404);
        $this->assertNotNull(EmployeeAssessment::find($foreign->id));
    }

    public function test_row_delete_requires_valid_reason(): void
    {
        $owned = EmployeeAssessment::where('employee_nik', $this->employee->nik)->firstOrFail();

        $this->table()
            ->set('deleteReason', 'singkat')
            ->call('deleteRow', $owned->id)
            ->assertHasErrors(['deleteReason'])
            ->assertNotDispatched('assessment-row-deleted');

        $this->assertNotNull(EmployeeAssessment::find($owned->id));
    }

    public function test_employee_id_is_locked_and_non_admin_is_refused(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);
        $this->table()->set('employeeId', $this->other->nik);
    }

    public function test_non_admin_cannot_mount_assessment_table(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'user']));

        Livewire::test(AssessmentTable::class, ['employeeId' => $this->employee->nik])
            ->assertForbidden();
    }

    public function test_delete_requires_penilaian_manage_permission(): void
    {
        $owned = EmployeeAssessment::where('employee_nik', $this->employee->nik)->firstOrFail();

        Gate::define(HrisPermission::PENILAIAN_MANAGE, fn () => false);

        $this->table()
            ->set('deleteReason', 'Alasan yang memenuhi batas minimal karakter')
            ->call('deleteRow', $owned->id)
            ->assertForbidden();

        $this->assertNotNull(EmployeeAssessment::find($owned->id));
    }

    public function test_shows_reset_filter_on_empty_search(): void
    {
        $component = $this->table()
            ->set('search', 'kata-kunci-tidak-ditemukan')
            ->assertSee('Tidak ada asesmen kompetensi yang sesuai dengan pencarian.')
            ->assertSee('Reset Filter')
            ->assertDontSee('Belum ada riwayat asesmen kompetensi.');

        $component->call('resetFilters')->assertSet('search', '');
        $this->assertSame(1, $component->instance()->rows->total());
    }
}
