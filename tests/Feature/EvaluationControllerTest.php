<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\EmployeeAssessment;
use App\Models\Evaluation;
use App\Models\JobHistory;
use App\Models\MasterAuditLog;
use App\Models\User;
use App\Services\Mutasi\MutasiPolicy;
use App\Support\HrisPermission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * SUT: App\Http\Controllers\Admin\EvaluationController (simpan, ubah, hapus Evaluasi Tahunan),
 * termasuk EvaluationRequest dan EvaluationService yang dipanggilnya.
 */
class EvaluationControllerTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->employee = Employee::factory()->create([
            'nama' => "Siti O'Brien & Putra",
            'jabatan' => 'Asisten Afdeling I',
            'unit_kerja' => 'Kebun Parindu',
            'tanggal_dalam_jabatan' => '2024-01-01',
        ]);
    }

    /** @param array<string, mixed> $overrides */
    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'employee_nik' => $this->employee->nik,
            'tahun' => 2025,
            'sistem_kinerja' => 'APMS',
            'skor_smkbk_9box' => 104.50,
            'performance_rating' => 'Outstanding',
            'skor_cli_9box' => 88.00,
            'kategori_9box' => 'High Potential',
        ];
    }

    private function makeEvaluation(array $overrides = []): Evaluation
    {
        return Evaluation::create($this->payload($overrides) + [
            'jabatan' => 'Asisten Afdeling I',
            'unit_kerja' => 'Kebun Parindu',
            'rm_level' => 'RM-3',
            'bidang_tugas' => 'TAN',
        ]);
    }

    public function test_non_admin_and_guest_cannot_reach_evaluation_routes(): void
    {
        $this->post(route('admin.evaluations.store'), $this->payload())->assertRedirect();
        $this->actingAs(User::factory()->create(['role' => 'user']))
            ->post(route('admin.evaluations.store'), $this->payload())
            ->assertForbidden();

        $this->assertDatabaseCount('evaluations', 0);
    }

    public function test_store_saves_the_evaluation_above_100_and_records_audit_entry(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.evaluations.store'), $this->payload())
            ->assertRedirect(route('admin.evaluations.index'));

        $evaluation = Evaluation::firstOrFail();
        $this->assertEquals(104.50, (float) $evaluation->skor_smkbk_9box);
        $this->assertSame('APMS', $evaluation->sistem_kinerja);
        $this->assertSame('TAN', $evaluation->bidang_tugas);
        $this->assertSame('Asisten Afdeling I', $evaluation->jabatan);
        $this->assertSame('Kebun Parindu', $evaluation->unit_kerja);
        $this->assertSame('RM-3', $evaluation->rm_level);

        $log = MasterAuditLog::where('action', 'evaluation.created')->firstOrFail();
        $this->assertSame($this->admin->id, $log->user_id);
        $this->assertSame('evaluation', $log->entity_type);
        $this->assertSame($evaluation->id, $log->entity_id);
    }

    public function test_audit_entry_never_contains_the_confidential_scores(): void
    {
        $this->actingAs($this->admin)->post(route('admin.evaluations.store'), $this->payload());

        $stored = json_encode(MasterAuditLog::all()->toArray(), JSON_UNESCAPED_SLASHES);

        $this->assertStringNotContainsString('High Potential', $stored);
        $this->assertStringNotContainsString('104.5', $stored);
        $this->assertStringContainsString('Skor Kinerja (SMK-BK / APMS)', $stored);
    }

    /**
     * @param  array<string, mixed>  $override
     */
    #[DataProvider('invalidInputs')]
    public function test_store_rejects_invalid_input(array $override, string $field): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.evaluations.store'), $this->payload($override))
            ->assertSessionHasErrors($field);

        $this->assertDatabaseCount('evaluations', 0);
    }

    /** @return array<string, array{0: array<string, mixed>, 1: string}> */
    public static function invalidInputs(): array
    {
        return [
            'skor kinerja above 150' => [['skor_smkbk_9box' => 151], 'skor_smkbk_9box'],
            'skor cli above 100' => [['skor_cli_9box' => 101], 'skor_cli_9box'],
            'skor not numeric' => [['skor_cli_9box' => 'tinggi'], 'skor_cli_9box'],
            'nik not 8 digits' => [['employee_nik' => '123'], 'employee_nik'],
            'nik unknown' => [['employee_nik' => '99999999'], 'employee_nik'],
            'tahun out of range' => [['tahun' => 2000], 'tahun'],
            'sistem unknown' => [['sistem_kinerja' => 'OTHER'], 'sistem_kinerja'],
            'kategori free text' => [['kategori_9box' => 'Solid Performer'], 'kategori_9box'],
        ];
    }

    public function test_manual_bidang_tugas_input_is_ignored_and_derived_from_formasi(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.evaluations.store'), $this->payload(['bidang_tugas' => 'KEU']))
            ->assertRedirect(route('admin.evaluations.index'));

        $this->assertSame('TAN', Evaluation::firstOrFail()->bidang_tugas);
    }

    public function test_duplicate_year_for_same_employee_is_rejected(): void
    {
        $this->makeEvaluation(['tahun' => 2025]);

        $this->actingAs($this->admin)
            ->post(route('admin.evaluations.store'), $this->payload(['tahun' => 2025]))
            ->assertSessionHasErrors('tahun');
    }

    public function test_update_records_only_the_changed_column_names(): void
    {
        $evaluation = $this->makeEvaluation();

        $this->actingAs($this->admin)
            ->put(route('admin.evaluations.update', $evaluation), $this->payload(['skor_cli_9box' => 90]))
            ->assertRedirect(route('admin.evaluations.index'));

        $this->assertEquals(90, (float) $evaluation->fresh()->skor_cli_9box);

        $log = MasterAuditLog::where('action', 'evaluation.updated')->firstOrFail();
        $this->assertSame(['Skor CLI'], $log->new_values['kolom_diubah']);
    }

    public function test_update_without_changes_writes_no_audit_entry(): void
    {
        $evaluation = $this->makeEvaluation();

        $this->actingAs($this->admin)->put(route('admin.evaluations.update', $evaluation), $this->payload());

        $this->assertDatabaseMissing('master_audit_logs', ['action' => 'evaluation.updated']);
    }

    public function test_update_cannot_reassign_the_evaluation_to_another_employee(): void
    {
        $evaluation = $this->makeEvaluation();
        $other = Employee::factory()->create();

        $this->actingAs($this->admin)
            ->put(route('admin.evaluations.update', $evaluation), $this->payload(['employee_nik' => $other->nik]));

        $this->assertSame($this->employee->nik, $evaluation->fresh()->employee_nik);
    }

    public function test_destroy_deletes_the_evaluation_and_logs_it(): void
    {
        $evaluation = $this->makeEvaluation();

        $this->actingAs($this->admin)
            ->delete(route('admin.evaluations.destroy', $evaluation), ['alasan' => 'Data ganda hasil impor'])
            ->assertRedirect(route('admin.evaluations.index'));

        $this->assertModelMissing($evaluation);
        $this->assertDatabaseHas('master_audit_logs', [
            'action' => 'evaluation.deleted',
            'entity_type' => 'evaluation',
            'entity_id' => $evaluation->id,
            'reason' => 'Data ganda hasil impor',
        ]);
    }

    public function test_store_accepts_each_holding_9box_category(): void
    {
        $this->actingAs($this->admin);
        $year = 2018;

        foreach (array_keys(Evaluation::BOX_CATEGORIES) as $category) {
            $this->post(route('admin.evaluations.store'), $this->payload([
                'tahun' => $year++,
                'kategori_9box' => $category,
            ]))->assertSessionHasNoErrors();
        }

        $this->assertDatabaseCount('evaluations', count(Evaluation::BOX_CATEGORIES));
    }

    public function test_stored_box_values_satisfy_the_mutation_rule_for_good_evaluations(): void
    {
        $good = collect(array_keys(Evaluation::BOX_CATEGORIES))
            ->filter(fn (string $name) => Str::contains($name, MutasiPolicy::GOOD_EVALUATION_BOXES))
            ->values()->all();

        $this->assertSame([
            'High Potential',
            'Promotable 1',
            'Promotable 2',
            'Promotable 3',
            'Promotable 4',
            'Solid Contributor',
        ], $good);
    }

    public function test_failed_audit_write_rolls_back_the_evaluation(): void
    {
        MasterAuditLog::creating(fn () => throw new \RuntimeException('audit down'));

        try {
            $this->actingAs($this->admin)->withoutExceptionHandling()
                ->post(route('admin.evaluations.store'), $this->payload());
            $this->fail('Expected the audit failure to surface.');
        } catch (\RuntimeException) {
            $this->assertDatabaseCount('evaluations', 0);
        }
    }

    public function test_pages_render_without_error(): void
    {
        $evaluation = $this->makeEvaluation();
        $this->actingAs($this->admin);

        $this->get(route('admin.evaluations.create'))->assertOk()->assertSee('Tambah Penilaian Karyawan');
        $this->get(route('admin.evaluations.edit', $evaluation))->assertOk()->assertSee('Ubah Evaluasi Karyawan');
        $this->get(route('admin.evaluations.show', $evaluation))->assertOk()->assertSee('Detail Evaluasi Tahunan');
    }

    public function test_create_form_renders_readonly_autofill_bidang_code_map_without_manual_input(): void
    {
        $financeEmployee = Employee::factory()->create([
            'nik' => '13009977',
            'nama' => 'Budi Keuangan',
            'jabatan' => 'Kepala Sub Bagian Keuangan',
            'unit_kerja' => 'Bagian Keuangan & Akuntansi',
        ]);

        $response = $this->actingAs($this->admin)->get(route('admin.evaluations.create'));
        $html = $response->assertOk()->getContent();

        $this->assertStringContainsString('id="bidang_display"', $html);
        $this->assertMatchesRegularExpression('/<input[^>]*id="bidang_display"[^>]*readonly/s', $html);
        $this->assertStringContainsString('placeholder="Terisi otomatis..."', $html);
        $this->assertStringNotContainsString('name="bidang_tugas"', $html);

        $response->assertViewHas('bidangByNik', function (array $map) use ($financeEmployee): bool {
            return ($map[$this->employee->nik] ?? null) === 'TAN'
                && ($map[$financeEmployee->nik] ?? null) === 'KEU';
        });
    }

    public function test_show_page_renders_clean_detail_layout_employee_link_and_semantic_9box_badge(): void
    {
        $unfitEval = $this->makeEvaluation([
            'tahun' => 2024,
            'kategori_9box' => 'Unfit',
            'bidang_tugas' => 'TAN',
            'jabatan' => 'Asisten Tanaman Lama',
            'unit_kerja' => 'Kebun Lama',
            'rm_level' => 'RM-3',
        ]);

        $unfitHtml = $this->actingAs($this->admin)
            ->get(route('admin.evaluations.show', $unfitEval))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('bg-danger-100', $unfitHtml);
        $this->assertStringContainsString(route('admin.employees.show', $this->employee->nik), $unfitHtml);
        $this->assertStringContainsString('<dl', $unfitHtml);
        $this->assertStringContainsString('Perlu pembinaan / pertimbangan', $unfitHtml);
        $this->assertStringContainsString('aria-current="page"', $unfitHtml);
        $this->assertStringContainsString('Jabatan saat ini:', $unfitHtml);
        $this->assertStringContainsString('Jabatan (Periode 2024)', $unfitHtml);
        $this->assertStringContainsString('Asisten Tanaman Lama', $unfitHtml);
        $this->assertStringContainsString('Kebun Lama', $unfitHtml);

        $uncategorizedEval = $this->makeEvaluation([
            'tahun' => 2025,
            'kategori_9box' => null,
            'bidang_tugas' => 'TAN',
        ]);

        $uncategorizedHtml = $this->actingAs($this->admin)
            ->get(route('admin.evaluations.show', $uncategorizedEval))
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('bg-primary-50 p-4 rounded-xl border border-primary-200', $uncategorizedHtml);
        $this->assertStringContainsString('Belum dikategorikan', $uncategorizedHtml);
    }

    public function test_edit_page_does_not_leak_current_employee_bidang_when_period_snapshot_is_missing(): void
    {
        $missingEval = $this->makeEvaluation([
            'tahun' => 2022,
            'jabatan' => null,
            'unit_kerja' => null,
            'rm_level' => null,
            'bidang_tugas' => null,
        ]);

        $html = $this->actingAs($this->admin)
            ->get(route('admin.evaluations.edit', $missingEval))
            ->assertOk()
            ->getContent();

        $this->assertMatchesRegularExpression('/<input[^>]*id="bidang_display"[^>]*value="-"/s', $html);
        $this->assertStringContainsString('Belum tercatat di Riwayat Karir', $html);
    }

    public function test_sync_snapshots_endpoint_supports_only_missing_and_full_modes_with_permission_and_audit(): void
    {
        JobHistory::where('employee_nik', $this->employee->nik)->forceDelete();
        JobHistory::create([
            'employee_nik' => $this->employee->nik,
            'jabatan' => 'Asisten Afdeling I',
            'unit_kerja' => 'Kebun Parindu',
            'status_penugasan' => Employee::STATUS_DEFINITIF,
            'level' => 'Karpim',
            'golongan' => 'IIIB/01',
            'tmt_awal' => '2023-01-01',
            'tmt_akhir' => null,
            'sumber' => JobHistory::SUMBER_BEZETTING,
            'is_applied' => true,
        ]);

        $missingEval = $this->makeEvaluation([
            'tahun' => 2024,
            'jabatan' => null,
            'unit_kerja' => null,
            'rm_level' => null,
            'bidang_tugas' => null,
        ]);
        $staleEval = $this->makeEvaluation([
            'tahun' => 2025,
            'jabatan' => 'Jabatan Lama Keliru',
            'unit_kerja' => 'Unit Keliru',
            'rm_level' => 'RM-1',
            'bidang_tugas' => 'KEU',
        ]);
        $missingAssess = EmployeeAssessment::create([
            'employee_nik' => $this->employee->nik,
            'tanggal_pelaksanaan' => '2024-06-18',
            'expired_at' => '2027-06-18',
            'skor' => 4.2,
            'kategori_hasil' => 'Disarankan',
        ]);

        // Non-admin and missing permission are refused
        $this->actingAs(User::factory()->create(['role' => 'user']))
            ->post(route('admin.evaluations.syncSnapshots'))
            ->assertForbidden();

        Gate::define(HrisPermission::PENILAIAN_MANAGE, fn () => false);
        $this->actingAs($this->admin)
            ->post(route('admin.evaluations.syncSnapshots'))
            ->assertForbidden();

        // Restore permission and run default only_missing mode from asesmen tab
        Gate::define(HrisPermission::PENILAIAN_MANAGE, fn () => true);
        $this->actingAs($this->admin)
            ->post(route('admin.evaluations.syncSnapshots'), [
                'mode' => 'only_missing',
                'tab' => 'asesmen',
            ])
            ->assertRedirect(route('admin.evaluations.index', ['tab' => 'asesmen']))
            ->assertSessionHas('success');

        $this->assertSame('Asisten Afdeling I', $missingEval->fresh()->jabatan);
        $this->assertSame('TAN', $missingEval->fresh()->bidang_tugas);
        $this->assertSame('Jabatan Lama Keliru', $staleEval->fresh()->jabatan);
        $this->assertSame('Asisten Afdeling I', $missingAssess->fresh()->jabatan);

        $audit = MasterAuditLog::where('action', 'evaluation.snapshots_synced')->latest('id')->firstOrFail();
        $this->assertSame($this->admin->id, $audit->user_id);
        $this->assertSame(1, $audit->new_values['evaluasi_diperbarui'] ?? null);
        $this->assertSame(1, $audit->new_values['asesmen_diperbarui'] ?? null);
        $this->assertSame('hanya_kosong', $audit->new_values['mode'] ?? null);
        $this->assertStringNotContainsString($this->employee->nik, json_encode($audit->toArray()) ?: '');

        // Full mode updates remaining stale snapshot
        $this->actingAs($this->admin)
            ->post(route('admin.evaluations.syncSnapshots'), ['mode' => 'full'])
            ->assertRedirect(route('admin.evaluations.index'));

        $this->assertSame('Asisten Afdeling I', $staleEval->fresh()->jabatan);
        $this->assertSame('TAN', $staleEval->fresh()->bidang_tugas);
    }
}
