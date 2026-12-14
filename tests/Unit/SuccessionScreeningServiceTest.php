<?php

namespace Tests\Unit;

use App\Models\Employee;
use App\Models\EmployeeAssessment;
use App\Models\Evaluation;
use App\Models\JobHistory;
use App\Models\Position;
use App\Services\Succession\SuccessionPolicy;
use App\Services\Succession\SuccessionScreeningService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * SUT: App\Services\Succession\SuccessionScreeningService & SuccessionPolicy
 * (seleksi 8 kriteria wajib dan prioritas Experience kandidat suksesor BOD-1 / RM-1).
 */
class SuccessionScreeningServiceTest extends TestCase
{
    use RefreshDatabase;

    private SuccessionScreeningService $service;

    private Carbon $cutoff;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(SuccessionScreeningService::class);
        $this->cutoff = Carbon::create(2026, 12, 8)->startOfDay();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeQualifiedCandidate(array $overrides = []): Employee
    {
        $emp = Employee::factory()->create(array_merge([
            'level' => Employee::LEVEL_KARPIM,
            'rm_level' => 'RM-1',
            'jabatan' => 'Manajer Kebun',
            'unit_kerja' => 'Kebun Parindu',
            'golongan' => 'IVA/02',
            'status_penugasan' => Employee::STATUS_DEFINITIF,
            'pendidikan_terakhir' => 'D4 / S1',
            'tanggal_dalam_jabatan' => '2025-01-01',
            'tanggal_lahir' => '1978-05-10',
            'tanggal_pensiun' => '2034-06-01',
            'tanggal_berakhir_sanksi' => null,
        ], $overrides));

        $this->seedPassingEvaluations($emp->nik);
        $this->seedPassingAssessment($emp->nik);

        return $emp;
    }

    private function seedPassingEvaluations(string $nik): void
    {
        $rows = [
            2023 => ['rating' => 'On Target', 'box' => 'High Potential'],
            2024 => ['rating' => 'Above Target', 'box' => 'Promotable 1'],
            2025 => ['rating' => 'Outstanding', 'box' => 'High Potential'],
        ];

        foreach ($rows as $tahun => $meta) {
            Evaluation::create([
                'employee_nik' => $nik,
                'tahun' => $tahun,
                'sistem_kinerja' => $tahun >= 2025 ? 'APMS' : 'SMKBK',
                'skor_smkbk_9box' => 98.0,
                'performance_rating' => $meta['rating'],
                'skor_cli_9box' => 88.0,
                'kategori_9box' => $meta['box'],
            ]);
        }
    }

    private function seedPassingAssessment(string $nik, string $kategori = 'Disarankan', ?string $date = null): void
    {
        EmployeeAssessment::create([
            'employee_nik' => $nik,
            'tanggal_pelaksanaan' => $date ?? '2025-11-15',
            'expired_at' => '2028-11-15',
            'skor' => 4.25,
            'kategori_hasil' => $kategori,
            'lembaga_asesmen' => 'Assessment Center Holding Perkebunan',
        ]);
    }

    public function test_lateral_rm1_candidate_meeting_all_criteria_is_qualified_and_excludes_rm3_or_retired(): void
    {
        $qualified = $this->makeQualifiedCandidate(['nama' => 'ANDI SUKSESOR']);

        // RM-3 dan karyawan sudah berhenti tidak masuk daftar kandidat suksesor
        Employee::factory()->create([
            'level' => Employee::LEVEL_KARPIM,
            'rm_level' => 'RM-3',
            'jabatan' => 'Asisten Afdeling',
        ]);
        Employee::factory()->create([
            'level' => Employee::LEVEL_KARPIM,
            'rm_level' => 'RM-1',
            'jabatan' => 'Manajer Kebun',
            'tanggal_berhenti' => '2026-06-01',
            'alasan_berhenti' => 'Pensiun',
        ]);

        $result = $this->service->screen($this->cutoff);

        $this->assertSame(1, $result['kpi']['total_candidates']);
        $this->assertSame(1, $result['kpi']['qualified_count']);
        $this->assertSame(1, $result['kpi']['lateral_qualified']);
        $this->assertSame(0, $result['kpi']['vertical_qualified']);
        $this->assertCount(1, $result['candidates']);

        $row = $result['candidates'][0];
        $this->assertSame($qualified->nik, $row['nik']);
        $this->assertSame(SuccessionPolicy::OVERALL_QUALIFIED, $row['overall_status']);
        $this->assertSame(8, $row['passed_count']);
        $this->assertSame(SuccessionPolicy::MOVEMENT_LATERAL, $row['movement']);
    }

