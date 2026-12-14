<?php

namespace Tests\Feature;

use App\Livewire\Tables\JobHistoryTable;
use App\Models\Employee;
use App\Models\JobHistory;
use App\Models\Position;
use App\Models\StructureDecree;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

use function Livewire\invade;

/**
 * SUT: App\Livewire\Tables\JobHistoryTable (employee profile, job history).
 */
class JobHistoryTableTest extends TestCase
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

        // The employee observer seeds an initial history row; start from a known set instead.
        JobHistory::query()->forceDelete();

        // Seven positions: "Jabatan 01" is the oldest, "Jabatan 07" the newest.
        for ($i = 1; $i <= 7; $i++) {
            $this->makeHistory($this->employee, [
                'jabatan' => sprintf('Jabatan %02d', $i),
                'tmt_awal' => sprintf('2020-%02d-01', $i),
            ]);
        }

        $this->makeHistory($this->other, ['jabatan' => 'Jabatan Karyawan Lain', 'tmt_awal' => '2021-01-01']);
    }

    /** @param array<string, mixed> $attributes */
    private function makeHistory(Employee $employee, array $attributes): JobHistory
    {
        return JobHistory::create($attributes + [
            'employee_nik' => $employee->nik,
            'unit_kerja' => 'Kebun Umum',
            'level' => 'Karpim',
            'golongan' => 'IIIA/00',
            'jenis_mutasi' => 'ROTASI',
            'nomor_sk' => 'SK/UMUM/001',
            'catatan' => 'Catatan rahasia',
        ]);
    }

    private function table()
    {
        return Livewire::test(JobHistoryTable::class, ['employeeId' => $this->employee->nik]);
    }

    public function test_a_bezetting_row_shows_its_source_badge_estimated_start_and_file_text(): void
    {
        $this->makeHistory($this->employee, [
            'jabatan' => 'Asisten Kepala Bezetting', 'tmt_awal' => '2019-02-01', 'tmt_akhir' => '2019-12-31',
            'jenis_mutasi' => null, 'nomor_sk' => null, 'sumber' => JobHistory::SUMBER_BEZETTING, 'tmt_awal_diperkirakan' => true,
            'jenis_perubahan_terdeteksi' => 'PERUBAHAN_JABATAN', 'teks_sumber' => 'Asisten Kepala | KEBUN INTI PARINDU (K.SAWIT)',
            'catatan' => 'Direkonstruksi dari Bezetting Februari 2026 (bukan SK mutasi)',
        ]);

        $this->table()->set('perPage', 25)
            ->assertSee('Bezetting Historis')
            ->assertSee('(perkiraan)')
            ->assertSee('Perubahan Jabatan')
            ->assertSee('Bez Feb 2026: Asisten Kepala | KEBUN INTI PARINDU (K.SAWIT)');
    }

    public function test_main_and_concurrent_bezetting_rows_each_show_only_their_own_source_text_and_why_they_end(): void
    {
        JobHistory::where('employee_nik', $this->employee->nik)->delete(); // only the rows of this scenario
        $text = 'Asisten Kepala (merangkap Manajer Kebun tmt 1 Februari 2024) | KEBUN PARINDU (KARET)';
        $common = ['jenis_mutasi' => null, 'nomor_sk' => null, 'sumber' => JobHistory::SUMBER_BEZETTING, 'teks_sumber' => $text,
            'catatan' => 'Direkonstruksi dari Bezetting Januari 2026 (bukan SK mutasi)', 'tmt_akhir' => '2026-02-28'];
        $this->makeHistory($this->employee, $common + ['jabatan' => 'Asisten Kepala', 'tmt_awal' => '2023-11-01', 'jenis_perubahan_terdeteksi' => 'PENEMPATAN_AWAL']);
        $this->makeHistory($this->employee, $common + ['jabatan' => 'Manajer Kebun', 'tmt_awal' => '2024-02-01', 'status_penugasan' => 'Plt', 'jenis_perubahan_terdeteksi' => 'TUGAS_RANGKAP']);
        $this->makeHistory($this->employee, ['jabatan' => 'Manajer Kebun', 'tmt_awal' => '2026-03-01', 'tmt_akhir' => null, 'jenis_mutasi' => null, 'nomor_sk' => null, 'sumber' => JobHistory::SUMBER_DATA_AWAL]);

        $html = $this->table()->set('perPage', 25)
            ->assertSee('Bez Jan 2026: Asisten Kepala | KEBUN PARINDU (KARET)')
            ->assertSee('Bez Jan 2026: merangkap Manajer Kebun tmt 1 Februari 2024 | KEBUN PARINDU (KARET)')
            ->assertSeeHtml('title="Berakhir sebelum riwayat aplikasi dimulai (01 Mar 2026)"')
            ->html();

        $this->assertStringNotContainsString('>Bez Jan 2026: Asisten Kepala (merangkap', $html, 'the full cell text is only in the hover title');
    }

    public function test_header_shows_the_row_count_without_title_or_export(): void
    {
        $total = $this->table()->instance()->rows->total();
        $html = $this->table()->html();
        preg_match('/<p role="status"[^>]*>(.*?)<\/p>/s', $html, $region);

        $this->assertStringStartsWith($total.' Riwayat Jabatan', trim(preg_replace('/\s+/', ' ', strip_tags($region[1]))));
        $this->assertStringNotContainsString('Ekspor Excel', $html);
        $this->assertStringNotContainsString('text-sm font-bold text-surface-900', $html, 'embedded tables have no header title');

        preg_match('/<p role="status"[^>]*>(.*?)<\/p>/s', $this->table()->set('search', 'Jabatan 01')->html(), $filtered);
        $this->assertStringStartsWith('1 Riwayat Jabatan', trim(preg_replace('/\s+/', ' ', strip_tags($filtered[1]))));
    }

    public function test_lists_only_this_employees_records(): void
    {
        $component = $this->table()->set('perPage', 10)
            ->assertSee('Jabatan 01')
            ->assertSee('Jabatan 07')
            ->assertDontSee('Jabatan Karyawan Lain');

        $this->assertSame(7, $component->instance()->rows->total());
    }

    public function test_default_sort_and_standard_page_size(): void
    {
        $component = $this->table()
            ->assertSet('sortField', 'tmt_awal')
            ->assertSet('sortDirection', 'desc')
            ->assertSet('perPage', 25)
            ->assertSeeInOrder(['Jabatan 07', 'Jabatan 06', 'Jabatan 05', 'Jabatan 04', 'Jabatan 03'])
            ->assertSeeHtml('id="per-page-riwayat_jabatan_page"')
            // Sortable headers: Periode and Jabatan & Unit (sorted by position) only.
            ->assertSeeHtml("sortBy('tmt_awal')")
            ->assertSeeHtml("sortBy('jabatan')")
            ->assertDontSeeHtml("sortBy('unit_kerja')")
            ->assertDontSeeHtml("sortBy('jenis_mutasi')")
            ->assertDontSeeHtml("sortBy('nomor_sk')");

        $this->assertCount(7, $component->instance()->rows->items());
        $this->assertSame([10, 25, 50, 100], invade($component->instance())->perPageOptions());
    }

    public function test_search_matches_declared_columns(): void
    {
        JobHistory::where('jabatan', 'Jabatan 02')->update(['unit_kerja' => 'Kebun Ngabang']);
        JobHistory::where('jabatan', 'Jabatan 03')->update(['jenis_mutasi' => 'PROMOSI']);
        JobHistory::where('jabatan', 'Jabatan 04')->update(['nomor_sk' => 'SK/DIR/777']);
        JobHistory::where('jabatan', 'Jabatan 05')->update(['catatan' => 'Kata Tersembunyi']);

        $component = $this->table();

        $cases = ['Jabatan 01' => 'Jabatan 01', 'Ngabang' => 'Jabatan 02', 'PROMOSI' => 'Jabatan 03', 'DIR/777' => 'Jabatan 04'];

        foreach ($cases as $term => $expected) {
            $component->set('search', $term);
            $titles = collect($component->instance()->rows->items())->pluck('jabatan')->all();
            $this->assertSame([$expected], $titles, "Search for [{$term}]");
        }

        $component->set('search', 'Kata Tersembunyi');
        $this->assertSame(0, $component->instance()->rows->total());
        $component->set('search', 'Karyawan Lain');
        $this->assertSame(0, $component->instance()->rows->total());
    }

    public function test_the_table_keeps_at_most_six_data_columns_with_unit_and_sk_on_sub_lines(): void
    {
        $columns = collect(invade($this->table()->instance())->columns())->reject(fn ($c) => $c->key === 'aksi');

        $this->assertLessThanOrEqual(6, $columns->count(), 'DESIGN §7.5: at most six data columns, so the profile table fits 1366px');
        $this->assertSame(['Periode', 'Jabatan & Unit', 'RM Band / Golongan', 'Mutasi & SK', 'Struktur yang Berlaku'], $columns->pluck('label')->values()->all());

        JobHistory::where('jabatan', 'Jabatan 01')->update(['unit_kerja' => 'Kebun Ngabang', 'nomor_sk' => 'SK/DIR/777']);
        $this->table()->set('search', 'Jabatan 01')->assertSee('Kebun Ngabang')->assertSee('SK/DIR/777');
    }

    public function test_tampered_sort_field_is_ignored(): void
    {
        $this->table()
            ->set('sortField', 'employee_nik; drop')
            ->assertOk()
            ->assertSet('sortField', 'tmt_awal')
            ->assertSeeInOrder(['Jabatan 07', 'Jabatan 06', 'Jabatan 05']);
    }

    public function test_page_name_is_isolated(): void
    {
        // 25 newer positions fill page 1, so the seven seeded ones land on page 2.
        for ($i = 1; $i <= 25; $i++) {
            $this->makeHistory($this->employee, [
                'jabatan' => sprintf('Tambahan %02d', $i),
                'tmt_awal' => sprintf('2022-01-%02d', $i),
            ]);
        }

        $component = $this->table()
            ->call('gotoPage', 2, 'riwayat_jabatan_page')
            ->assertSet('paginators.riwayat_jabatan_page', 2)
            ->assertSee('Jabatan 02')
            ->assertDontSee('Tambahan 25')
            ->assertSeeHtml("gotoPage(1, 'riwayat_jabatan_page')")
            ->assertSeeHtml('id="per-page-riwayat_jabatan_page"');

        $this->assertSame('riwayat_jabatan_page', $component->instance()->rows->getPageName());
        $this->assertSame(2, $component->instance()->rows->currentPage());
    }

    public function test_row_actions_are_one_kebab_menu_that_opens_the_shared_reasoned_delete_dialog(): void
    {
        $closed = JobHistory::where('jabatan', 'Jabatan 06')->firstOrFail();
        $closed->update(['tmt_akhir' => '2020-06-30']);

        $this->table()
            ->assertSeeHtml('aria-haspopup="menu"')
            ->assertSee('Ubah Riwayat')
            ->assertSee('Hapus Riwayat')
            ->assertSeeHtml("\$dispatch('confirm-delete'")
            ->assertSeeHtml('id="confirm-delete-reason"')
            ->assertSee('Hapus Riwayat Jabatan')
            // No row of coloured buttons and no browser confirm box (DESIGN §7.5, §7.6).
            ->assertDontSeeHtml('confirm(\'')
            ->assertDontSeeHtml('bg-warning-700 text-white');
    }

    public function test_a_running_row_offers_no_delete(): void
    {
        JobHistory::where('employee_nik', $this->employee->nik)->update(['tmt_akhir' => '2020-12-31']);
        JobHistory::where('jabatan', 'Jabatan 07')->update(['tmt_akhir' => null]);

        $html = $this->table()->html();

        $this->assertSame(6, substr_count($html, 'Hapus Riwayat</span>'), 'six closed rows offer delete, the running one does not');
    }

    public function test_the_rm_band_comes_from_the_master_formasi_and_old_names_fall_back_to_the_level(): void
    {
        Position::factory()->create(['nama' => 'Jabatan 07', 'rm_level' => 'RM-3']);

        $this->table()
            ->assertSee('RM Band / Golongan')
            ->assertSeeHtml('>RM-3</span>')
            ->assertSee('RM Band tidak tersedia: jabatan ini tidak tercantum pada Master Formasi saat ini');
    }

    public function test_employee_id_cannot_be_changed_from_the_client(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);

        $this->table()->set('employeeId', $this->other->nik);
    }

    public function test_table_actions_show_loading_state(): void
    {
        $targets = 'search, sortBy, perPage, gotoPage, nextPage, previousPage, resetFilters';

        $this->table()
            ->assertSeeHtml('wire:loading.delay.remove wire:target="'.$targets.'"')
            ->assertSeeHtml('wire:loading.delay.class.remove="hidden" wire:target="'.$targets.'"')
            ->assertSeeHtml('wire:loading.attr="aria-busy" wire:target="'.$targets.'"');
    }

    public function test_structure_in_force_column_matches_each_placement_with_the_decree_in_force_at_its_start(): void
    {
        StructureDecree::create([
            'sk_number' => 'DPSB/SKPTS/352/IX/2026', 'title' => 'Perubahan Struktur', 'sk_date' => '2020-06-01', 'effective_date' => '2020-06-01',
            'status' => StructureDecree::STATUS_APPLIED, 'source_path' => 'decrees/352.xlsx', 'source_sha256' => str_repeat('a', 64), 'applied_at' => now(),
            'snapshot' => ['units' => ['Kebun Umum' => ['kode' => 'Kebun', 'wilayah' => 'W', 'urutan' => 1, 'is_active' => true, 'seats' => [
                'Jabatan 07' => ['rm_level' => 'RM-1', 'level' => 'Karpim', 'bidang' => 'TAN', 'kuota' => 1],
            ]]]],
        ]);

        $html = Livewire::test(JobHistoryTable::class, ['employeeId' => $this->employee->nik])
            ->assertSee('Struktur yang Berlaku')
            ->assertSee('DPSB/SKPTS/352/IX/2026')
            ->assertSee('Tidak tercantum pada struktur SK')
            ->assertSee('Sebelum SK struktur pertama')
            ->html();

        // Jabatan 07 (1 Jul 2020) ada pada versi itu; Jabatan 06 (hari berlakunya SK) tidak tercantum.
        $this->assertSame(1, substr_count($html, 'Tidak tercantum pada struktur SK'));
    }

    public function test_structure_in_force_column_says_before_first_decree_when_no_decree_exists(): void
    {
        Livewire::test(JobHistoryTable::class, ['employeeId' => $this->employee->nik])
            ->assertSee('Sebelum SK struktur pertama')
            ->assertDontSee('Tidak tercantum pada struktur SK');
    }

    public function test_tidy_columns_indonesian_dates_semantic_badges_and_permission_gate(): void
    {
        JobHistory::where('jabatan', 'Jabatan 07')->update([
            'tmt_awal' => '2026-08-01',
            'jenis_mutasi' => 'PROMOSI',
            'golongan' => 'IIIC/02',
        ]);

        $this->table()
            ->assertSeeHtml('class="px-4 py-3 text-surface-900"')
            ->assertSee('01 Agt 2026')
            ->assertSee('font-mono tabular-nums text-xs font-medium text-surface-700', false)
            ->assertSee('IIIC/02')
            ->assertSee('Promosi')
            ->assertSee('bg-primary-50 text-primary-800 border-primary-200', false);

        $this->actingAs(User::factory()->create(['role' => 'user']));

        Livewire::test(JobHistoryTable::class, ['employeeId' => $this->employee->nik])
            ->assertForbidden();
    }
}
