<?php

namespace Tests\Feature;

use App\Exports\AssessmentsExport;
use App\Livewire\Admin\AssessmentIndexTable;
use App\Models\Employee;
use App\Models\EmployeeAssessment;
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
 * SUT: App\Livewire\Admin\AssessmentIndexTable (Tab Riwayat Asesmen pada Manajemen Penilaian).
 */
class AssessmentIndexTableTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create(['role' => 'kasubbag_sdm']));
    }

    public function test_kpi_cards_and_status_filter_distinguish_validity_buckets(): void
    {
        $emp = Employee::factory()->create();

        EmployeeAssessment::create([
            'employee_nik' => $emp->nik,
            'tanggal_pelaksanaan' => now()->subMonths(6)->toDateString(),
            'expired_at' => now()->addYears(2)->toDateString(),
            'skor' => 4.2,
            'kategori_hasil' => 'Disarankan',
        ]);
        EmployeeAssessment::create([
            'employee_nik' => $emp->nik,
            'tanggal_pelaksanaan' => now()->subMonths(33)->toDateString(),
            'expired_at' => now()->addMonths(3)->toDateString(),
            'skor' => 3.5,
            'kategori_hasil' => 'Masih Dapat Disarankan',
        ]);
        EmployeeAssessment::create([
            'employee_nik' => $emp->nik,
            'tanggal_pelaksanaan' => now()->subYears(4)->toDateString(),
            'expired_at' => now()->subYear()->toDateString(),
            'skor' => 2.8,
            'kategori_hasil' => 'Tidak Disarankan',
        ]);

        $component = Livewire::test(AssessmentIndexTable::class)
            ->assertSeeHtml("sortBy('expired_at')")
            ->assertSee('Masih Berlaku')
            ->assertSee('Segera Kedaluwarsa')
            ->assertSee('Kedaluwarsa')
            ->assertSee('4,20');

        $this->assertSame(
            ['total' => 3, 'active' => 1, 'expiring_soon' => 1, 'expired' => 1],
            $component->instance()->kpi()
        );

        $component->set('status', AssessmentIndexTable::STATUS_EXPIRED);
        $this->assertSame(1, $component->instance()->rows->total());

        $component->call('clearKpiFilters')->assertSet('status', '');
        $this->assertSame(3, $component->instance()->rows->total());
    }

    public function test_non_admin_is_refused(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'user']));

        Livewire::test(AssessmentIndexTable::class)->assertForbidden();
    }

    public function test_export_downloads_filtered_assessments_with_formula_guard_and_audit_without_scores(): void
    {
        $emp = Employee::factory()->create([
            'nik' => '13008811',
            'nama' => 'Asesmen Karyawan',
            'jabatan' => 'Manajer Terkini',
            'unit_kerja' => 'Unit Terkini',
            'rm_level' => 'RM-1',
        ]);

        $activeAssessment = EmployeeAssessment::create([
            'employee_nik' => $emp->nik,
            'tanggal_pelaksanaan' => '2026-01-15',
            'expired_at' => now()->addYears(2)->toDateString(),
            'jabatan' => 'Askep Tanaman Historis',
            'unit_kerja' => 'Kebun Historis',
            'rm_level' => 'RM-2',
            'skor' => 4.35,
            'kategori_hasil' => 'Disarankan',
            'lembaga_asesmen' => 'LPP Agro',
            'keterangan_kompetensi' => '+1+1',
            'keterangan' => '=HYPERLINK("https://evil.example")',
        ]);
        $expiredAssessment = EmployeeAssessment::create([
            'employee_nik' => $emp->nik,
            'tanggal_pelaksanaan' => '2020-01-15',
            'expired_at' => now()->subYear()->toDateString(),
            'skor' => 2.1,
            'kategori_hasil' => 'Tidak Disarankan',
        ]);

        Excel::fake();
        Carbon::setTestNow(Carbon::create(2026, 11, 30, 12, 35, 0));

        try {
            Livewire::test(AssessmentIndexTable::class)
                ->assertSee('Ekspor Excel')
                ->set('status', AssessmentIndexTable::STATUS_ACTIVE)
                ->call('export');

            Excel::assertDownloaded('data_riwayat_asesmen_2026-11-30_123500.xlsx', function (AssessmentsExport $export) use ($activeAssessment, $expiredAssessment): bool {
                $rows = $export->query()->get();
                if ($rows->pluck('id')->all() !== [$activeAssessment->id] || $rows->contains('id', $expiredAssessment->id)) {
                    return false;
                }

                $mapped = $export->map($rows->first());
                $properties = $export->properties();

                return count($mapped) === 14
                    && $export->headings()[3] === 'JABATAN (SAAT ASESMEN)'
                    && $mapped[1] === '13008811'
                    && $mapped[3] === 'Askep Tanaman Historis'
                    && $mapped[4] === 'Kebun Historis'
                    && $mapped[5] === 'RM-2'
                    && $mapped[6] === '2026-01-15'
                    && $mapped[8] === 'Masih Berlaku'
                    && $mapped[9] === 4.35
                    && $mapped[12] === "'+1+1"
                    && $mapped[13] === "'=HYPERLINK(\"https://evil.example\")"
                    && $properties['category'] === 'HR Confidential Document';
            });
        } finally {
            Carbon::setTestNow();
        }

        $audit = MasterAuditLog::where('action', 'data_table.export')->latest('id')->first();
        $this->assertNotNull($audit);
        $this->assertSame(1, $audit->new_values['jumlah_baris'] ?? null);
        $this->assertStringNotContainsString('4.35', json_encode($audit->new_values) ?: '');
    }

    public function test_export_is_refused_when_export_gate_is_denied(): void
    {
        $emp = Employee::factory()->create();
        EmployeeAssessment::create([
            'employee_nik' => $emp->nik,
            'tanggal_pelaksanaan' => now()->subMonth()->toDateString(),
            'expired_at' => now()->addYears(2)->toDateString(),
            'skor' => 4.0,
            'kategori_hasil' => 'Disarankan',
        ]);

        Gate::define('export-data', fn () => false);

        $component = Livewire::test(AssessmentIndexTable::class)
            ->call('export')
            ->assertNoFileDownloaded();

        $this->assertSame('error', $component->get('tableNotice')['type'] ?? null);
        $this->assertDatabaseMissing('master_audit_logs', ['action' => 'data_table.export']);
    }

    public function test_displays_and_searches_historical_snapshot_and_handles_missing_career_history(): void
    {
        $emp = Employee::factory()->create([
            'jabatan' => 'Kepala Bagian SDM',
            'unit_kerja' => 'Bagian Sumber Daya Manusia',
        ]);

        $withSnapshot = EmployeeAssessment::create([
            'employee_nik' => $emp->nik,
            'tanggal_pelaksanaan' => '2024-03-10',
            'expired_at' => '2027-03-10',
            'jabatan' => 'Asisten SDM Lama',
            'unit_kerja' => 'Kebun Sungai Dekan',
            'rm_level' => 'RM-3',
            'skor' => 4.10,
            'kategori_hasil' => 'Disarankan',
        ]);

        EmployeeAssessment::create([
            'employee_nik' => $emp->nik,
            'tanggal_pelaksanaan' => '2020-02-01',
            'expired_at' => '2023-02-01',
            'jabatan' => null,
            'unit_kerja' => null,
            'rm_level' => null,
            'skor' => 3.50,
            'kategori_hasil' => 'Masih Dapat Disarankan',
        ]);

        $component = Livewire::test(AssessmentIndexTable::class)
            ->assertSee('Jabatan &amp; Unit', false)
            ->assertSee('Skor')
            ->assertSee('Kategori Hasil')
            ->assertSee('Asisten SDM Lama')
            ->assertSee('Kebun Sungai Dekan')
            ->assertSee('Riwayat karir belum tercatat')
            ->assertDontSee('Kepala Bagian SDM');

        $component->set('search', 'Asisten SDM Lama');
        $this->assertSame([$withSnapshot->id], collect($component->instance()->rows->items())->pluck('id')->all());

        $component->set('search', 'Kepala Bagian SDM');
        $this->assertSame(0, $component->instance()->rows->total());
    }

    public function test_prioritized_four_filters_and_namespaced_kpi_url(): void
    {
        $emp = Employee::factory()->create();

        $target = EmployeeAssessment::create([
            'employee_nik' => $emp->nik,
            'tanggal_pelaksanaan' => '2025-05-20',
            'expired_at' => '2028-05-20',
            'jabatan' => 'Asisten Tanaman',
            'unit_kerja' => 'Kebun Sungai Dekan',
            'rm_level' => 'RM-3',
            'skor' => 4.10,
            'kategori_hasil' => 'Disarankan',
        ]);

        EmployeeAssessment::create([
            'employee_nik' => $emp->nik,
            'tanggal_pelaksanaan' => '2021-01-10',
            'expired_at' => '2024-01-10',
            'jabatan' => 'Asisten Lama',
            'unit_kerja' => 'Kebun Parindu',
            'rm_level' => 'RM-3',
            'skor' => 3.20,
            'kategori_hasil' => 'Masih Dapat Disarankan',
        ]);

        $component = Livewire::test(AssessmentIndexTable::class);

        // Filter Lanjutan keeps strictly 4 prioritized panel controls (plus 1 KPI-driven status filter withoutControl).
        $filters = (new \ReflectionMethod(AssessmentIndexTable::class, 'filters'))->invoke($component->instance());
        $panelControls = array_values(array_map(
            fn ($f) => $f->property,
            array_filter($filters, fn ($f) => $f->hasControl())
        ));
        $this->assertSame(['kategori', 'unit', 'from', 'to'], $panelControls);

        $component->set('unit', 'Kebun Sungai Dekan')->set('kategori', 'Disarankan');
        $this->assertSame([$target->id], collect($component->instance()->rows->items())->pluck('id')->all());

        $component->set('unit', '')->set('kategori', '')->set('from', '2025-01-01')->set('to', '2025-12-31');
        $this->assertSame([$target->id], collect($component->instance()->rows->items())->pluck('id')->all());

        $component->set('search', 'Dekan');
        $url = $component->instance()->kpiUrl(['status' => AssessmentIndexTable::STATUS_ACTIVE]);
        $this->assertStringContainsString('tab=asesmen', $url);
        $this->assertStringContainsString('asesmen_status=active', $url);
        $this->assertStringContainsString('asesmen_search=Dekan', $url);
        $this->assertStringContainsString('asesmen_from=2025-01-01', $url);
        $this->assertStringNotContainsString('&search=', $url);
        $this->assertStringNotContainsString('&kategori=', $url);
    }

    public function test_read_only_penilaian_view_hides_write_actions(): void
    {
        $emp = Employee::factory()->create();
        EmployeeAssessment::create([
            'employee_nik' => $emp->nik,
            'tanggal_pelaksanaan' => '2025-05-20',
            'expired_at' => '2028-05-20',
            'skor' => 4.00,
            'kategori_hasil' => 'Disarankan',
        ]);

        Gate::define(HrisPermission::PENILAIAN_MANAGE, fn () => false);

        Livewire::test(AssessmentIndexTable::class)
            ->assertSee('Lihat Detail')
            ->assertDontSee('Ubah Asesmen')
            ->assertDontSee('Hapus Asesmen');
    }
}