    public function test_vertical_rm2_cumulative_tenure_aggregates_multiple_histories_without_double_counting(): void
    {
        // RM-2 dengan masa jabatan saat ini < 2 tahun (sejak 2026-01-01), tetapi memiliki riwayat RM-2 sebelumnya 2024-06-01..2025-12-31
        // Total kumulatif = 2024-06-01 s.d. 2026-12-08 (> 2.5 tahun) -> LULUS
        $passingRm2 = $this->makeQualifiedCandidate([
            'nama' => 'BUDI VERTICAL LULUS',
            'rm_level' => 'RM-2',
            'jabatan' => 'Asisten Kepala Tanaman',
            'golongan' => 'IIID/04',
            'tanggal_dalam_jabatan' => '2026-01-01',
        ]);
        JobHistory::where('employee_nik', $passingRm2->nik)->forceDelete();
        JobHistory::create([
            'employee_nik' => $passingRm2->nik,
            'jabatan' => 'Asisten Kepala Tanaman',
            'unit_kerja' => 'Kebun Gunung Emas',
            'status_penugasan' => Employee::STATUS_DEFINITIF,
            'tmt_awal' => '2024-06-01',
            'tmt_akhir' => '2025-12-31',
            'jenis_mutasi' => 'MUTASI_UNIT',
            'sumber' => JobHistory::SUMBER_MUTASI,
            'is_applied' => true,
        ]);
        JobHistory::create([
            'employee_nik' => $passingRm2->nik,
            'jabatan' => 'Asisten Kepala Tanaman',
            'unit_kerja' => 'Kebun Parindu',
            'status_penugasan' => Employee::STATUS_DEFINITIF,
            'tmt_awal' => '2026-01-01',
            'tmt_akhir' => null,
            'jenis_mutasi' => 'MUTASI_UNIT',
            'sumber' => JobHistory::SUMBER_MUTASI,
            'is_applied' => true,
        ]);

        // RM-2 dengan riwayat RM-3 sebelumnya terbukti total kumulatif RM-2 < 2 tahun (mulai 2025-06-01) -> GAGAL (fail)
        $failingRm2 = $this->makeQualifiedCandidate([
            'nama' => 'CICI VERTICAL KURANG',
            'rm_level' => 'RM-2',
            'jabatan' => 'Kepala Sub Bagian SDM',
            'golongan' => 'IIIC/02',
            'tmt_bekerja' => '2021-01-01',
            'tanggal_diangkat_staf' => '2021-01-01',
            'tanggal_dalam_jabatan' => '2025-06-01',
        ]);
        JobHistory::create([
            'employee_nik' => $failingRm2->nik,
            'jabatan' => 'Asisten SDM',
            'unit_kerja' => 'Bagian Sumber Daya Manusia',
            'status_penugasan' => Employee::STATUS_DEFINITIF,
            'tmt_awal' => '2021-01-01',
            'tmt_akhir' => '2025-05-31',
            'jenis_perubahan_terdeteksi' => 'PENEMPATAN_AWAL',
            'sumber' => JobHistory::SUMBER_BEZETTING,
            'is_applied' => true,
        ]);

        // RM-2 yang hanya memiliki 1 baris data_awal sejak 2025-03-10 padahal diangkat staf sejak 2012 -> Data Belum Lengkap (bukan Fail)
        $incompleteHistoryRm2 = $this->makeQualifiedCandidate([
            'nama' => 'DJOKO RIWAYAT BELUM LENGKAP',
            'rm_level' => 'RM-2',
            'jabatan' => 'Kepala Sub Bagian Pengembangan SDM & Talenta',
            'golongan' => 'IIID/00',
            'tmt_bekerja' => '2012-06-01',
            'tanggal_diangkat_staf' => '2012-06-01',
            'tanggal_dalam_jabatan' => '2025-03-10',
        ]);

        $result = $this->service->screen($this->cutoff);
        $byNik = collect($result['candidates'])->keyBy('nik');

        $this->assertSame(SuccessionPolicy::OVERALL_QUALIFIED, $byNik[$passingRm2->nik]['overall_status']);
        $this->assertSame(SuccessionPolicy::STATUS_PASS, $byNik[$passingRm2->nik]['criteria']['pengalaman_level']['status']);
        $this->assertSame(SuccessionPolicy::MOVEMENT_VERTICAL, $byNik[$passingRm2->nik]['movement']);

        $this->assertSame(SuccessionPolicy::OVERALL_NOT_QUALIFIED, $byNik[$failingRm2->nik]['overall_status']);
        $this->assertSame(SuccessionPolicy::STATUS_FAIL, $byNik[$failingRm2->nik]['criteria']['pengalaman_level']['status']);

        $this->assertSame(SuccessionPolicy::OVERALL_DATA_GAP, $byNik[$incompleteHistoryRm2->nik]['overall_status']);
        $this->assertSame(SuccessionPolicy::STATUS_DATA_GAP, $byNik[$incompleteHistoryRm2->nik]['criteria']['pengalaman_level']['status']);
        $this->assertTrue($byNik[$incompleteHistoryRm2->nik]['criteria']['pengalaman_level']['details']['history_incomplete']);
    }

