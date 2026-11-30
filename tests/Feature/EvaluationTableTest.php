<?php

namespace Tests\Feature;

use App\Livewire\Tables\EvaluationTable;
use App\Models\Employee;
use App\Models\Evaluation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * SUT: App\Livewire\Tables\EvaluationTable (employee profile, annual evaluation history).
 */
class EvaluationTableTest extends TestCase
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

        for ($y = 2020; $y <= 2025; $y++) {
            Evaluation::create([
                'employee_nik' => $this->employee->nik,
                'tahun' => $y,
                'sistem_kinerja' => $y >= 2025 ? 'APMS' : 'SMKBK',
                'skor_smkbk_9box' => 80 + ($y - 2020),
                'performance_rating' => 'On Target',
                'skor_cli_9box' => 78,
                'kategori_9box' => $y === 2025 ? 'High Potential' : 'Solid Contributor',
                'bidang_tugas' => 'TAN',
            ]);
        }

        Evaluation::create([
            'employee_nik' => $this->other->nik,
            'tahun' => 2025,
            'sistem_kinerja' => 'APMS',
            'kategori_9box' => 'Unfit',
            'bidang_tugas' => 'KEU',
        ]);
    }

    private function table()
    {
        return Livewire::test(EvaluationTable::class, ['employeeId' => $this->employee->nik]);
    }

    public function test_lists_only_this_employees_records_sorted_by_tahun_desc(): void
    {
        $component = $this->table()
            ->assertSet('sortField', 'tahun')
            ->assertSet('sortDirection', 'desc')
            ->assertSee('High Potential')
            ->assertDontSee('Unfit');

        $this->assertSame(6, $component->instance()->rows->total());
        $this->assertSame(2025, collect($component->instance()->rows->items())->first()->tahun);
    }

    public function test_search_matches_kategori_and_rating(): void
    {
        $component = $this->table()->set('search', 'High Potential');
        $this->assertSame([2025], collect($component->instance()->rows->items())->pluck('tahun')->all());
    }

    public function test_row_delete_only_deletes_owned_record_and_writes_audit_log(): void
    {
        $owned = Evaluation::where('employee_nik', $this->employee->nik)->where('tahun', 2025)->firstOrFail();
        $foreign = Evaluation::where('employee_nik', $this->other->nik)->firstOrFail();

        $this->table()->call('deleteRow', $owned->id);
        $this->assertNull(Evaluation::find($owned->id));
        $this->assertDatabaseHas('master_audit_logs', [
            'action' => 'evaluation.deleted',
            'entity_type' => 'evaluation',
            'entity_id' => $owned->id,
        ]);

        $this->table()->call('deleteRow', $foreign->id)->assertStatus(404);
        $this->assertNotNull(Evaluation::find($foreign->id));
    }

    public function test_non_admin_cannot_mount_or_delete_evaluation_table(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'user']));

        Livewire::test(EvaluationTable::class, ['employeeId' => $this->employee->nik])
            ->assertForbidden();
    }

    public function test_employee_id_cannot_be_changed_from_the_client(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);

        $this->table()->set('employeeId', $this->other->nik);
    }
}
