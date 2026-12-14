<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Evaluation;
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

        $this->admin = User::factory()->create(['role' => 'kasubbag_sdm']);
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

        $sampleScoresByCategory = [
            'High Potential' => ['skor_smkbk_9box' => 92.0, 'skor_cli_9box' => 90.0],
            'Promotable' => ['skor_smkbk_9box' => 78.0, 'skor_cli_9box' => 88.0],
            'Solid Contributor' => ['skor_smkbk_9box' => 90.0, 'skor_cli_9box' => 62.0],
            'Sleeping Tiger' => ['skor_smkbk_9box' => 60.0, 'skor_cli_9box' => 88.0],
            'Unfit' => ['skor_smkbk_9box' => 58.0, 'skor_cli_9box' => 60.0],
        ];

        foreach (array_keys(Evaluation::BOX_CATEGORIES) as $category) {
            $scores = $sampleScoresByCategory[$category];
            $this->post(route('admin.evaluations.store'), $this->payload([
                'tahun' => $year++,
                'skor_smkbk_9box' => $scores['skor_smkbk_9box'],
                'skor_cli_9box' => $scores['skor_cli_9box'],
                'kategori_9box' => $category,
            ]))->assertSessionHasNoErrors();
        }

        $this->assertDatabaseCount('evaluations', count(Evaluation::BOX_CATEGORIES));
    }

    public function test_store_enforces_na_rule_and_cli_calculator_formula(): void
    {
        $this->actingAs($this->admin);

        // Menolak kategori manual bila skor CLI kosong
        $this->post(route('admin.evaluations.store'), $this->payload([
            'skor_cli_9box' => null,
            'kategori_9box' => 'High Potential',
        ]))->assertSessionHasErrors('kategori_9box');

        // Menyimpan dengan sub-komponen CLI menghitung otomatis skor CLI & kategori 9-Box
        $this->post(route('admin.evaluations.store'), [
            'employee_nik' => $this->employee->nik,
            'tahun' => 2025,
            'sistem_kinerja' => 'APMS',
            'skor_smkbk_9box' => 90.0,
            'cli_inti' => 80.0,
            'cli_kepemimpinan' => 90.0,
            'cli_manajerial' => 70.0,
            'cli_spesifik' => 100.0,
        ])->assertSessionHasNoErrors();

        $saved = Evaluation::firstOrFail();
        $this->assertEquals(86.0, (float) $saved->skor_cli_9box);
        $this->assertSame('High Potential', $saved->kategori_9box);
    }

    public function test_stored_box_values_satisfy_the_mutation_rule_for_good_evaluations(): void
    {
        $good = collect(array_keys(Evaluation::BOX_CATEGORIES))
            ->filter(fn (string $name) => Str::contains($name, MutasiPolicy::GOOD_EVALUATION_BOXES))
            ->values()->all();

        $this->assertSame([
            'High Potential',
            'Promotable',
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

    public function test_penilaian_manage_permission_is_required_for_write_routes(): void
    {
        $evaluation = $this->makeEvaluation();

        Gate::define(HrisPermission::PENILAIAN_MANAGE, fn () => false);

        $this->actingAs($this->admin)->get(route('admin.evaluations.index'))->assertOk();
        $this->actingAs($this->admin)
            ->get(route('admin.evaluations.show', $evaluation))
            ->assertOk()
            ->assertDontSee('Ubah Evaluasi');

        $this->actingAs($this->admin)->get(route('admin.evaluations.create'))->assertForbidden();
        $this->actingAs($this->admin)->post(route('admin.evaluations.store'), $this->payload())->assertForbidden();
        $this->actingAs($this->admin)->get(route('admin.evaluations.edit', $evaluation))->assertForbidden();
        $this->actingAs($this->admin)->put(route('admin.evaluations.update', $evaluation), $this->payload())->assertForbidden();
        $this->actingAs($this->admin)->delete(route('admin.evaluations.destroy', $evaluation), ['alasan' => 'Alasan lengkap penghapusan'])->assertForbidden();
    }

    public function test_store_requires_at_least_one_substantive_evaluation_indicator(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.evaluations.store'), [
                'employee_nik' => $this->employee->nik,
                'tahun' => 2025,
                'sistem_kinerja' => 'APMS',
            ])
            ->assertSessionHasErrors('skor_smkbk_9box');

        $this->assertDatabaseCount('evaluations', 0);
    }

    public function test_create_with_preselected_employee_renders_derived_bidang_without_blade_service(): void
    {
        $html = $this->actingAs($this->admin)
            ->get(route('admin.evaluations.create', $this->employee->nik))
            ->assertOk()
            ->getContent();

        $this->assertMatchesRegularExpression('/<input[^>]*id="bidang_display"[^>]*value="TAN"/s', $html);
    }
}
