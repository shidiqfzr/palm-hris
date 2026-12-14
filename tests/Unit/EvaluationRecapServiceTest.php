<?php

namespace Tests\Unit;

use App\Models\Employee;
use App\Models\EmployeeAssessment;
use App\Models\Evaluation;
use App\Services\EvaluationRecapService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * SUT: App\Services\EvaluationRecapService (KPI tahunan Karpim BOD-1..3, Matriks 9-Box Romawi I–IX, status N/A, YoY, sebaran Bidang/RM Band, dan kepatuhan asesmen Karpim).
 */
class EvaluationRecapServiceTest extends TestCase
{
    use RefreshDatabase;

    private EvaluationRecapService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(EvaluationRecapService::class);
    }

    public function test_talent_overview_computes_roman_9box_karpim_scope_na_status_and_yoy(): void
    {
        $emp1 = Employee::factory()->create([
            'level' => Employee::LEVEL_KARPIM,
            'rm_level' => 'RM-1',
            'jabatan' => 'Kepala Bagian Sumber Daya Manusia',
            'unit_kerja' => 'Bagian Sumber Daya Manusia',
        ]);
        $emp2 = Employee::factory()->create([
            'level' => Employee::LEVEL_KARPIM,
            'rm_level' => 'RM-2',
            'jabatan' => 'Asisten Kepala Tanaman',
            'unit_kerja' => 'Kebun Parindu',
        ]);
        $emp3 = Employee::factory()->create([
            'level' => Employee::LEVEL_KARPIM,
            'rm_level' => 'RM-3',
            'jabatan' => 'Asisten Teknik',
            'unit_kerja' => 'PKS Parindu',
        ]);
        // Karpim aktif tanpa evaluasi (tetap dihitung di eligible_headcount bila tidak difilter keluar)
        Employee::factory()->create([
            'level' => Employee::LEVEL_KARPIM,
            'rm_level' => 'RM-3',
            'jabatan' => 'Asisten Afdeling I',
            'unit_kerja' => 'Kebun Parindu',
        ]);
        // Karpel tidak masuk cakupan Pemetaan Talenta (BOD-1 s.d. BOD-3)
        $karpel = Employee::factory()->create(['level' => Employee::LEVEL_KARPEL, 'rm_level' => 'RM-5', 'jabatan' => 'Operator PKS']);
        // Karyawan berhenti tidak dihitung ke headcount aktif
        Employee::factory()->create(['level' => Employee::LEVEL_KARPIM, 'rm_level' => 'RM-2', 'tanggal_berhenti' => '2026-01-10', 'alasan_berhenti' => 'Pensiun']);

        // Tahun sebelumnya (2024) untuk uji YoY
        Evaluation::create([
            'employee_nik' => $emp1->nik,
            'tahun' => 2024,
            'sistem_kinerja' => 'SMKBK',
            'skor_smkbk_9box' => 80.0,
            'performance_rating' => 'On Target',
            'skor_cli_9box' => 80.0, // Kotak IV (Promotable)
            'kategori_9box' => 'Promotable',
            'bidang_tugas' => 'UMU',
            'rm_level' => 'RM-1',
        ]);

        // 2025: Box I (High Potential)
        Evaluation::create([
            'employee_nik' => $emp1->nik,
            'tahun' => 2025,
            'sistem_kinerja' => 'APMS',
            'skor_smkbk_9box' => 110.0,
            'performance_rating' => 'Outstanding',
            'skor_cli_9box' => 92.0,
            'kategori_9box' => 'High Potential',
            'bidang_tugas' => 'UMU',
            'rm_level' => 'RM-1',
        ]);

        // 2025: Box V (Sleeping Tiger: Perf < 70, CLI > 85)
        Evaluation::create([
            'employee_nik' => $emp2->nik,
            'tahun' => 2025,
            'sistem_kinerja' => 'APMS',
            'skor_smkbk_9box' => 65.0,
            'performance_rating' => 'Below Target',
            'skor_cli_9box' => 88.0,
            'kategori_9box' => 'Sleeping Tiger',
            'bidang_tugas' => 'TAN',
            'rm_level' => 'RM-2',
        ]);

        // 2025: N/A karena skor CLI kosong
        Evaluation::create([
            'employee_nik' => $emp3->nik,
            'tahun' => 2025,
            'sistem_kinerja' => 'APMS',
            'skor_smkbk_9box' => 90.0,
            'performance_rating' => 'Above Target',
            'skor_cli_9box' => null,
            'kategori_9box' => null,
            'bidang_tugas' => 'TEK',
            'rm_level' => 'RM-3',
        ]);

        // 2025: Evaluasi Karpel harus diabaikan dari matriks BOD-1..3
        Evaluation::create([
            'employee_nik' => $karpel->nik,
            'tahun' => 2025,
            'sistem_kinerja' => 'APMS',
            'skor_smkbk_9box' => 95.0,
            'performance_rating' => 'Outstanding',
            'skor_cli_9box' => 90.0,
            'kategori_9box' => 'High Potential',
            'bidang_tugas' => 'TEK',
            'rm_level' => 'RM-5',
        ]);

        $overview = $this->service->talentOverview(2025);
        $kpi = $overview['kpi'];

        // Hanya 3 evaluasi Karpim yang dihitung (Karpel RM-5 dikecualikan)
        $this->assertSame(3, $kpi['total_evaluated']);
        $this->assertSame(3, $kpi['active_evaluated_count']);
        $this->assertSame(2, $kpi['categorized_count']);
        $this->assertSame(1, $kpi['na_count']);
        $this->assertSame(1, $kpi['missing_cli_count']);
        $this->assertSame(0, $kpi['missing_performance_count']);
        $this->assertSame(4, $kpi['eligible_headcount']);
        $this->assertSame(5, $kpi['active_headcount']);
        $this->assertSame(4, $kpi['karpim_count']);
        $this->assertSame(1, $kpi['karpel_count']);
        $this->assertSame(75.0, $kpi['coverage_rate']);
        $this->assertSame(1, $kpi['talent_pool_count']);
        $this->assertSame(0, $kpi['solid_count']);
        $this->assertSame(1, $kpi['pembinaan_count']);
        $this->assertEquals(88.33, $kpi['avg_performance']);
        $this->assertEquals(90.0, $kpi['avg_cli']);

        // YoY dibandingkan terhadap 2024
        $this->assertTrue($overview['yoy']['has_prev_year']);
        $this->assertSame(2024, $overview['yoy']['prev_year']);
        $this->assertEquals(8.33, $overview['yoy']['avg_performance_delta']);

        // Matriks 3x3 Romawi: baris Potensi Tinggi (index 0) memuat Kotak V (Sleeping Tiger=1), II (Promotable=0), I (High Potential=1)
        $highRow = $overview['matrix'][0]['cells'];
        $this->assertSame('V', $highRow[0]['roman']);
        $this->assertSame('Sleeping Tiger', $highRow[0]['title']);
        $this->assertSame(1, $highRow[0]['count']);
        $this->assertSame('II', $highRow[1]['roman']);
        $this->assertSame('Promotable', $highRow[1]['title']);
        $this->assertSame('I', $highRow[2]['roman']);
        $this->assertSame('High Potential', $highRow[2]['title']);
        $this->assertSame(1, $highRow[2]['count']);

        // RM Band hanya menampilkan Karpim (RM-1..RM-3), tanpa RM-4..RM-7
        $this->assertSame(['RM-1', 'RM-2', 'RM-3'], array_column($overview['by_rm_band'], 'rm_level'));

        // Sebaran bidang & filter bidang + denominator Karpim yang ikut tersaring
        $tanRow = collect($overview['by_bidang'])->firstWhere('code', 'TAN');
        $this->assertSame(1, $tanRow['total']);
        $this->assertSame(1, $tanRow['pembinaan']);

        $filteredOverview = $this->service->talentOverview(2025, 'UMU');
        $this->assertSame(1, $filteredOverview['kpi']['total_evaluated']);
        $this->assertSame(1, $filteredOverview['kpi']['eligible_headcount']);
        $this->assertSame(100.0, $filteredOverview['kpi']['coverage_rate']);
        $this->assertSame(1, $filteredOverview['kpi']['talent_pool_count']);
    }

    public function test_talent_overview_applies_holding_carry_forward_for_2025_and_2026_without_fabricating_rows(): void
    {
        $karpimWithCli = Employee::factory()->create([
            'level' => Employee::LEVEL_KARPIM,
            'rm_level' => 'RM-1',
            'jabatan' => 'Kepala Bagian Sumber Daya Manusia',
            'unit_kerja' => 'Bagian Sumber Daya Manusia',
        ]);
        $karpimNoCli = Employee::factory()->create([
            'level' => Employee::LEVEL_KARPIM,
            'rm_level' => 'RM-2',
            'jabatan' => 'Asisten Kepala Tanaman',
            'unit_kerja' => 'Kebun Parindu',
        ]);

        // 2023: SMKBK 2023 + CLI 2023
        Evaluation::create([
            'employee_nik' => $karpimWithCli->nik,
            'tahun' => 2023,
            'sistem_kinerja' => 'SMKBK',
            'skor_smkbk_9box' => 80.0, // Mid
            'skor_cli_9box' => 80.0,   // Mid -> Box IV (Promotable)
            'kategori_9box' => 'Promotable',
            'bidang_tugas' => 'UMU',
            'rm_level' => 'RM-1',
        ]);

        // 2024: SMKBK 2024 + CLI 2024
        Evaluation::create([
            'employee_nik' => $karpimWithCli->nik,
            'tahun' => 2024,
            'sistem_kinerja' => 'SMKBK',
            'skor_smkbk_9box' => 91.0, // High
            'skor_cli_9box' => 90.0,   // High -> Box I (High Potential)
            'kategori_9box' => 'High Potential',
            'bidang_tugas' => 'UMU',
            'rm_level' => 'RM-1',
        ]);

        // karpimNoCli hanya punya CLI 2023 (tidak punya CLI 2024) -> tidak dicampur ke 9-Box 2025/2026 ketika CLI 2024 aktif
        Evaluation::create([
            'employee_nik' => $karpimNoCli->nik,
            'tahun' => 2023,
            'sistem_kinerja' => 'SMKBK',
            'skor_smkbk_9box' => 88.0,
            'skor_cli_9box' => 86.0,
            'kategori_9box' => 'High Potential',
            'bidang_tugas' => 'TAN',
            'rm_level' => 'RM-2',
        ]);

        // 2025: APMS 2025 tanpa CLI (skor_cli_9box = null, kategori_9box = null)
        $eval2025WithCli = Evaluation::create([
            'employee_nik' => $karpimWithCli->nik,
            'tahun' => 2025,
            'sistem_kinerja' => 'APMS',
            'skor_smkbk_9box' => 94.0, // High + CLI 2024 (90.0) -> Box I
            'skor_cli_9box' => null,
            'kategori_9box' => null,
            'bidang_tugas' => 'UMU',
            'rm_level' => 'RM-1',
        ]);
        $eval2025NoCli = Evaluation::create([
            'employee_nik' => $karpimNoCli->nik,
            'tahun' => 2025,
            'sistem_kinerja' => 'APMS',
            'skor_smkbk_9box' => 92.0, // Tidak ada CLI 2024 (hanya ada 2023) -> tetap N/A pada 2025 & 2026
            'skor_cli_9box' => null,
            'kategori_9box' => null,
            'bidang_tugas' => 'TAN',
            'rm_level' => 'RM-2',
        ]);

        // 9-Box 2023 -> 2023 x 2023
        $overview2023 = $this->service->talentOverview(2023);
        $this->assertSame(2023, $overview2023['basis']['perf_source_year']);
        $this->assertFalse($overview2023['basis']['perf_is_carry_forward']);
        $this->assertSame([2023], $overview2023['basis']['cli_source_years']);
        $this->assertSame(0, $overview2023['basis']['cli_carry_forward_count']);

        // 9-Box 2024 -> 2024 x 2024
        $overview2024 = $this->service->talentOverview(2024);
        $this->assertSame(2024, $overview2024['basis']['perf_source_year']);
        $this->assertFalse($overview2024['basis']['perf_is_carry_forward']);
        $this->assertSame([2024], $overview2024['basis']['cli_source_years']);

        // 9-Box 2025 -> Kinerja 2025 x CLI 2024 (carry-forward), karyawan tanpa CLI tetap N/A
        $overview2025 = $this->service->talentOverview(2025);
        $this->assertSame(2025, $overview2025['basis']['perf_source_year']);
        $this->assertFalse($overview2025['basis']['perf_is_carry_forward']);
        $this->assertSame([2024], $overview2025['basis']['cli_source_years']);
        $this->assertSame(1, $overview2025['basis']['cli_carry_forward_count']);
        $this->assertSame(1, $overview2025['kpi']['categorized_count']);
        $this->assertSame(1, $overview2025['kpi']['na_count']);
        $this->assertSame(1, $overview2025['kpi']['talent_pool_count']);
        $this->assertEquals(90.0, $overview2025['kpi']['avg_cli']);

        // 9-Box 2026 (belum ada baris tahun 2026) -> Kinerja 2025 (carry-forward) x CLI 2024 (satu tahun referensi seragam)
        $overview2026 = $this->service->talentOverview(2026);
        $this->assertSame(2025, $overview2026['basis']['perf_source_year']);
        $this->assertTrue($overview2026['basis']['perf_is_carry_forward']);
        $this->assertSame(2024, $overview2026['basis']['cli_source_year']);
        $this->assertTrue($overview2026['basis']['cli_is_carry_forward']);
        $this->assertSame([2024], $overview2026['basis']['cli_source_years']);
        $this->assertSame(1, $overview2026['kpi']['categorized_count']);
        $this->assertSame(1, $overview2026['kpi']['na_count']);

        // Data mentah 2025 di DB tetap utuh (tidak pernah diduplikasi)
        $this->assertNull($eval2025WithCli->fresh()->skor_cli_9box);

        // Drilldown helper mengembalikan ID yang persis sama
        $match2025 = $this->service->matchingEvaluationIdsForBox(2025, 'I');
        $this->assertSame(2025, $match2025['perf_source_year']);
        $this->assertSame([$eval2025WithCli->id], $match2025['ids']);

        $match2026Na = $this->service->matchingEvaluationIdsForBox(2026, 'NA');
        $this->assertSame(2025, $match2026Na['perf_source_year']);
        $this->assertSame([$eval2025NoCli->id], $match2026Na['ids']);
    }

    public function test_assessment_compliance_summary_tracks_validity_buckets_and_masks_nik(): void
    {
        $activeEmp = Employee::factory()->create([
            'nik' => '13004837',
            'level' => Employee::LEVEL_KARPIM,
            'rm_level' => 'RM-1',
            'jabatan' => 'Kepala Bagian Sumber Daya Manusia',
            'unit_kerja' => 'Bagian Sumber Daya Manusia',
        ]);
        $soonEmp = Employee::factory()->create([
            'nik' => '13004838',
            'level' => Employee::LEVEL_KARPIM,
            'rm_level' => 'RM-2',
            'jabatan' => 'Asisten Kepala Tanaman',
            'unit_kerja' => 'Kebun Parindu',
        ]);
        $expiredEmp = Employee::factory()->create([
            'nik' => '13004839',
            'level' => Employee::LEVEL_KARPIM,
            'rm_level' => 'RM-3',
            'jabatan' => 'Asisten Afdeling I',
            'unit_kerja' => 'Kebun Parindu',
        ]);
        $neverEmp = Employee::factory()->create([
            'nik' => '13004840',
            'level' => Employee::LEVEL_KARPIM,
            'rm_level' => 'RM-3',
            'jabatan' => 'Asisten Akuntansi',
            'unit_kerja' => 'Bagian Akuntansi & Keuangan',
        ]);
        // Karpel tidak masuk lingkup kepatuhan Karpim
        Employee::factory()->create(['level' => Employee::LEVEL_KARPEL, 'rm_level' => 'RM-5']);

        EmployeeAssessment::create([
            'employee_nik' => $activeEmp->nik,
            'tanggal_pelaksanaan' => now()->subMonths(6)->toDateString(),
            'expired_at' => now()->addYears(2)->toDateString(),
            'skor' => 4.25,
            'kategori_hasil' => 'Disarankan',
        ]);
        EmployeeAssessment::create([
            'employee_nik' => $soonEmp->nik,
            'tanggal_pelaksanaan' => now()->subMonths(33)->toDateString(),
            'expired_at' => now()->addMonths(3)->toDateString(),
            'skor' => 3.70,
            'kategori_hasil' => 'Disarankan Dengan Pengembangan',
        ]);
        EmployeeAssessment::create([
            'employee_nik' => $expiredEmp->nik,
            'tanggal_pelaksanaan' => now()->subYears(4)->toDateString(),
            'expired_at' => now()->subYear()->toDateString(),
            'skor' => 3.00,
            'kategori_hasil' => 'Masih Dapat Disarankan',
        ]);

        $res = $this->service->assessmentComplianceSummary();
        $summary = $res['summary'];

        $this->assertSame(4, $summary['total_karpim']);
        $this->assertSame(1, $summary['active']);
        $this->assertSame(1, $summary['expiring_soon']);
        $this->assertSame(1, $summary['expired']);
        $this->assertSame(1, $summary['never']);
        $this->assertSame(50.0, $summary['compliant_rate']);

        $neverRow = $res['rows']->firstWhere('nik', $neverEmp->nik);
        $this->assertSame('*****840', $neverRow['masked_nik']);
        $this->assertSame('never', $neverRow['status']);
        $this->assertSame('Belum Asesmen', $neverRow['badge']['label']);
        $this->assertSame('KEU', $neverRow['bidang']);

        // Filter hanya yang belum asesmen
        $filtered = $this->service->assessmentComplianceSummary(null, null, 'never');
        $this->assertCount(1, $filtered['rows']);
        $this->assertSame($neverEmp->nik, $filtered['rows']->first()['nik']);
    }
}
