<?php

namespace Tests\Feature;

use App\Livewire\Tables\EvaluationTable;
use App\Models\Employee;
use App\Models\Evaluation;
use App\Models\User;
use App\Support\HrisPermission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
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

        $this->actingAs(User::factory()->create(['role' => 'kasubbag_sdm']));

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
                'jabatan' => $y === 2025 ? 'Askep Tanaman' : 'Asisten Afdeling I',
                'unit_kerja' => 'Kebun Parindu',
                'rm_level' => $y === 2025 ? 'RM-2' : 'RM-3',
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
            ->assertSee('85,00')
            ->assertSee('78,00')
            ->assertDontSee('85.00')
            ->assertDontSee('Unfit');

        $this->assertSame(6, $component->instance()->rows->total());
        $this->assertSame(2025, collect($component->instance()->rows->items())->first()->tahun);
    }

    public function test_search_matches_kategori_and_rating(): void
    {
        $component = $this->table()->set('search', 'High Potential');
        $this->assertSame([2025], collect($component->instance()->rows->items())->pluck('tahun')->all());

        $component->set('search', 'Askep Tanaman');
        $this->assertSame([2025], collect($component->instance()->rows->items())->pluck('tahun')->all());
    }

    public function test_row_delete_only_deletes_owned_record_and_writes_audit_log(): void
    {
        $owned = Evaluation::where('employee_nik', $this->employee->nik)->where('tahun', 2025)->firstOrFail();
        $foreign = Evaluation::where('employee_nik', $this->other->nik)->firstOrFail();

        $this->table()
            ->set('deleteReason', 'Data ganda hasil impor evaluasi')
            ->call('deleteRow', $owned->id)
            ->assertDispatched('evaluation-row-deleted');

        $this->assertNull(Evaluation::find($owned->id));
        $this->assertDatabaseHas('master_audit_logs', [
            'action' => 'evaluation.deleted',
            'entity_type' => 'evaluation',
            'entity_id' => $owned->id,
            'reason' => 'Data ganda hasil impor evaluasi',
        ]);

        $this->table()
            ->set('deleteReason', 'Data ganda hasil impor evaluasi')
            ->call('deleteRow', $foreign->id)
            ->assertStatus(404);
        $this->assertNotNull(Evaluation::find($foreign->id));
    }

    public function test_row_delete_requires_valid_reason(): void
    {
        $owned = Evaluation::where('employee_nik', $this->employee->nik)->where('tahun', 2025)->firstOrFail();

        $this->table()
            ->set('deleteReason', 'pendek')
            ->call('deleteRow', $owned->id)
            ->assertHasErrors(['deleteReason'])
            ->assertNotDispatched('evaluation-row-deleted');

        $this->assertNotNull(Evaluation::find($owned->id));
    }

    public function test_non_admin_cannot_mount_or_delete_evaluation_table(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'user']));

        Livewire::test(EvaluationTable::class, ['employeeId' => $this->employee->nik])
            ->assertForbidden();
    }

    public function test_delete_requires_penilaian_manage_permission(): void
    {
        $owned = Evaluation::where('employee_nik', $this->employee->nik)->where('tahun', 2025)->firstOrFail();

        Gate::define(HrisPermission::PENILAIAN_MANAGE, fn () => false);

        $this->table()
            ->set('deleteReason', 'Alasan yang memenuhi batas minimal karakter')
            ->call('deleteRow', $owned->id)
            ->assertForbidden();

        $this->assertNotNull(Evaluation::find($owned->id));
    }

    public function test_employee_id_cannot_be_changed_from_the_client(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);

        $this->table()->set('employeeId', $this->other->nik);
    }

    public function test_sorts_by_kategori_and_shows_reset_filter_on_empty_search(): void
    {
        $component = $this->table();
        $component->call('sortBy', 'kategori_9box')
            ->assertSet('sortField', 'kategori_9box')
            ->assertSet('sortDirection', 'asc');
        $this->assertSame('High Potential', collect($component->instance()->rows->items())->first()->kategori_9box);

        $component->set('search', 'kata-kunci-tidak-ditemukan')
            ->assertSee('Tidak ada evaluasi tahunan yang sesuai dengan pencarian.')
            ->assertSee('Reset Filter')
            ->assertDontSee('Belum ada riwayat evaluasi tahunan.');

        $component->call('resetFilters')->assertSet('search', '');
        $this->assertSame(6, $component->instance()->rows->total());
    }

    public function test_resolves_carry_forward_cli_and_computed_nine_box_on_profile_table_and_kpi_card(): void
    {
        // Kosongkan CLI tahun 2024–2025 pada populasi uji agar tahun 2025 mewarisi CLI referensi 2023 (sesuai siklus 3 tahun).
        Evaluation::whereIn('tahun', [2024, 2025])->update(['skor_cli_9box' => null]);

        $karpim = Employee::factory()->create([
            'level' => Employee::LEVEL_KARPIM,
            'rm_level' => 'RM-1',
        ]);

        Evaluation::create([
            'employee_nik' => $karpim->nik,
            'tahun' => 2023,
            'sistem_kinerja' => 'SMKBK',
            'skor_smkbk_9box' => 92.21,
            'performance_rating' => 'On Target',
            'skor_cli_9box' => 89.29,
            'kategori_9box' => 'High Potential',
        ]);

        Evaluation::create([
            'employee_nik' => $karpim->nik,
            'tahun' => 2025,
            'sistem_kinerja' => 'APMS',
            'skor_smkbk_9box' => 103.75,
            'performance_rating' => 'Outstanding',
            'skor_cli_9box' => null,
            'kategori_9box' => null,
            'rm_level' => 'RM-1',
        ]);

        Livewire::test(EvaluationTable::class, ['employeeId' => $karpim->nik])
            ->assertSee('89,29')
            ->assertSee('Ref. CLI 2023')
            ->assertSee('High Potential')
            ->assertSee('Kotak I');

        $response = $this->get(route('admin.employees.show', $karpim->nik));
        $response->assertOk();
        $response->assertSee('Skor CLI &amp; 9-Box (2025)', false);
        $response->assertSee('89,29');
        $response->assertSee('High Potential');
        $response->assertSee('Kotak I · Potensi Tinggi, Kinerja Tinggi · Ref. CLI 2023');
        $response->assertDontSee('Periode 2025 belum dikategorikan');
    }
}
