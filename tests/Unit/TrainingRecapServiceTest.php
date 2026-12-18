<?php

namespace Tests\Unit;

use App\Models\Employee;
use App\Models\Training;
use App\Services\TrainingRecapService;
use App\Services\TrainingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * SUT: App\Services\TrainingRecapService (KPI tahunan, alokasi biaya LPP/Non-LPP, model 70-20-10, dan kepatuhan PLDP).
 */
class TrainingRecapServiceTest extends TestCase
{
    use RefreshDatabase;

    private TrainingRecapService $recap;

    private TrainingService $trainingService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->recap = app(TrainingRecapService::class);
        $this->trainingService = app(TrainingService::class);
    }

    public function test_annual_overview_computes_kpis_cost_allocation_lpp_non_lpp_and_70_20_10_using_active_headcount(): void
    {
        $rm2 = Employee::factory()->create(['level' => 'Karpim', 'rm_level' => 'RM-2', 'jabatan' => 'Asisten Kepala Tanaman']);
        $rm3 = Employee::factory()->create(['level' => 'Karpim', 'rm_level' => 'RM-3', 'jabatan' => 'Asisten Personalia Kebun']);
        $karpel = Employee::factory()->create(['level' => 'Karpel', 'rm_level' => 'RM-5', 'jabatan' => 'Operator PKS']);
        // Karyawan berhenti tidak dihitung ke headcount aktif
        Employee::factory()->create(['tanggal_berhenti' => '2026-01-15', 'alasan_berhenti' => 'Pensiun']);

        // Program 1: Januari, LPP, Hard Competency, 10 - Offline Learning, 2 hari x 8 jam = 16 JPL/org x 2 org = 32 MH
        $t1 = Training::create([
            'judul' => 'Sertifikasi Auditor ISPO',
            'jenis' => 'Hard Competency',
            'metode' => 'Offline',
            'kategori_pembelajaran' => '10 - Offline Learning',
            'pembebanan' => 'LPP',
            'klasifikasi_sertifikasi' => 'Sertifikasi RSPO/ISPO',
            'tanggal_mulai' => '2026-01-10',
            'tanggal_akhir' => '2026-01-11',
            'biaya_pelatihan' => 10000000,
            'biaya_tiket_peserta' => 2000000,
            'penyelenggara' => 'PT LPP Agro Nusantara',
            'bidang_pelatihan' => 'TAN',
            'jam_belajar_per_hari' => 8,
            'jumlah_man_hours' => 0,
        ]);
        $t1->employees()->attach($rm2->nik, ['sertifikat' => 'sertifikat/a.pdf', 'rm_level' => 'RM-2']);
        $t1->employees()->attach($karpel->nik, ['rm_level' => 'RM-5']);
        $this->trainingService->recalculateManHours($t1);

        // Program 2: Februari, NON LPP, Soft Competency, 20 - Coaching, 1 hari efektif x 4 jam = 4 MH
        $t2 = Training::create([
            'judul' => 'Coaching Periode Februari 2026',
            'jenis' => 'Soft Competency',
            'metode' => 'Online',
            'kategori_pembelajaran' => '20 - Coaching',
            'pembebanan' => 'NON LPP',
            'tanggal_mulai' => '2026-02-01',
            'tanggal_akhir' => '2026-02-28',
            'jumlah_hari' => 1,
            'biaya_pelatihan' => 500000,
            'biaya_tiket_peserta' => 0,
            'penyelenggara' => 'PTPN IV',
            'bidang_pelatihan' => 'UMU',
            'jam_belajar_per_hari' => 4,
            'jumlah_man_hours' => 0,
        ]);
        $t2->employees()->attach($rm3->nik, ['rm_level' => 'RM-3']);
        $this->trainingService->recalculateManHours($t2);

        $overview = $this->recap->annualOverview(2026);
        $kpi = $overview['kpi'];

        $this->assertSame(2, $kpi['total_programs']);
        $this->assertSame(3, $kpi['total_participations']);
        $this->assertSame(3, $kpi['unique_participants']);
        $this->assertSame(36, $kpi['total_man_hours']);
        $this->assertSame(3, $kpi['active_headcount']);
        $this->assertSame(2, $kpi['karpim_count']);
        $this->assertSame(1, $kpi['karpel_count']);
        $this->assertSame(12.0, $kpi['avg_jpl_per_employee']);
        $this->assertSame(12500000, $kpi['total_investasi']);
        $this->assertSame(33.3, $kpi['certification_rate']);

        // Cek alokasi biaya bulan Januari (idx 0) & Februari (idx 1)
        $jan = $overview['monthly'][0];
        $feb = $overview['monthly'][1];
        $this->assertSame(12000000, $jan['biaya_lpp']);
        $this->assertSame(0, $jan['biaya_non_lpp']);
        $this->assertSame(12000000, $jan['biaya_sertifikasi_rspo_ispo']);
        $this->assertSame(500000, $feb['biaya_non_lpp']);

        // Cek model 70-20-10
        $this->assertSame(32, $overview['by_learning_model']['10']['man_hours']);
        $this->assertSame(4, $overview['by_learning_model']['20']['man_hours']);
    }

    public function test_pldp_compliance_summary_tracks_rm_tiers_askep_and_masks_nik(): void
    {
        $manajer = Employee::factory()->create(['nik' => '13004837', 'level' => 'Karpim', 'rm_level' => 'RM-1', 'jabatan' => 'Kepala Bagian']);
        $askepDone = Employee::factory()->create(['nik' => '13004838', 'level' => 'Karpim', 'rm_level' => 'RM-2', 'jabatan' => 'Asisten Kepala Tanaman']);
        $asistenPending = Employee::factory()->create(['nik' => '13004839', 'level' => 'Karpim', 'rm_level' => 'RM-3', 'jabatan' => 'Asisten Afdeling I']);

        $pldp1 = Training::create([
            'judul' => 'Plantation Leadership Development Program (PLDP) I',
            'jenis' => 'Soft Competency',
            'metode' => 'Offline',
            'klasifikasi_sertifikasi' => 'PLDP 1',
            'tanggal_mulai' => '2024-06-01',
            'tanggal_akhir' => '2024-06-14',
            'biaya_pelatihan' => 0,
            'biaya_tiket_peserta' => 0,
            'penyelenggara' => 'LPP',
            'bidang_pelatihan' => 'UMU',
            'jam_belajar_per_hari' => 8,
        ]);
        $pldp1->employees()->attach($manajer->nik);

        $askepCert = Training::create([
            'judul' => 'Sertifikasi Kompetensi Asisten Kepala Batch I',
            'jenis' => 'Hard Competency',
            'metode' => 'Offline',
            'klasifikasi_sertifikasi' => 'Sertifikasi Askep',
            'tanggal_mulai' => '2026-04-23',
            'tanggal_akhir' => '2026-04-25',
            'biaya_pelatihan' => 7000000,
            'biaya_tiket_peserta' => 5000000,
            'penyelenggara' => 'LPP',
            'bidang_pelatihan' => 'TAN',
            'jam_belajar_per_hari' => 8,
        ]);
        $askepCert->employees()->attach($askepDone->nik);

        $all = $this->recap->pldpComplianceSummary();
        $this->assertSame(3, $all['summary']['total_karpim']);
        $this->assertSame(1, $all['summary']['plp_tiers']['PLDP 1']['completed']);
        $this->assertSame(100.0, $all['summary']['plp_tiers']['PLDP 1']['rate']);
        $this->assertSame(1, $all['summary']['plp_tiers']['Sertifikasi Askep']['completed']);
        $this->assertSame(1, $all['summary']['plp_tiers']['PLDP 3']['pending']);

        $manajerRow = $all['rows']->firstWhere('nik', $manajer->nik);
        $this->assertTrue($manajerRow['is_compliant']);
        $this->assertSame(2024, $manajerRow['pldp_1_year']);
        $this->assertNotSame($manajer->nik, $manajerRow['masked_nik']);

        $belum = $this->recap->pldpComplianceSummary(null, null, 'belum');
        $this->assertSame(2, $belum['rows']->count());
        $this->assertTrue($belum['rows']->contains('nik', $asistenPending->nik));
        $this->assertTrue($belum['rows']->contains('nik', $askepDone->nik));
    }
}