    public function test_rm1_tenure_education_and_remaining_service_rules(): void
    {
        // RM-1 menjabat < 1 tahun -> gagal pengalaman_level
        $shortRm1 = $this->makeQualifiedCandidate([
            'nama' => 'DEDI BARU RM1',
            'tanggal_dalam_jabatan' => '2026-03-01',
        ]);

        // Pendidikan D3 -> gagal pendidikan
        $d3Candidate = $this->makeQualifiedCandidate([
            'nama' => 'EKO DIPLOMA',
            'pendidikan_terakhir' => 'D3',
        ]);

        // Sisa masa dinas < 3 tahun dari 2026-12-08 (pensiun 2029-05-01) -> gagal sisa_masa_dinas
        $nearRetire = $this->makeQualifiedCandidate([
            'nama' => 'FAJAR DEKAT PENSIUN',
            'tanggal_lahir' => '1973-04-12',
            'tanggal_pensiun' => '2029-05-01',
        ]);

        // S2 & sisa dinas tepat >= 3 tahun (2029-12-08) -> lulus
        $exactMatch = $this->makeQualifiedCandidate([
            'nama' => 'GITA TEPAT 3 TAHUN',
            'pendidikan_terakhir' => 'S2',
            'tanggal_lahir' => '1973-12-01',
            'tanggal_pensiun' => '2029-12-08',
        ]);

        $result = $this->service->screen($this->cutoff);
        $byNik = collect($result['candidates'])->keyBy('nik');

        $this->assertSame(SuccessionPolicy::STATUS_FAIL, $byNik[$shortRm1->nik]['criteria']['pengalaman_level']['status']);
        $this->assertSame(SuccessionPolicy::STATUS_FAIL, $byNik[$d3Candidate->nik]['criteria']['pendidikan']['status']);
        $this->assertSame(SuccessionPolicy::STATUS_FAIL, $byNik[$nearRetire->nik]['criteria']['sisa_masa_dinas']['status']);
        $this->assertSame(SuccessionPolicy::OVERALL_QUALIFIED, $byNik[$exactMatch->nik]['overall_status']);
    }

    public function test_performance_9box_assessment_and_discipline_rules(): void
    {
        // 1. Kinerja 1 periode Below Target -> fail
        $badPerf = $this->makeQualifiedCandidate(['nama' => 'HADI KINERJA KURANG']);
        Evaluation::where('employee_nik', $badPerf->nik)->where('tahun', 2024)->update(['performance_rating' => 'Below Target']);

        // 2. 9-box 3 tahun terakhir (2023–2025): 3x High Potential -> pass; 2x HP + 1x Promotable -> pass; 1x HP + 2x Promotable -> fail
        $allHighPot = $this->makeQualifiedCandidate(['nama' => 'IKA 3X HIGHPOT']);
        Evaluation::where('employee_nik', $allHighPot->nik)->where('tahun', 2024)->update(['kategori_9box' => 'High Potential']);

        $lowHighPot = $this->makeQualifiedCandidate(['nama' => 'JOKO 1X HIGHPOT']);
        Evaluation::where('employee_nik', $lowHighPot->nik)->where('tahun', 2025)->update(['kategori_9box' => 'Promotable 2']);

        // 2b. Kategori 9-box 2023 kosong (tinggal 2024 Promotable + 2025 HP = 1x HP + 1 missing >= 2) -> data_gap
        //     Sedangkan 2024 kosong + 2025 Promotable (2023 HP + 2024 null + 2025 Promotable = 1x HP + 1 missing) -> data_gap
        $missingOldBox = $this->makeQualifiedCandidate(['nama' => 'RINA BOX 2023 KOSONG']);
        Evaluation::where('employee_nik', $missingOldBox->nik)->where('tahun', 2023)->update(['kategori_9box' => null, 'skor_smkbk_9box' => null]);

        $missingRecentBox = $this->makeQualifiedCandidate(['nama' => 'SARI BOX 2024 KOSONG']);
        Evaluation::where('employee_nik', $missingRecentBox->nik)->where('tahun', 2024)->update(['kategori_9box' => null, 'skor_smkbk_9box' => null]);

        // 3. Evaluasi 2023 hilang -> kinerja data_gap (kecuali sudah gagal matematis)
        $missingEval = $this->makeQualifiedCandidate(['nama' => 'KIKI DATA KURANG']);
        Evaluation::where('employee_nik', $missingEval->nik)->where('tahun', 2023)->delete();

        // 4. Asesmen > 2 tahun lalu -> data_gap; kategori Tidak Disarankan dalam 2 tahun -> fail
        $staleAssess = $this->makeQualifiedCandidate(['nama' => 'LINA ASESMEN LAMA']);
        EmployeeAssessment::where('employee_nik', $staleAssess->nik)->update(['tanggal_pelaksanaan' => '2024-12-01']);

        $failedAssess = $this->makeQualifiedCandidate(['nama' => 'MIRA ASESMEN GAGAL']);
        EmployeeAssessment::where('employee_nik', $failedAssess->nik)->update(['kategori_hasil' => 'Tidak Disarankan']);

        // 5. Sedang menjalani sanksi disiplin -> fail; sanksi sudah lewat -> pass
        $activeSanction = $this->makeQualifiedCandidate([
            'nama' => 'NANDA SANKSI AKTIF',
            'tanggal_berakhir_sanksi' => '2027-01-15',
        ]);
        $expiredSanction = $this->makeQualifiedCandidate([
            'nama' => 'OKTA SANKSI SELESAI',
            'tanggal_berakhir_sanksi' => '2026-06-01',
        ]);

        // 6. Asesmen 'Qualified' dan 'Disarankan Dengan Pertimbangan' -> pass
        $qualifiedAssess = $this->makeQualifiedCandidate(['nama' => 'PUTRA QUALIFIED']);
        EmployeeAssessment::where('employee_nik', $qualifiedAssess->nik)->update(['kategori_hasil' => 'Qualified']);

        $consideredAssess = $this->makeQualifiedCandidate(['nama' => 'QORI PERTIMBANGAN']);
        EmployeeAssessment::where('employee_nik', $consideredAssess->nik)->update(['kategori_hasil' => 'Disarankan Dengan Pertimbangan']);

        $result = $this->service->screen($this->cutoff);
        $byNik = collect($result['candidates'])->keyBy('nik');

        $this->assertSame(SuccessionPolicy::STATUS_FAIL, $byNik[$badPerf->nik]['criteria']['kinerja']['status']);
        $this->assertSame(SuccessionPolicy::STATUS_PASS, $byNik[$allHighPot->nik]['criteria']['posisi_9box']['status']);
        $this->assertSame(SuccessionPolicy::STATUS_FAIL, $byNik[$lowHighPot->nik]['criteria']['posisi_9box']['status']);
        $this->assertSame(SuccessionPolicy::STATUS_DATA_GAP, $byNik[$missingOldBox->nik]['criteria']['posisi_9box']['status']);
        $this->assertSame(SuccessionPolicy::STATUS_DATA_GAP, $byNik[$missingRecentBox->nik]['criteria']['posisi_9box']['status']);
        $this->assertSame(SuccessionPolicy::OVERALL_DATA_GAP, $byNik[$missingEval->nik]['overall_status']);
        $this->assertSame(SuccessionPolicy::STATUS_DATA_GAP, $byNik[$staleAssess->nik]['criteria']['hasil_asesmen']['status']);
        $this->assertSame(SuccessionPolicy::STATUS_FAIL, $byNik[$failedAssess->nik]['criteria']['hasil_asesmen']['status']);
        $this->assertSame(SuccessionPolicy::STATUS_FAIL, $byNik[$activeSanction->nik]['criteria']['disiplin']['status']);
        $this->assertSame(SuccessionPolicy::STATUS_PASS, $byNik[$expiredSanction->nik]['criteria']['disiplin']['status']);
        $this->assertSame(SuccessionPolicy::OVERALL_QUALIFIED, $byNik[$qualifiedAssess->nik]['overall_status']);
        $this->assertSame(SuccessionPolicy::OVERALL_QUALIFIED, $byNik[$consideredAssess->nik]['overall_status']);
    }

