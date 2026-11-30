<?php

namespace Tests\Feature;

use App\Livewire\Tables\AssessmentTable;
use App\Models\Employee;
use App\Models\EmployeeAssessment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $this->employee = Employee::factory()->create();
        $this->other = Employee::factory()->create();

        EmployeeAssessment::create([
            'employee_nik' => $this->employee->nik,
            'tanggal_pelaksanaan' => '2025-06-18',
            'expired_at' => '2028-06-18',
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
            ->assertSee('Disarankan')
            ->assertSee('14 Kompetensi')
            ->assertDontSee('Tidak Disarankan');

        $this->assertSame(1, $component->instance()->rows->total());
    }

    public function test_row_delete_only_deletes_owned_record_and_writes_audit_log(): void
    {
        $owned = EmployeeAssessment::where('employee_nik', $this->employee->nik)->firstOrFail();
        $foreign = EmployeeAssessment::where('employee_nik', $this->other->nik)->firstOrFail();

        $this->table()->call('deleteRow', $owned->id);
        $this->assertNull(EmployeeAssessment::find($owned->id));
        $this->assertDatabaseHas('master_audit_logs', [
            'action' => 'assessment.deleted',
            'entity_type' => 'assessment',
            'entity_id' => $owned->id,
        ]);

        $this->table()->call('deleteRow', $foreign->id)->assertStatus(404);
        $this->assertNotNull(EmployeeAssessment::find($foreign->id));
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
}
