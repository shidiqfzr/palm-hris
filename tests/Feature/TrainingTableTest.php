<?php

namespace Tests\Feature;

use App\Livewire\Tables\TrainingTable;
use App\Models\Employee;
use App\Models\Training;
use App\Models\User;
use App\Services\TrainingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

use function Livewire\invade;

/**
 * SUT: App\Livewire\Tables\TrainingTable (employee profile, training history).
 */
class TrainingTableTest extends TestCase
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

        // Seven trainings for the employee: Pelatihan 01 is the oldest, Pelatihan 07 the newest.
        for ($i = 1; $i <= 7; $i++) {
            $this->makeTraining([
                'judul' => sprintf('Pelatihan %02d', $i),
                'tanggal_mulai' => sprintf('2024-%02d-01', $i),
                'tanggal_akhir' => sprintf('2024-%02d-05', $i),
            ])->employees()->attach($this->employee->nik);
        }

        $this->makeTraining(['judul' => 'Pelatihan Karyawan Lain'])->employees()->attach($this->other->nik);
    }

    /** @param array<string, mixed> $attributes */
    private function makeTraining(array $attributes): Training
    {
        return Training::create($attributes + [
            'jenis' => 'Teknis',
            'metode' => 'Luring',
            'tanggal_mulai' => '2023-01-01',
            'tanggal_akhir' => '2023-01-02',
            'biaya_tiket_peserta' => 0,
            'biaya_pelatihan' => 0,
            'penyelenggara' => 'Lembaga Umum',
            'nomor_surat' => 'NS/001',
            'tanggal_surat' => '2023-01-01',
            'keterangan' => 'Keterangan rahasia',
            'bidang_pelatihan' => 'Tanaman',
            'jam_belajar_per_hari' => 8,
        ]);
    }

    private function table()
    {
        return Livewire::test(TrainingTable::class, ['employeeId' => $this->employee->nik]);
    }

    public function test_header_shows_the_row_count_without_title_or_export(): void
    {
        $total = $this->table()->instance()->rows->total();
        $html = $this->table()->html();
        preg_match('/<p role="status"[^>]*>(.*?)<\/p>/s', $html, $region);

        $this->assertStringStartsWith($total.' Pelatihan', trim(preg_replace('/\s+/', ' ', strip_tags($region[1]))));
        $this->assertStringNotContainsString('Ekspor Excel', $html);
        $this->assertStringNotContainsString('text-sm font-bold text-surface-900', $html, 'embedded tables have no header title');

        preg_match('/<p role="status"[^>]*>(.*?)<\/p>/s', $this->table()->set('search', 'Pelatihan 01')->html(), $filtered);
        $this->assertStringStartsWith('1 Pelatihan', trim(preg_replace('/\s+/', ' ', strip_tags($filtered[1]))));
    }

    public function test_lists_only_this_employees_records(): void
    {
        $component = $this->table()->set('perPage', 10)
            ->assertSee('Pelatihan 01')
            ->assertSee('Pelatihan 07')
            ->assertDontSee('Pelatihan Karyawan Lain');

        $this->assertSame(7, $component->instance()->rows->total());
    }

    public function test_default_sort_and_standard_page_size(): void
    {
        $component = $this->table()
            ->assertSet('sortField', 'tanggal_mulai')
            ->assertSet('sortDirection', 'desc')
            ->assertSet('perPage', 25)
            ->assertSeeInOrder(['Pelatihan 07', 'Pelatihan 06', 'Pelatihan 05', 'Pelatihan 04', 'Pelatihan 03'])
            ->assertSeeHtml('id="per-page-pelatihan_page"')
            // Sortable headers: Judul Pelatihan, Tanggal, Penyelenggara only.
            ->assertSeeHtml("sortBy('judul')")
            ->assertSeeHtml("sortBy('tanggal_mulai')")
            ->assertSeeHtml("sortBy('penyelenggara')")
            ->assertDontSeeHtml("sortBy('jenis')")
            ->assertDontSeeHtml("sortBy('sertifikat')")
            ->assertDontSeeHtml("sortBy('aksi')")
            // Delete confirmation uses the shared x-admin.modal dialog rather than browser confirm().
            ->assertSee('Hapus Riwayat Pelatihan')
            ->assertDontSeeHtml('confirm(');

        $this->assertCount(7, $component->instance()->rows->items());
        $this->assertSame([10, 25, 50, 100], invade($component->instance())->perPageOptions());
    }

    public function test_search_matches_declared_columns(): void
    {
        Training::where('judul', 'Pelatihan 02')->update(['penyelenggara' => 'Balai Sawit Medan']);
        Training::where('judul', 'Pelatihan 03')->update(['jenis' => 'Manajerial']);
        Training::where('judul', 'Pelatihan 04')->update(['metode' => 'Daring']);
        Training::where('judul', 'Pelatihan 05')->update(['keterangan' => 'Kata Tersembunyi']);

        $component = $this->table();

        $cases = ['Pelatihan 01' => 'Pelatihan 01', 'Balai Sawit' => 'Pelatihan 02', 'Manajerial' => 'Pelatihan 03', 'Daring' => 'Pelatihan 04'];

        foreach ($cases as $term => $expected) {
            $component->set('search', $term);
            $titles = collect($component->instance()->rows->items())->pluck('judul')->all();
            $this->assertSame([$expected], $titles, "Search for [{$term}]");
        }

        // Undeclared columns are not searched, and other employees' trainings never leak in.
        $component->set('search', 'Kata Tersembunyi');
        $this->assertSame(0, $component->instance()->rows->total());
        $component->set('search', 'Karyawan Lain');
        $this->assertSame(0, $component->instance()->rows->total());
    }

    public function test_tampered_sort_field_is_ignored(): void
    {
        $this->table()
            ->set('sortField', 'employee_nik; drop')
            ->assertOk()
            ->assertSet('sortField', 'tanggal_mulai')
            ->assertSeeInOrder(['Pelatihan 07', 'Pelatihan 06', 'Pelatihan 05']);
    }

    public function test_page_name_is_isolated(): void
    {
        // 25 newer trainings fill page 1, so the seven seeded ones land on page 2.
        for ($i = 1; $i <= 25; $i++) {
            $this->makeTraining([
                'judul' => sprintf('Tambahan %02d', $i),
                'tanggal_mulai' => sprintf('2025-01-%02d', $i),
                'tanggal_akhir' => sprintf('2025-01-%02d', $i),
            ])->employees()->attach($this->employee->nik);
        }

        $component = $this->table()
            ->call('gotoPage', 2, 'pelatihan_page')
            ->assertSet('paginators.pelatihan_page', 2)
            ->assertSee('Pelatihan 02')
            ->assertDontSee('Tambahan 25')
            ->assertSeeHtml("gotoPage(1, 'pelatihan_page')")
            ->assertSeeHtml('id="per-page-pelatihan_page"');

        $this->assertSame('pelatihan_page', $component->instance()->rows->getPageName());
        $this->assertSame(2, $component->instance()->rows->currentPage());
    }

    public function test_row_action_still_works(): void
    {
        $training = Training::where('judul', 'Pelatihan 07')->firstOrFail();
        $training->employees()->attach($this->other->nik);
        app(TrainingService::class)->recalculateManHours($training);
        $this->assertSame(80, (int) $training->fresh()->jumlah_man_hours);

        $this->table()
            ->set('deleteReason', 'Karyawan batal mengikuti pelatihan karena penugasan lain')
            ->call('detachTraining', $training->id)
            ->assertDispatched('training-row-detached')
            ->assertDontSee('Pelatihan 07');

        $this->assertFalse($training->employees()->where('employee_nik', $this->employee->nik)->exists());
        $this->assertNotNull(Training::find($training->id));
        $this->assertSame(40, (int) $training->fresh()->jumlah_man_hours);
        $this->assertDatabaseHas('master_audit_logs', [
            'action' => 'training.participant_removed',
            'entity_type' => 'training',
            'entity_id' => $training->id,
            'reason' => 'Karyawan batal mengikuti pelatihan karena penugasan lain',
        ]);

        // Livewire drops flash data at the end of an update request that does not redirect, so the
        // flashed text is checked by invoking the action directly on a mounted instance.
        $second = Training::where('judul', 'Pelatihan 06')->firstOrFail();
        $instance = $this->table()->instance();
        $instance->deleteReason = 'Penyesuaian ulang data kepesertaan';
        $instance->detachTraining($second->id);
        $this->assertSame('Pelatihan berhasil dihapus dari karyawan.', session('message'));
    }

    public function test_detach_training_requires_valid_reason(): void
    {
        $training = Training::where('judul', 'Pelatihan 07')->firstOrFail();

        $this->table()
            ->set('deleteReason', 'kurang')
            ->call('detachTraining', $training->id)
            ->assertHasErrors(['deleteReason'])
            ->assertNotDispatched('training-row-detached');

        $this->assertTrue($training->employees()->where('employee_nik', $this->employee->nik)->exists());
    }

    public function test_non_admin_cannot_mount_training_table(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'user']));

        Livewire::test(TrainingTable::class, ['employeeId' => $this->employee->nik])
            ->assertForbidden();

        $training = Training::where('judul', 'Pelatihan 07')->firstOrFail();
        $this->actingAs(User::factory()->create(['role' => 'kabag_sdm']));

        Livewire::test(TrainingTable::class, ['employeeId' => $this->employee->nik])
            ->assertOk()
            ->assertDontSee('Hapus Pelatihan')
            ->set('deleteReason', 'Permintaan pelepasan peserta uji coba')
            ->call('detachTraining', $training->id)
            ->assertForbidden();
    }

    public function test_certificate_link_uses_authorized_stream_route(): void
    {
        $training = Training::where('judul', 'Pelatihan 07')->firstOrFail();
        $training->employees()->updateExistingPivot($this->employee->nik, ['sertifikat' => 'sertifikat/demo.pdf']);

        $expectedUrl = route('admin.trainings.participants.certificate', [
            'training' => $training->id,
            'employee' => $this->employee->nik,
        ]);

        $this->table()
            ->assertSeeHtml('href="'.$expectedUrl.'"')
            ->assertDontSeeHtml('storage/sertifikat/demo.pdf');
    }

    public function test_employee_id_cannot_be_changed_from_the_client(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);

        $this->table()->set('employeeId', $this->other->nik);
    }

    public function test_row_action_shows_loading_state(): void
    {
        $targets = 'search, sortBy, perPage, gotoPage, nextPage, previousPage, resetFilters, detachTraining';

        // While the row action runs the skeleton replaces the rows, the table is busy, and the button is disabled.
        $this->table()
            ->assertSeeHtml('wire:loading.delay.remove wire:target="'.$targets.'"')
            ->assertSeeHtml('wire:loading.delay.class.remove="hidden" wire:target="'.$targets.'"')
            ->assertSeeHtml('wire:loading.attr="aria-busy" wire:target="'.$targets.'"')
            ->assertSeeHtml('wire:loading.attr="disabled" wire:target="detachTraining"');
    }

    public function test_renders_indonesian_dates_jpl_and_neutral_missing_certificate_badge(): void
    {
        // Multi-day August training (5 days * 8 jam = 40 jam) + single-day training (1 day * 6 jam = 6 jam).
        $this->makeTraining([
            'judul' => 'Pelatihan Agustus Multi Hari',
            'jenis' => 'Leadership',
            'metode' => 'In-House Training',
            'tanggal_mulai' => '2026-08-01',
            'tanggal_akhir' => '2026-08-05',
            'jam_belajar_per_hari' => 8,
        ])->employees()->attach($this->employee->nik);

        $this->makeTraining([
            'judul' => 'Workshop Sehari',
            'jenis' => 'Teknis Kelapa Sawit',
            'metode' => 'Workshop Praktik',
            'tanggal_mulai' => '2026-09-10',
            'tanggal_akhir' => '2026-09-10',
            'jam_belajar_per_hari' => 6,
        ])->employees()->attach($this->employee->nik);

        $html = $this->table()->set('perPage', 25)->html();

        // Carbon Indonesian uses 'Agt' for August; single-day training omits duplicate end date.
        $this->assertStringContainsString('01 Agt 2026', $html);
        $this->assertStringContainsString('05 Agt 2026', $html);
        $this->assertStringContainsString('10 Sep 2026', $html);
        $this->assertStringNotContainsString('10 Sep 2026 &ndash; 10 Sep 2026', $html);

        // Individual JPL column and clean 2-line Jenis / Metode stack.
        $this->assertStringContainsString('JPL', $html);
        $this->assertStringContainsString('40', $html);
        $this->assertStringContainsString('In-House Training', $html);

        // Missing certificate uses neutral surface badge with uniform text-[11px] sizing (never warning amber).
        $this->assertStringContainsString('Belum Ada', $html);
        $this->assertStringContainsString('bg-surface-100 text-surface-600 border border-surface-200 text-[11px]', $html);
        $this->assertStringNotContainsString('bg-warning-50 text-warning-800', $html);
    }

    public function test_effective_days_and_participant_override_govern_individual_jpl_and_summary(): void
    {
        $service = app(TrainingService::class);
        $freshEmployee = Employee::factory()->create();

        // Program dengan jendela akses 10 hari tetapi hari belajar efektif = 1 hari x 2 jam = 2 JPL
        $elearning = $this->makeTraining([
            'judul' => 'PALMS : Business Strategy & Execution',
            'jenis' => 'Soft Competency',
            'metode' => 'Online',
            'tanggal_mulai' => now()->format('Y-m-d'),
            'tanggal_akhir' => now()->addDays(9)->format('Y-m-d'),
            'jumlah_hari' => 1,
            'jam_belajar_per_hari' => 2,
        ]);
        $elearning->employees()->attach($freshEmployee->nik);
        $service->recalculateManHours($elearning);

        $this->assertSame(1, $elearning->effective_days);
        $this->assertSame(2, $elearning->individual_jpl);
        $this->assertSame(2, (int) $elearning->fresh()->jumlah_man_hours);

        // Pelatihan kedua dengan override durasi khusus peserta (3 hari x 6 jam = 18 JPL)
        $custom = $this->makeTraining([
            'judul' => 'Workshop Lapangan',
            'tanggal_mulai' => now()->subDays(5)->format('Y-m-d'),
            'tanggal_akhir' => now()->subDays(1)->format('Y-m-d'),
            'jam_belajar_per_hari' => 8,
        ]);
        $custom->employees()->attach($freshEmployee->nik, [
            'jumlah_hari' => 3,
            'jam_belajar_per_hari' => 6,
        ]);
        $service->recalculateManHours($custom);

        $summary = $service->employeeLearningSummary($freshEmployee);
        $this->assertSame(2, $summary['total_trainings']);
        $this->assertSame(20, $summary['total_man_hours']);
        $this->assertSame(20, $summary['year_man_hours']);

        // Tabel profil karyawan menampilkan JPL per peserta (18 jam) bukan bawaan program (40 jam)
        $component = Livewire::test(TrainingTable::class, ['employeeId' => $freshEmployee->nik])
            ->assertSeeInOrder(['Workshop Lapangan', '18', 'jam']);
        $plain = preg_replace('/\s+/', ' ', strip_tags($component->html())) ?? '';
        $this->assertDoesNotMatchRegularExpression('/\b40\s+jam\b/', $plain);
    }
}