    public function test_experience_criterion_prioritizes_matching_bidang_without_disqualifying_others(): void
    {
        Position::create(['nama' => 'Manajer Kebun', 'rm_level' => 'RM-1', 'level' => 'Karpim', 'bidang' => 'TAN', 'is_active' => true]);
        Position::create(['nama' => 'Manajer PKS', 'rm_level' => 'RM-1', 'level' => 'Karpim', 'bidang' => 'TEK', 'is_active' => true]);

        // Kandidat A: saat ini di TEK dan belum pernah di TAN -> tetap qualified, tidak matched TAN
        $tekOnly = $this->makeQualifiedCandidate([
            'nama' => 'AARON TEKNIK SAJA',
            'jabatan' => 'Manajer PKS',
            'unit_kerja' => 'PKS Parindu',
        ]);

        // Kandidat B: saat ini di TEK, tetapi punya riwayat kerja TAN sebelumnya -> qualified & matched TAN (prioritas lebih tinggi)
        $hasTanJourney = $this->makeQualifiedCandidate([
            'nama' => 'ZAKI PENGALAMAN TANAMAN',
            'jabatan' => 'Manajer PKS',
            'unit_kerja' => 'PKS Samuntai',
        ]);
        JobHistory::create([
            'employee_nik' => $hasTanJourney->nik,
            'jabatan' => 'Asisten Kepala Tanaman',
            'unit_kerja' => 'Kebun Gunung Emas',
            'status_penugasan' => Employee::STATUS_DEFINITIF,
            'tmt_awal' => '2021-01-01',
            'tmt_akhir' => '2024-12-31',
            'jenis_mutasi' => 'MUTASI_UNIT',
            'sumber' => JobHistory::SUMBER_MUTASI,
            'is_applied' => true,
        ]);

        $result = $this->service->screen($this->cutoff, targetBidang: 'TAN');

        $this->assertCount(2, $result['candidates']);
        // Kedua kandidat sama-sama qualified, tetapi ZAKI (punya journey TAN) diprioritaskan di atas AARON
        $this->assertSame($hasTanJourney->nik, $result['candidates'][0]['nik']);
        $this->assertTrue($result['candidates'][0]['experience']['matched']);

        $this->assertSame($tekOnly->nik, $result['candidates'][1]['nik']);
        $this->assertFalse($result['candidates'][1]['experience']['matched']);
        $this->assertSame(SuccessionPolicy::OVERALL_QUALIFIED, $result['candidates'][1]['overall_status']);

        // Filter Bidang Fungsional menyaring ketat kandidat berdasarkan bidang saat ini
        $filteredTek = $this->service->screen($this->cutoff, targetBidang: 'TAN', bidang: 'TEK');
        $this->assertCount(2, $filteredTek['candidates']);

        $filteredTan = $this->service->screen($this->cutoff, bidang: 'TAN');
        $this->assertCount(0, $filteredTan['candidates']);
    }

