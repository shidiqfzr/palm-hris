<?php

namespace Tests\Feature;

use App\Exports\EvaluationsExport;
use App\Livewire\Admin\AssessmentIndexTable;
use App\Livewire\Admin\EvaluationIndexTable;
use App\Livewire\Admin\EvaluationRecap;
use App\Models\Employee;
use App\Models\Evaluation;
use App\Models\MasterAuditLog;
use App\Models\User;
use App\Support\HrisPermission;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

/**
 * SUT: App\Livewire\Admin\EvaluationIndexTable (Tab Evaluasi Kinerja & 9-Box pada Manajemen Penilaian).
 */
class EvaluationIndexTableTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => 'kasubbag_sdm']);
        $this->actingAs($this->admin);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<string, mixed>  $employee
     */
    private function makeEvaluation(array $attributes = [], array $employee = []): Evaluation
    {
        $emp = Employee::factory()->create($employee);

        return Evaluation::create($attributes + [
            'employee_nik' => $emp->nik,
            'tahun' => 2025,
            'sistem_kinerja' => 'APMS',
            'skor_smkbk_9box' => 92.5,
            'performance_rating' => 'On Target',
            'skor_cli_9box' => 84.0,
            'kategori_9box' => 'High Potential',
            'bidang_tugas' => 'TAN',
            'jabatan' => $emp->jabatan,
            'unit_kerja' => $emp->unit_kerja,
            'rm_level' => 'RM-3',
        ]);
    }

    private function table()
    {
        return Livewire::test(EvaluationIndexTable::class);
    }

    public function test_index_page_mounts_both_tabs(): void
    {
        $this->makeEvaluation();

        $this->get(route('admin.evaluations.index'))
            ->assertOk()
            ->assertSee('Manajemen Penilaian')
            ->assertSee('Evaluasi Kinerja &amp; 9-Box', false)
            ->assertSee('Riwayat Asesmen')
            ->assertSee('Rekap &amp; Matriks 9-Box', false)
            ->assertDontSee('Sinkronkan Riwayat')
            ->assertSee('Impor Excel')
            ->assertSee('fa-file-arrow-up text-primary-600', false)
            ->assertSee('Tambah Evaluasi')
            ->assertSee('Tambah Asesmen')
            ->assertSee('Ekspor Excel')
            ->assertSee('confirm-delete-evaluation-title')
            ->assertSeeLivewire(EvaluationIndexTable::class)
            ->assertSeeLivewire(AssessmentIndexTable::class)
            ->assertSeeLivewire(EvaluationRecap::class);

        $this->get(route('admin.evaluations.index', ['tab' => 'asesmen']))
            ->assertOk()
            ->assertSee('confirm-delete-assessment-title');
    }

    public function test_lists_evaluations_newest_year_first_25_per_page(): void
    {
        for ($i = 1; $i <= 26; $i++) {
            $this->makeEvaluation(['tahun' => 2000 + $i, 'bidang_tugas' => 'TAN']);
        }

        $component = $this->table()
            ->assertSet('sortField', 'tahun')
            ->assertSet('sortDirection', 'desc')
            ->assertSet('perPage', 25);

        $items = collect($component->instance()->rows->items());
        $this->assertCount(25, $items);
        $this->assertSame(2026, $items->first()->tahun);
        $this->assertSame(2002, $items->last()->tahun);
        $this->assertSame(26, $component->instance()->rows->total());
    }

    public function test_search_matches_nik_name_and_unit(): void
    {
        $target = $this->makeEvaluation([], ['nik' => '77001122', 'nama' => 'Zainal Pencari', 'jabatan' => 'Manajer Contoh', 'unit_kerja' => 'Unit Spesifik Satu']);
        $this->makeEvaluation([], ['nama' => 'Orang Lain', 'jabatan' => 'Asisten Biasa', 'unit_kerja' => 'Kebun Biasa']);

        $component = $this->table();

        foreach (['77001122', 'Zainal Pencari', 'Manajer Contoh', 'Unit Spesifik'] as $term) {
            $component->set('search', $term);
            $this->assertSame([$target->id], collect($component->instance()->rows->items())->pluck('id')->all(), "Search for [{$term}]");
        }

        $component->set('search', 'tidak ada yang cocok');
        $this->assertSame(0, $component->instance()->rows->total());
    }

    public function test_tahun_and_kategori_filters(): void
    {
        $this->makeEvaluation(['tahun' => 2024, 'kategori_9box' => 'Promotable 1']);
        $this->makeEvaluation(['tahun' => 2025, 'kategori_9box' => 'High Potential']);

        $component = $this->table()->set('tahun', '2025');
        $this->assertSame([2025], collect($component->instance()->rows->items())->pluck('tahun')->all());

        $component->set('tahun', '')->set('kategori', 'Promotable 1');
        $this->assertSame([2024], collect($component->instance()->rows->items())->pluck('tahun')->all());
    }

    public function test_kpi_cards_count_by_holding_9box_groups(): void
    {
        $this->makeEvaluation(['kategori_9box' => 'High Potential', 'skor_smkbk_9box' => 100]);
        $this->makeEvaluation(['kategori_9box' => 'Promotable 2', 'skor_smkbk_9box' => 90]);
        $this->makeEvaluation(['kategori_9box' => 'Solid Contributor', 'skor_smkbk_9box' => 80]);
        $this->makeEvaluation(['kategori_9box' => 'Sleeping Tiger', 'skor_smkbk_9box' => 60]);
        $this->makeEvaluation(['kategori_9box' => 'Unfit', 'skor_smkbk_9box' => 70]);

        $component = $this->table();

        $this->assertEquals(
            ['total' => 5, 'high_potential_promotable' => 2, 'solid' => 1, 'pembinaan' => 2, 'rata_rata' => 80.0],
            $component->instance()->kpi()
        );

        $component->set('kelompok', EvaluationIndexTable::KELOMPOK_PEMBINAAN);
        $this->assertSame(2, $component->instance()->rows->total());

        $component->call('clearKpiFilters')->assertSet('kelompok', '');
        $this->assertSame(5, $component->instance()->rows->total());
    }

    public function test_no_internal_document_names_rendered(): void
    {
        $this->makeEvaluation();

        $html = $this->get(route('admin.evaluations.index'))->getContent();

        foreach (['AGENTS.md', 'DOMAIN.md', 'DESIGN.md', 'ENGINEERING.md', 'SECURITY.md', 'SSOT'] as $name) {
            $this->assertStringNotContainsString($name, $html);
        }
    }

    public function test_non_admin_is_refused(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'user']));

        Livewire::test(EvaluationIndexTable::class)->assertForbidden();
    }

    public function test_export_downloads_filtered_evaluations_with_formula_guard_and_audit_without_scores(): void
    {
        $oldEval = $this->makeEvaluation(['tahun' => 2024, 'skor_smkbk_9box' => 81.5]);
        $targetEval = $this->makeEvaluation([
            'tahun' => 2025,
            'skor_smkbk_9box' => 107.25,
            'skor_cli_9box' => 88.5,
            'performance_rating' => 'Outstanding',
            'kategori_9box' => 'High Potential',
            'bidang_tugas' => 'TAN',
            'jabatan' => 'Asisten Afdeling Historis',
            'unit_kerja' => 'Kebun Historis',
            'rm_level' => 'RM-3',
            'keterangan' => '=SUM(A1:A2)',
        ], ['nik' => '13004521', 'nama' => 'Siti Formula', 'jabatan' => 'Manajer Terkini', 'unit_kerja' => 'Unit Terkini', 'rm_level' => 'RM-1']);

        Excel::fake();
        Carbon::setTestNow(Carbon::create(2026, 11, 30, 12, 30, 0));

        try {
            Livewire::test(EvaluationIndexTable::class)
                ->assertSee('Ekspor Excel')
                ->set('tahun', '2025')
                ->call('export');

            Excel::assertDownloaded('data_evaluasi_tahunan_2026-11-30_123000.xlsx', function (EvaluationsExport $export) use ($oldEval, $targetEval): bool {
                $rows = $export->query()->get();
                if ($rows->pluck('id')->all() !== [$targetEval->id] || $rows->contains('id', $oldEval->id)) {
                    return false;
                }

                $mapped = $export->map($rows->first());
                $properties = $export->properties();

                return count($mapped) === 14
                    && $export->headings()[3] === 'JABATAN (PERIODE)'
                    && $export->headings()[12] === 'BIDANG FUNGSIONAL'
                    && $mapped[1] === '13004521'
                    && $mapped[3] === 'Asisten Afdeling Historis'
                    && $mapped[4] === 'Kebun Historis'
                    && $mapped[5] === 'RM-3'
                    && $mapped[6] === 2025
                    && $mapped[8] === 107.25
                    && $mapped[13] === "'=SUM(A1:A2)"
                    && $properties['category'] === 'HR Confidential Document'
                    && str_contains($properties['creator'], $this->admin->name);
            });
        } finally {
            Carbon::setTestNow();
        }

        $audit = MasterAuditLog::where('action', 'data_table.export')->latest('id')->first();
        $this->assertNotNull($audit);
        $this->assertSame(1, $audit->new_values['jumlah_baris'] ?? null);
        $this->assertStringNotContainsString('107.25', json_encode($audit->new_values) ?: '');
    }

    public function test_export_is_refused_when_export_gate_is_denied(): void
    {
        $this->makeEvaluation();
        Gate::define('export-data', fn () => false);

        $component = Livewire::test(EvaluationIndexTable::class)
            ->call('export')
            ->assertNoFileDownloaded();

        $this->assertSame('error', $component->get('tableNotice')['type'] ?? null);
        $this->assertDatabaseMissing('master_audit_logs', ['action' => 'data_table.export']);
    }

    public function test_bidang_renders_as_dedicated_sortable_column_outside_9box_cell(): void
    {
        $keu = $this->makeEvaluation(['tahun' => 2024, 'bidang_tugas' => 'KEU', 'kategori_9box' => 'High Potential']);
        $umu = $this->makeEvaluation(['tahun' => 2025, 'bidang_tugas' => 'UMU', 'kategori_9box' => 'Promotable 1']);

        $component = $this->table()
            ->assertSee('Bidang')
            ->assertSee('KEU')
            ->assertSee('UMU')
            ->assertDontSee('Bidang: KEU')
            ->assertDontSee('Bidang: UMU');

        $component->call('sortBy', 'bidang_tugas');
        $this->assertSame([$keu->id, $umu->id], collect($component->instance()->rows->items())->pluck('id')->all());

        $component->call('sortBy', 'bidang_tugas');
        $this->assertSame([$umu->id, $keu->id], collect($component->instance()->rows->items())->pluck('id')->all());
    }

    public function test_displays_and_searches_historical_snapshot_not_current_employee_position(): void
    {
        $promoted = $this->makeEvaluation([
            'tahun' => 2023,
            'jabatan' => 'Asisten Tanaman Lama',
            'unit_kerja' => 'Kebun Sungai Dekan',
            'rm_level' => 'RM-3',
            'bidang_tugas' => 'TAN',
        ], [
            'nik' => '13004853',
            'nama' => 'DJOKO PURWANTO',
            'jabatan' => 'Kepala Sub Bagian Pengembangan SDM & Talenta',
            'unit_kerja' => 'Bagian Sumber Daya Manusia',
        ]);

        $missingHistory = $this->makeEvaluation([
            'tahun' => 2022,
            'jabatan' => null,
            'unit_kerja' => null,
            'rm_level' => null,
            'bidang_tugas' => null,
        ], [
            'nik' => '13004899',
            'nama' => 'TANPA RIWAYAT',
            'jabatan' => 'Jabatan Baru Saat Ini',
            'unit_kerja' => 'Unit Baru Saat Ini',
        ]);

        $component = $this->table()
            ->assertSee('Jabatan &amp; Unit', false)
            ->assertSee('Asisten Tanaman Lama')
            ->assertSee('Kebun Sungai Dekan')
            ->assertSee('Riwayat karir belum tercatat')
            ->assertDontSee('Kepala Sub Bagian Pengembangan SDM &amp; Talenta', false)
            ->assertDontSee('Jabatan Baru Saat Ini');

        // Search matches historical position
        $component->set('search', 'Asisten Tanaman Lama');
        $this->assertSame([$promoted->id], collect($component->instance()->rows->items())->pluck('id')->all());

        // Search does NOT falsely match newer employee.jabatan when historical snapshot differs
        $component->set('search', 'Pengembangan SDM & Talenta');
        $this->assertSame(0, $component->instance()->rows->total());

        $this->assertNotNull($missingHistory);
    }

    public function test_prioritized_four_filters_indonesian_decimal_formatting_and_tab_url_isolation(): void
    {
        $first = $this->makeEvaluation([
            'tahun' => 2025,
            'sistem_kinerja' => 'APMS',
            'skor_smkbk_9box' => 92.5,
            'skor_cli_9box' => 84.0,
            'performance_rating' => 'Outstanding',
            'kategori_9box' => 'High Potential',
            'bidang_tugas' => 'UMU',
        ]);

        $second = $this->makeEvaluation([
            'tahun' => 2022,
            'sistem_kinerja' => 'SMKBK',
            'skor_smkbk_9box' => 81.25,
            'skor_cli_9box' => 75.0,
            'performance_rating' => 'Good',
            'kategori_9box' => 'Solid Contributor',
            'bidang_tugas' => 'TAN',
        ]);

        $component = $this->table()
            ->assertSee('92,50')
            ->assertSee('84,00')
            ->assertDontSee('92.50');

        // Filter Lanjutan keeps strictly 4 prioritized panel controls (plus 1 KPI-driven filter withoutControl).
        $filters = (new \ReflectionMethod(EvaluationIndexTable::class, 'filters'))->invoke($component->instance());
        $panelControls = array_values(array_map(
            fn ($f) => $f->property,
            array_filter($filters, fn ($f) => $f->hasControl())
        ));
        $this->assertSame(['tahun', 'kategori', 'rating', 'bidang'], $panelControls);

        $component->set('rating', 'Outstanding')->set('bidang', 'UMU');
        $this->assertSame([$first->id], collect($component->instance()->rows->items())->pluck('id')->all());

        $component->set('rating', 'Good')->set('bidang', 'TAN')->set('tahun', '2022')->set('kategori', 'Solid Contributor');
        $this->assertSame([$second->id], collect($component->instance()->rows->items())->pluck('id')->all());

        // URL query params belonging to Tab 2 (asesmen_*) must never bleed into Tab 1.
        $this->get(route('admin.evaluations.index', [
            'tab' => 'evaluasi',
            'asesmen_search' => 'tidak-akan-cocok-di-evaluasi',
            'asesmen_kategori' => 'Disarankan',
        ]))
            ->assertOk()
            ->assertSee('92,50');
    }

    public function test_read_only_penilaian_view_hides_write_actions(): void
    {
        $this->makeEvaluation();

        Gate::define(HrisPermission::PENILAIAN_MANAGE, fn () => false);

        $this->get(route('admin.evaluations.index'))
            ->assertOk()
            ->assertSee('Lihat Detail')
            ->assertDontSee('Impor Excel')
            ->assertDontSee('Tambah Evaluasi')
            ->assertDontSee('Tambah Asesmen')
            ->assertDontSee('Ubah Evaluasi')
            ->assertDontSee('Hapus Evaluasi');
    }
}
