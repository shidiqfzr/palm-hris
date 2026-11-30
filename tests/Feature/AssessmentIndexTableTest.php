<?php

namespace Tests\Feature;

use App\Exports\AssessmentsExport;
use App\Livewire\Admin\AssessmentIndexTable;
use App\Models\Employee;
use App\Models\EmployeeAssessment;
use App\Models\MasterAuditLog;
use App\Models\User;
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

        $this->actingAs(User::factory()->create(['role' => 'admin']));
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

        $component = Livewire::test(AssessmentIndexTable::class);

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
        $emp = Employee::factory()->create(['nik' => '13008811', 'nama' => 'Asesmen Karyawan']);

        $activeAssessment = EmployeeAssessment::create([
            'employee_nik' => $emp->nik,
            'tanggal_pelaksanaan' => '2026-01-15',
            'expired_at' => now()->addYears(2)->toDateString(),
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
                    && $mapped[1] === '13008811'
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
}