    public function test_find_candidate_evaluates_single_eligible_employee_and_rejects_rm3_or_unknown(): void
    {
        $qualified = $this->makeQualifiedCandidate(['nama' => 'CANDIDATE TUNGGAL']);
        $rm3 = Employee::factory()->create([
            'level' => Employee::LEVEL_KARPIM,
            'rm_level' => 'RM-3',
            'jabatan' => 'Asisten Afdeling',
        ]);

        $found = $this->service->findCandidate($qualified->nik, $this->cutoff, 'TAN');

        $this->assertNotNull($found);
        $this->assertSame($qualified->nik, $found['nik']);
        $this->assertSame(SuccessionPolicy::OVERALL_QUALIFIED, $found['overall_status']);
        $this->assertNull($this->service->findCandidate($rm3->nik, $this->cutoff));
        $this->assertNull($this->service->findCandidate('99999999', $this->cutoff));
    }

    public function test_best_fit_ranking_orders_by_passed_count_prefers_data_gap_over_fail_and_demotes_sanctioned(): void
    {
        // 1. Bersih, lulus 7/8 (1 gagal pendidikan) -> peringkat #1
        $cleanSeven = $this->makeQualifiedCandidate([
            'nama' => 'ZAINAL 7 DARI 8',
            'pendidikan_terakhir' => 'D3',
        ]);

        // 2. Bersih, lulus 6/8 dengan 2 data_gap (0 gagal; hapus 2024 agar kinerja & 9-box sama-sama data_gap) -> peringkat #2
        $cleanSixGap = $this->makeQualifiedCandidate(['nama' => 'YUSUF 6 DARI 8 GAP']);
        Evaluation::where('employee_nik', $cleanSixGap->nik)->where('tahun', 2024)->delete();

        // 3. Bersih, lulus 6/8 dengan 2 fail -> peringkat #3
        $cleanSixFail = $this->makeQualifiedCandidate([
            'nama' => 'XAVIER 6 DARI 8 FAIL',
            'pendidikan_terakhir' => 'D3',
        ]);
        Evaluation::where('employee_nik', $cleanSixFail->nik)->where('tahun', 2024)->update(['performance_rating' => 'Below Target']);

        // 4. Bersih, lulus 4/8 dengan data_gap -> peringkat #4 (tetap di bawah 7/8 dan 6/8)
        $cleanFourGap = Employee::factory()->create([
            'nama' => 'WAHYU 4 DARI 8 GAP',
            'level' => Employee::LEVEL_KARPIM,
            'rm_level' => 'RM-1',
            'jabatan' => 'Manajer Kebun',
            'unit_kerja' => 'Kebun Parindu',
            'pendidikan_terakhir' => 'D4 / S1',
            'tanggal_dalam_jabatan' => '2024-01-01',
            'tanggal_lahir' => '1978-05-10',
            'tanggal_pensiun' => '2034-06-01',
        ]);

        // 5. Terkena sanksi disiplin aktif (7/8) -> turun di bawah seluruh kandidat bebas sanksi
        $sanctionedSeven = $this->makeQualifiedCandidate([
            'nama' => 'AARON SANKSI 7 DARI 8',
            'tanggal_berakhir_sanksi' => '2027-06-01',
        ]);

        $result = $this->service->screen($this->cutoff);

        $this->assertSame(0, $result['kpi']['qualified_count']);
        $this->assertSame(7, $result['kpi']['best_fit_max_passed']);
        $this->assertSame(1, $result['kpi']['best_fit_top_count']);

        $orderedNiks = array_column($result['candidates'], 'nik');
        $this->assertSame([
            $cleanSeven->nik,
            $cleanSixGap->nik,
            $cleanSixFail->nik,
            $cleanFourGap->nik,
            $sanctionedSeven->nik,
        ], $orderedNiks);

        $this->assertSame([1, 2, 3, 4, 5], array_column($result['candidates'], 'rank'));
        $this->assertNotSame('Durasi belum tercatat', $result['candidates'][0]['experience']['current_duration_label']);
        $this->assertNotEmpty($result['candidates'][0]['experience']['journey_summary']);
    }

    public function test_nine_box_window_auto_anchors_to_latest_available_9box_year_and_supports_override(): void
    {
        $emp = Employee::factory()->create([
            'nama' => 'KANDIDAT 9BOX 3 TAHUN',
            'level' => Employee::LEVEL_KARPIM,
            'rm_level' => 'RM-1',
            'jabatan' => 'Manajer Kebun',
            'unit_kerja' => 'Kebun Parindu',
            'pendidikan_terakhir' => 'D4 / S1',
            'tanggal_dalam_jabatan' => '2024-01-01',
            'tanggal_lahir' => '1978-05-10',
            'tanggal_pensiun' => '2034-06-01',
        ]);
        $this->seedPassingAssessment($emp->nik);

        // 2022–2024 memiliki Kinerja + 9-Box lengkap (2022 HP, 2023 HP, 2024 Promotable)
        Evaluation::create([
            'employee_nik' => $emp->nik,
            'tahun' => 2022,
            'sistem_kinerja' => 'SMKBK',
            'skor_smkbk_9box' => 92.0,
            'performance_rating' => 'On Target',
            'skor_cli_9box' => 87.0,
            'kategori_9box' => 'High Potential',
        ]);
        Evaluation::create([
            'employee_nik' => $emp->nik,
            'tahun' => 2023,
            'sistem_kinerja' => 'SMKBK',
            'skor_smkbk_9box' => 95.0,
            'performance_rating' => 'On Target',
            'skor_cli_9box' => 86.0,
            'kategori_9box' => 'High Potential',
        ]);
        Evaluation::create([
            'employee_nik' => $emp->nik,
            'tahun' => 2024,
            'sistem_kinerja' => 'SMKBK',
            'skor_smkbk_9box' => 82.0,
            'performance_rating' => 'Above Target',
            'skor_cli_9box' => 88.0, // >85 sehingga 2025 (skor kinerja 102 x CLI 2024 88) otomatis menjadi High Potential
            'kategori_9box' => 'Promotable',
        ]);
        // 2025 memiliki skor kinerja APMS 102, kategori_9box & skor_cli_9box null -> dihitung otomatis memakai CLI 2024 (88.0) -> High Potential
        Evaluation::create([
            'employee_nik' => $emp->nik,
            'tahun' => 2025,
            'sistem_kinerja' => 'APMS',
            'skor_smkbk_9box' => 102.0,
            'performance_rating' => 'Outstanding',
            'skor_cli_9box' => null,
            'kategori_9box' => null,
        ]);

        // Otomatis berjangkar ke 2023–2025 (2023 HP, 2024 Promotable, 2025 HP hasil kalkulasi Kinerja 2025 x CLI 2024) -> Memenuhi 8/8!
        $autoResult = $this->service->screen($this->cutoff);
        $this->assertSame([2023, 2024, 2025], $autoResult['evaluation_years']);
        $this->assertSame([2023, 2024, 2025], $autoResult['nine_box_years']);
        $this->assertSame(2025, $autoResult['nine_box_end_year']);
        $this->assertSame(SuccessionPolicy::OVERALL_QUALIFIED, $autoResult['candidates'][0]['overall_status']);
        $this->assertSame(SuccessionPolicy::STATUS_PASS, $autoResult['candidates'][0]['criteria']['posisi_9box']['status']);
        $this->assertStringContainsString('2× High Potential, 1× Promotable', $autoResult['candidates'][0]['criteria']['posisi_9box']['summary']);

        // Override manual ke 2022–2024 -> tetap Memenuhi 8/8 (2022 HP, 2023 HP, 2024 Promotable)
        $overrideResult = $this->service->screen($this->cutoff, nineBoxEndYear: 2024);
        $this->assertSame([2022, 2023, 2024], $overrideResult['nine_box_years']);
        $this->assertSame(2024, $overrideResult['nine_box_end_year']);
        $this->assertSame(SuccessionPolicy::OVERALL_QUALIFIED, $overrideResult['candidates'][0]['overall_status']);
        $this->assertSame(SuccessionPolicy::STATUS_PASS, $overrideResult['candidates'][0]['criteria']['posisi_9box']['status']);
    }

    public function test_assessment_three_level_taxonomy_passes_up_to_level_2_rejects_level_3_and_prefers_level_1(): void
    {
        $level1 = EmployeeAssessment::categoriesUpToLevel(1);
        $level2 = array_values(array_diff(EmployeeAssessment::categoriesUpToLevel(2), $level1));
        $level3 = EmployeeAssessment::KATEGORI_LEVEL_MAP[3];

        $this->assertSame(['Disarankan', 'Qualified'], $level1);
        $this->assertCount(5, $level2);
        $this->assertCount(4, $level3);

        // Semua Level 1 & Level 2 lulus (dan Level 1 peringkatnya di atas Level 2 saat kondisi lain seri)
        $cLevel2 = $this->makeQualifiedCandidate(['nama' => 'ANDI LEVEL 2']);
        EmployeeAssessment::where('employee_nik', $cLevel2->nik)->update(['kategori_hasil' => 'Ready with Development to the Job Target']);

        $cLevel1 = $this->makeQualifiedCandidate(['nama' => 'ZAKI LEVEL 1']);
        EmployeeAssessment::where('employee_nik', $cLevel1->nik)->update(['kategori_hasil' => 'Qualified']);

        foreach ($level2 as $idx => $kat) {
            $emp = $this->makeQualifiedCandidate(['nama' => "L2 KANDIDAT {$idx}"]);
            EmployeeAssessment::where('employee_nik', $emp->nik)->update(['kategori_hasil' => $kat]);
        }

        foreach ($level3 as $idx => $kat) {
            $emp = $this->makeQualifiedCandidate(['nama' => "L3 KANDIDAT {$idx}"]);
            EmployeeAssessment::where('employee_nik', $emp->nik)->update(['kategori_hasil' => $kat]);
        }

        $result = $this->service->screen($this->cutoff);
        $byNik = collect($result['candidates'])->keyBy('nik');

        $this->assertSame(1, $byNik[$cLevel1->nik]['criteria']['hasil_asesmen']['details']['level']);
        $this->assertSame(2, $byNik[$cLevel2->nik]['criteria']['hasil_asesmen']['details']['level']);
        $this->assertLessThan($byNik[$cLevel2->nik]['rank'], $byNik[$cLevel1->nik]['rank']);

        foreach ($result['candidates'] as $row) {
            if (str_starts_with($row['nama'], 'L2 KANDIDAT')) {
                $this->assertSame(SuccessionPolicy::STATUS_PASS, $row['criteria']['hasil_asesmen']['status']);
                $this->assertSame(SuccessionPolicy::OVERALL_QUALIFIED, $row['overall_status']);
            }
            if (str_starts_with($row['nama'], 'L3 KANDIDAT')) {
                $this->assertSame(SuccessionPolicy::STATUS_FAIL, $row['criteria']['hasil_asesmen']['status']);
                $this->assertSame(3, $row['criteria']['hasil_asesmen']['details']['level']);
                $this->assertSame(SuccessionPolicy::OVERALL_NOT_QUALIFIED, $row['overall_status']);
            }
        }
    }

    public function test_latest_assessment_mode_evaluates_older_assessments_by_level_and_flags_missing(): void
    {
        $olderPass = $this->makeQualifiedCandidate(['nama' => 'HASNAN ASESMEN 2023 L2']);
        EmployeeAssessment::where('employee_nik', $olderPass->nik)->update([
            'tanggal_pelaksanaan' => '2023-05-10',
            'expired_at' => '2026-05-10',
            'kategori_hasil' => 'Disarankan Dengan Pertimbangan',
        ]);

        $olderFail = $this->makeQualifiedCandidate(['nama' => 'SUHARTONO ASESMEN 2023 L3']);
        EmployeeAssessment::where('employee_nik', $olderFail->nik)->update([
            'tanggal_pelaksanaan' => '2023-04-13',
            'expired_at' => '2026-04-13',
            'kategori_hasil' => 'Kurang Disarankan',
        ]);

        $neverAssessed = $this->makeQualifiedCandidate(['nama' => 'HARRY BELUM ASESMEN']);
        EmployeeAssessment::where('employee_nik', $neverAssessed->nik)->delete();

        // Mode resmi (strict_2y): ketiganya data_gap karena asesmen > 2 tahun / kosong
        $strict = $this->service->screen($this->cutoff, assessmentMode: SuccessionPolicy::ASSESSMENT_MODE_STRICT_2Y);
        $strictByNik = collect($strict['candidates'])->keyBy('nik');
        $this->assertSame(SuccessionPolicy::OVERALL_DATA_GAP, $strictByNik[$olderPass->nik]['overall_status']);
        $this->assertSame(SuccessionPolicy::OVERALL_DATA_GAP, $strictByNik[$olderFail->nik]['overall_status']);
        $this->assertSame(SuccessionPolicy::OVERALL_DATA_GAP, $strictByNik[$neverAssessed->nik]['overall_status']);

        // Mode transisi (latest): L2 2023 lulus 8/8, L3 2023 gagal (not_qualified), belum pernah asesmen tetap data_gap
        $latest = $this->service->screen($this->cutoff, assessmentMode: SuccessionPolicy::ASSESSMENT_MODE_LATEST);
        $latestByNik = collect($latest['candidates'])->keyBy('nik');
        $this->assertSame(SuccessionPolicy::ASSESSMENT_MODE_LATEST, $latest['assessment_mode']);
        $this->assertSame(SuccessionPolicy::OVERALL_QUALIFIED, $latestByNik[$olderPass->nik]['overall_status']);
        $this->assertSame(SuccessionPolicy::STATUS_PASS, $latestByNik[$olderPass->nik]['criteria']['hasil_asesmen']['status']);
        $this->assertStringContainsString('Transisi', $latestByNik[$olderPass->nik]['criteria']['hasil_asesmen']['summary']);

        $this->assertSame(SuccessionPolicy::OVERALL_NOT_QUALIFIED, $latestByNik[$olderFail->nik]['overall_status']);
        $this->assertSame(SuccessionPolicy::STATUS_FAIL, $latestByNik[$olderFail->nik]['criteria']['hasil_asesmen']['status']);

        $this->assertSame(SuccessionPolicy::OVERALL_DATA_GAP, $latestByNik[$neverAssessed->nik]['overall_status']);
        $this->assertSame(SuccessionPolicy::STATUS_DATA_GAP, $latestByNik[$neverAssessed->nik]['criteria']['hasil_asesmen']['status']);
    }

    public function test_merit_first_tie_breaker_ranks_qualified_candidates_by_validity_assessment_9box_performance_and_tenure(): void
    {
        // 1. Peringkat #1: Asesmen resmi <= 2 tahun, Level 1, skor 4.50, 2x High Potential (2024 & 2025), avg kinerja 110, masa jabatan lebih singkat
        $rank1 = $this->makeQualifiedCandidate([
            'nama' => 'RANK 1 VALID L1 HIGHPOT',
            'tanggal_dalam_jabatan' => '2025-10-01',
        ]);
        Evaluation::where('employee_nik', $rank1->nik)->update(['skor_smkbk_9box' => 110.0]);
        Evaluation::where('employee_nik', $rank1->nik)->where('tahun', 2024)->update(['kategori_9box' => 'High Potential']);
        EmployeeAssessment::where('employee_nik', $rank1->nik)->update([
            'tanggal_pelaksanaan' => '2025-11-01',
            'kategori_hasil' => 'Disarankan',
            'skor' => 4.50,
        ]);

        // 2. Peringkat #2: Asesmen resmi <= 2 tahun, Level 1, skor 4.50, 1x High Potential + 1x Promotable (2024 Promotable 1, 2025 High Potential), avg kinerja sama 110
        $rank2 = $this->makeQualifiedCandidate([
            'nama' => 'RANK 2 VALID L1 1X HP',
            'tanggal_dalam_jabatan' => '2025-01-01',
        ]);
        Evaluation::where('employee_nik', $rank2->nik)->update(['skor_smkbk_9box' => 110.0]);
        EmployeeAssessment::where('employee_nik', $rank2->nik)->update([
            'tanggal_pelaksanaan' => '2025-11-01',
            'kategori_hasil' => 'Qualified',
            'skor' => 4.50,
        ]);

        // 3. Peringkat #3: Sama dengan #2 kecuali rata-rata skor kinerja lebih rendah (100 vs 110)
        $rank3 = $this->makeQualifiedCandidate([
            'nama' => 'RANK 3 VALID L1 LOW PERF',
            'tanggal_dalam_jabatan' => '2024-01-01',
        ]);
        Evaluation::where('employee_nik', $rank3->nik)->update(['skor_smkbk_9box' => 100.0]);
        EmployeeAssessment::where('employee_nik', $rank3->nik)->update([
            'tanggal_pelaksanaan' => '2025-11-01',
            'kategori_hasil' => 'Qualified',
            'skor' => 4.50,
        ]);

        // 4. Peringkat #4: Asesmen resmi <= 2 tahun, Level 1, skor lebih rendah (4.10)
        $rank4 = $this->makeQualifiedCandidate([
            'nama' => 'RANK 4 VALID L1 LOWER ASSESS',
            'tanggal_dalam_jabatan' => '2023-01-01',
        ]);
        Evaluation::where('employee_nik', $rank4->nik)->update(['skor_smkbk_9box' => 120.0]);
        EmployeeAssessment::where('employee_nik', $rank4->nik)->update([
            'tanggal_pelaksanaan' => '2025-11-01',
            'kategori_hasil' => 'Disarankan',
            'skor' => 4.10,
        ]);

        // 5. Peringkat #5: Asesmen resmi <= 2 tahun, Level 2, skor 4.80, durasi bidang lebih lama (2021-01-01)
        $rank5 = $this->makeQualifiedCandidate([
            'nama' => 'RANK 5 VALID L2 LONGER TENURE',
            'tanggal_dalam_jabatan' => '2021-01-01',
        ]);
        Evaluation::where('employee_nik', $rank5->nik)->update(['skor_smkbk_9box' => 120.0]);
        EmployeeAssessment::where('employee_nik', $rank5->nik)->update([
            'tanggal_pelaksanaan' => '2025-11-01',
            'kategori_hasil' => 'Disarankan Dengan Pertimbangan',
            'skor' => 4.80,
        ]);

        // 6. Peringkat #6: Sama persis dengan #5, durasi bidang lebih singkat (2023-06-01)
        $rank6 = $this->makeQualifiedCandidate([
            'nama' => 'RANK 6 VALID L2 SHORTER TENURE',
            'tanggal_dalam_jabatan' => '2023-06-01',
        ]);
        Evaluation::where('employee_nik', $rank6->nik)->update(['skor_smkbk_9box' => 120.0]);
        EmployeeAssessment::where('employee_nik', $rank6->nik)->update([
            'tanggal_pelaksanaan' => '2025-11-01',
            'kategori_hasil' => 'Disarankan Dengan Pertimbangan',
            'skor' => 4.80,
        ]);

        // 7. Peringkat #7: Mode transisi (> 2 tahun) walau Level 1, skor 4.95, 2x High Potential, masa jabatan paling lama (2018-01-01)
        $rank7 = $this->makeQualifiedCandidate([
            'nama' => 'RANK 7 TRANSITION OLD ASSESS',
            'tanggal_dalam_jabatan' => '2018-01-01',
        ]);
        Evaluation::where('employee_nik', $rank7->nik)->update(['skor_smkbk_9box' => 125.0]);
        EmployeeAssessment::where('employee_nik', $rank7->nik)->update([
            'tanggal_pelaksanaan' => '2023-05-10',
            'expired_at' => '2026-05-10',
            'kategori_hasil' => 'Disarankan',
            'skor' => 4.95,
        ]);

        $result = $this->service->screen($this->cutoff, assessmentMode: SuccessionPolicy::ASSESSMENT_MODE_LATEST);

        $this->assertSame(7, $result['kpi']['qualified_count']);
        $this->assertSame([
            $rank1->nik,
            $rank2->nik,
            $rank3->nik,
            $rank4->nik,
            $rank5->nik,
            $rank6->nik,
            $rank7->nik,
        ], array_column($result['candidates'], 'nik'));
        $this->assertSame([1, 2, 3, 4, 5, 6, 7], array_column($result['candidates'], 'rank'));
    }
}
