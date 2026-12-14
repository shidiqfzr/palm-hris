<?php

namespace Tests\Unit;

use App\Models\Employee;
use App\Models\EmployeeAssessment;
use App\Models\Evaluation;
use App\Models\EvaluationImportChange;
use App\Models\EvaluationImportLog;
use App\Models\JobHistory;
use App\Models\MasterAuditLog;
use App\Models\User;
use App\Services\EvaluationImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * SUT: App\Services\EvaluationImportService (Template Baku & Rekap Multi-Tahun DBASE OK, dry-run & commit).
 */
class EvaluationImportServiceTest extends TestCase
{
    use RefreshDatabase;

    private function makeUploadedWorkbook(Spreadsheet $spreadsheet, string $filename = 'test.xlsx'): UploadedFile
    {
        $path = storage_path('app/private/test_'.$filename);
        @mkdir(dirname($path), 0777, true);
        (new Xlsx($spreadsheet))->save($path);

        return new UploadedFile($path, $filename, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    public function test_imports_template_baku_and_records_audit_without_scores(): void
    {
        $admin = User::factory()->create(['role' => 'kasubbag_sdm']);
        $employee = Employee::factory()->create([
            'nik' => '13004521',
            'jabatan' => 'Asisten Afdeling I',
            'unit_kerja' => 'Kebun Parindu',
            'tanggal_dalam_jabatan' => '2024-01-01',
        ]);

        $ss = new Spreadsheet;
        $eval = $ss->getActiveSheet()->setTitle('Evaluasi Tahunan');
        $eval->fromArray(['NIK', 'Tahun', 'Sistem Kinerja', 'Skor Kinerja', 'Performance Rating', 'Skor CLI', 'Kategori 9-Box', 'Keterangan'], null, 'A1');
        $eval->fromArray(['13004521', 2025, 'APMS', 104.5, 'Outstanding', 90, 'High Potential', 'Catatan'], null, 'A2');

        $assess = $ss->createSheet()->setTitle('Asesmen');
        $assess->fromArray(['NIK', 'Tanggal Pelaksanaan', 'Masa Berlaku', 'Skor Asesmen', 'Kategori Hasil', 'Keterangan Kompetensi', 'Lembaga Asesmen', 'Keterangan'], null, 'A1');
        $assess->fromArray(['13004521', '2025-06-18', '', 4.15, 'Disarankan', '14 Kompetensi', 'Holding', ''], null, 'A2');

        $file = $this->makeUploadedWorkbook($ss, 'template.xlsx');
        $service = new EvaluationImportService;

        $preview = $service->preview($file);
        $this->assertSame('template_baku', $preview['format_detected']);
        $this->assertSame(1, $preview['evaluations_create']);
        $this->assertSame(1, $preview['assessments_create']);

        $result = $service->commit($preview['token'], $admin);
        $this->assertSame(1, $result['evaluations_saved']);
        $this->assertSame(1, $result['assessments_saved']);

        $this->assertDatabaseHas('evaluations', [
            'employee_nik' => $employee->nik,
            'tahun' => 2025,
            'sistem_kinerja' => 'APMS',
            'kategori_9box' => 'High Potential',
            'bidang_tugas' => 'TAN',
            'jabatan' => 'Asisten Afdeling I',
            'unit_kerja' => 'Kebun Parindu',
            'rm_level' => 'RM-3',
        ]);
        $assessment = EmployeeAssessment::where('employee_nik', $employee->nik)->firstOrFail();
        $this->assertSame('2025-06-18', $assessment->tanggal_pelaksanaan?->toDateString());
        $this->assertSame('2028-06-18', $assessment->expired_at?->toDateString());
        $this->assertSame('Asisten Afdeling I', $assessment->jabatan);
        $this->assertSame('Kebun Parindu', $assessment->unit_kerja);
        $this->assertSame('RM-3', $assessment->rm_level);

        $audit = MasterAuditLog::where('action', 'evaluation.imported')->firstOrFail();
        $encoded = json_encode($audit->toArray());
        $this->assertStringNotContainsString('104.5', $encoded);
        $this->assertStringNotContainsString('High Potential', $encoded);
    }

    public function test_imports_rekap_multi_tahun_normalizes_typos_and_skips_unknown_nik(): void
    {
        $admin = User::factory()->create(['role' => 'kasubbag_sdm']);
        $employee = Employee::factory()->create([
            'nik' => '13005471',
            'jabatan' => 'Asisten SDM',
            'unit_kerja' => 'Bagian Sumber Daya Manusia',
            'tanggal_dalam_jabatan' => '2023-01-01',
        ]);

        $ss = new Spreadsheet;
        $sheet = $ss->getActiveSheet()->setTitle('DBASE OK');
        $sheet->setCellValue('B2', 'NIK SAP');
        $sheet->setCellValue('C2', 'NAMA');
        $sheet->setCellValue('M2', 'SKOR SMKBK 2022');
        $sheet->setCellValue('N2', 'Performance Rating 2022');
        $sheet->setCellValue('O2', 'SKOR SMKBK 2023');
        $sheet->setCellValue('P2', 'Performance Rating 2023');
        $sheet->setCellValue('Q2', 'SKOR SMKBK 2024');
        $sheet->setCellValue('R2', 'Performance Rating 2024');
        $sheet->setCellValue('S2', 'SKOR APMS 2025');
        $sheet->setCellValue('T2', 'Performance Rating 2025');
        $sheet->setCellValue('U2', 'SKOR CLI 2023');
        $sheet->setCellValue('V2', 'SKOR CLI 2024');
        $sheet->setCellValue('W2', 'KATEGORI 2023');
        $sheet->setCellValue('X2', 'KATEGORI 2024');
        $sheet->setCellValue('Y2', 'BIDANG TUGAS');
        $sheet->setCellValue('Z2', 'TGL ASESMEN');
        $sheet->setCellValue('AA2', 'SKOR ASESMEN');
        $sheet->setCellValue('AB2', 'KATEGORI HASIL ASESMEN');
        $sheet->setCellValue('AC2', 'KET');
        $sheet->setCellValue('AD2', 'EXPIRED');
        $sheet->setCellValue('AG2', 'JADWAL ASESMEN');
        $sheet->setCellValue('AH2', 'SKOR ASESMEN');
        $sheet->setCellValue('AI2', 'Hasil Asesmen');

        // Row 3: valid employee with comma score >100, Unift typo, UMUM bidang, 2026 Indonesian date range
        $sheet->setCellValue('B3', '13005471');
        $sheet->setCellValue('C3', 'FREDDY');
        $sheet->setCellValue('Q3', '95.44');
        $sheet->setCellValue('R3', 'ON TARGET');
        $sheet->setCellValue('S3', '105,63');
        $sheet->setCellValue('T3', 'ABOVE TARGET');
        $sheet->setCellValue('V3', '75');
        $sheet->setCellValue('X3', 'Unift');
        $sheet->setCellValue('Y3', 'UMUM');
        $sheet->setCellValue('Z3', '2023-05-15');
        $sheet->setCellValue('AA3', '3.35');
        $sheet->setCellValue('AB3', 'Masih Dapat DIsarankan');
        $sheet->setCellValue('AC3', '14  Kompetensi');
        $sheet->setCellValue('AG3', '15-16 Sept 2026');
        $sheet->setCellValue('AH3', '4.10');
        $sheet->setCellValue('AI3', 'READY TO THE JOB TARGET');

        // Row 4: unregistered NIK
        $sheet->setCellValue('B4', '99998888');
        $sheet->setCellValue('C4', 'TIDAK ADA');

        $file = $this->makeUploadedWorkbook($ss, 'rekap.xlsx');
        $service = new EvaluationImportService;

        $preview = $service->preview($file);
        $this->assertSame('rekap_multi_tahun', $preview['format_detected']);
        $this->assertSame(1, $preview['skipped_count']);
        $this->assertGreaterThanOrEqual(2, $preview['evaluations_total']);
        $this->assertSame(2, $preview['assessments_total']);
        $this->assertGreaterThanOrEqual(3, $preview['normalizations_count']);

        $service->commit($preview['token'], $admin);

        $eval2024 = Evaluation::where('employee_nik', $employee->nik)->where('tahun', 2024)->firstOrFail();
        $this->assertSame('Unfit', $eval2024->kategori_9box);
        $this->assertSame('On Target', $eval2024->performance_rating);
        $this->assertSame('UMU', $eval2024->bidang_tugas);

        $eval2025 = Evaluation::where('employee_nik', $employee->nik)->where('tahun', 2025)->firstOrFail();
        $this->assertSame('APMS', $eval2025->sistem_kinerja);
        $this->assertEquals(105.63, $eval2025->skor_smkbk_9box);

        $assess2026 = EmployeeAssessment::where('employee_nik', $employee->nik)
            ->whereDate('tanggal_pelaksanaan', '2026-09-15')
            ->firstOrFail();
        $this->assertSame('Ready to the Job Target', $assess2026->kategori_hasil);
        $this->assertSame('2029-09-15', $assess2026->expired_at?->toDateString());
    }

    public function test_detects_update_diffs_skips_unchanged_and_supports_rollback(): void
    {
        $admin = User::factory()->create(['role' => 'kasubbag_sdm']);
        $other = User::factory()->create(['role' => 'kasubbag_sdm']);
        $empUpdate = Employee::factory()->create(['nik' => '13004521', 'jabatan' => 'Asisten Afdeling I', 'unit_kerja' => 'Kebun Parindu', 'tanggal_dalam_jabatan' => '2024-01-01']);
        $empUnchanged = Employee::factory()->create(['nik' => '13004522', 'jabatan' => 'Asisten Pengolahan', 'unit_kerja' => 'PKS Parindu', 'tanggal_dalam_jabatan' => '2024-01-01']);
        $empNew = Employee::factory()->create(['nik' => '13004523', 'jabatan' => 'Asisten Akuntansi', 'unit_kerja' => 'Bagian Akuntansi & Keuangan', 'tanggal_dalam_jabatan' => '2024-01-01']);

        Evaluation::create([
            'employee_nik' => $empUpdate->nik,
            'tahun' => 2025,
            'sistem_kinerja' => 'APMS',
            'skor_smkbk_9box' => 80.0,
            'performance_rating' => 'On Target',
            'skor_cli_9box' => 75.0,
            'kategori_9box' => 'Solid Contributor',
            'bidang_tugas' => 'TAN',
            'jabatan' => 'Asisten Afdeling I',
            'unit_kerja' => 'Kebun Parindu',
            'rm_level' => 'RM-3',
        ]);

        Evaluation::create([
            'employee_nik' => $empUnchanged->nik,
            'tahun' => 2025,
            'sistem_kinerja' => 'APMS',
            'skor_smkbk_9box' => 90.0,
            'performance_rating' => 'Above Target',
            'skor_cli_9box' => 85.0,
            'kategori_9box' => 'Promotable 1',
            'bidang_tugas' => 'TEK',
            'jabatan' => 'Asisten Pengolahan',
            'unit_kerja' => 'PKS Parindu',
            'rm_level' => 'RM-3',
        ]);

        $ss = new Spreadsheet;
        $eval = $ss->getActiveSheet()->setTitle('Evaluasi Tahunan');
        $eval->fromArray(['NIK', 'Tahun', 'Sistem Kinerja', 'Skor Kinerja', 'Performance Rating', 'Skor CLI', 'Kategori 9-Box', 'Keterangan'], null, 'A1');
        $eval->fromArray(['13004521', 2025, 'APMS', 98.5, 'Outstanding', 88.0, 'High Potential', ''], null, 'A2');
        $eval->fromArray(['13004522', 2025, 'APMS', 90.0, 'Above Target', 85.0, 'Promotable 1', ''], null, 'A3');
        $eval->fromArray(['13004523', 2025, 'APMS', 92.0, 'On Target', 82.0, 'Promotable 2', ''], null, 'A4');

        $file = $this->makeUploadedWorkbook($ss, 'diff_rollback.xlsx');
        $service = new EvaluationImportService;

        $preview = $service->preview($file, $admin);
        $this->assertSame(1, $preview['summary']['created']);
        $this->assertSame(1, $preview['summary']['updated']);
        $this->assertSame(1, $preview['summary']['unchanged']);

        // Ownership isolation: another user cannot read this encrypted preview session
        $this->assertNotNull($service->getOwnedPreview($preview['token'], $admin->id));
        $this->assertNull($service->getOwnedPreview($preview['token'], $other->id));

        $result = $service->commit($preview['token'], $admin);
        $this->assertSame(1, $result['created']);
        $this->assertSame(1, $result['updated']);
        $this->assertSame(1, $result['unchanged']);

        $updatedEval = Evaluation::where('employee_nik', $empUpdate->nik)->where('tahun', 2025)->firstOrFail();
        $this->assertEquals(98.5, $updatedEval->skor_smkbk_9box);
        $this->assertDatabaseHas('evaluations', ['employee_nik' => $empNew->nik, 'tahun' => 2025]);

        // Rollback restores updated record and deletes newly created record
        $log = EvaluationImportLog::findOrFail($result['log_id']);
        $rollback = $service->rollback($log, $admin, 'Pembatalan uji coba impor penilaian');
        $this->assertSame(['deleted' => 1, 'restored' => 1], $rollback);

        $restoredEval = Evaluation::where('employee_nik', $empUpdate->nik)->where('tahun', 2025)->firstOrFail();
        $this->assertEquals(80.0, $restoredEval->skor_smkbk_9box);
        $this->assertSame('Solid Contributor', $restoredEval->kategori_9box);
        $this->assertDatabaseMissing('evaluations', ['employee_nik' => $empNew->nik, 'tahun' => 2025]);
        $this->assertSame(EvaluationImportLog::STATUS_ROLLED_BACK, $log->fresh()->status);
        $this->assertDatabaseHas('master_audit_logs', ['action' => 'evaluation.import_rolled_back']);
    }

    public function test_rollback_is_blocked_if_any_imported_record_was_modified_manually(): void
    {
        $admin = User::factory()->create(['role' => 'kasubbag_sdm']);
        $empA = Employee::factory()->create(['nik' => '13004521', 'tanggal_dalam_jabatan' => '2024-01-01']);
        $empB = Employee::factory()->create(['nik' => '13004522', 'tanggal_dalam_jabatan' => '2024-01-01']);

        $ss = new Spreadsheet;
        $eval = $ss->getActiveSheet()->setTitle('Evaluasi Tahunan');
        $eval->fromArray(['NIK', 'Tahun', 'Sistem Kinerja', 'Skor Kinerja', 'Performance Rating', 'Skor CLI', 'Kategori 9-Box', 'Bidang Tugas', 'Keterangan'], null, 'A1');
        $eval->fromArray(['13004521', 2025, 'APMS', 90.0, 'On Target', 80.0, 'Promotable 1', 'TAN', ''], null, 'A2');
        $eval->fromArray(['13004522', 2025, 'APMS', 95.0, 'Above Target', 85.0, 'High Potential', 'TAN', ''], null, 'A3');

        $service = new EvaluationImportService;
        $preview = $service->preview($this->makeUploadedWorkbook($ss, 'drift_guard.xlsx'), $admin);
        $result = $service->commit($preview['token'], $admin);

        // Admin manually edits one of the imported rows
        Evaluation::where('employee_nik', $empA->nik)->update(['skor_smkbk_9box' => 99.0]);

        $log = EvaluationImportLog::findOrFail($result['log_id']);

        try {
            $service->rollback($log, $admin, 'Mencoba batalkan setelah diubah manual');
            $this->fail('Expected RuntimeException when post-import drift exists.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('diubah atau dihapus secara manual', $e->getMessage());
        }

        // All-or-nothing: neither row was deleted
        $this->assertDatabaseHas('evaluations', ['employee_nik' => $empA->nik, 'tahun' => 2025]);
        $this->assertDatabaseHas('evaluations', ['employee_nik' => $empB->nik, 'tahun' => 2025]);
        $this->assertSame(EvaluationImportLog::STATUS_COMPLETED, $log->fresh()->status);
    }

    public function test_purge_expired_files_and_snapshots_respects_retention_window(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'kasubbag_sdm']);
        $emp = Employee::factory()->create(['nik' => '13004521', 'tanggal_dalam_jabatan' => '2024-01-01']);
        Evaluation::create([
            'employee_nik' => $emp->nik,
            'tahun' => 2025,
            'sistem_kinerja' => 'APMS',
            'skor_smkbk_9box' => 80.0,
        ]);

        $ss = new Spreadsheet;
        $eval = $ss->getActiveSheet()->setTitle('Evaluasi Tahunan');
        $eval->fromArray(['NIK', 'Tahun', 'Sistem Kinerja', 'Skor Kinerja', 'Performance Rating', 'Skor CLI', 'Kategori 9-Box', 'Keterangan'], null, 'A1');
        $eval->fromArray(['13004521', 2025, 'APMS', 92.0, 'Above Target', 82.0, 'High Potential', ''], null, 'A2');

        $service = new EvaluationImportService;
        $preview = $service->preview($this->makeUploadedWorkbook($ss, 'purge_test.xlsx'), $admin);
        $result = $service->commit($preview['token'], $admin);

        // Age the log past undo window and verify purgeExpiredSnapshots clears before_snapshot
        $log = EvaluationImportLog::findOrFail($result['log_id']);
        $log->update(['committed_at' => now()->subDays(10)]);

        $cleared = $service->purgeExpiredSnapshots();
        $this->assertSame(1, $cleared);
        $this->assertNull(EvaluationImportChange::where('import_log_id', $log->id)->firstOrFail()->before_snapshot);

        // Create an expired staging file and verify purgeExpiredFiles removes it
        Storage::disk('local')->makeDirectory('imports/evaluations');
        $stalePath = Storage::disk('local')->path('imports/evaluations/abandoned.xlsx');
        file_put_contents($stalePath, 'stale');
        touch($stalePath, now()->subHours(5)->getTimestamp());

        $this->assertSame(1, $service->purgeExpiredFiles(2));
        $this->assertFileDoesNotExist($stalePath);
    }

    public function test_multi_year_import_aligns_each_year_and_assessment_with_historical_job_history_and_rollback_restores_snapshots(): void
    {
        $admin = User::factory()->create(['role' => 'kasubbag_sdm']);
        $employee = Employee::factory()->create([
            'nik' => '13004853',
            'jabatan' => 'Kepala Sub Bagian Pengembangan SDM & Talenta',
            'unit_kerja' => 'Bagian Sumber Daya Manusia',
            'level' => 'Karpim',
            'golongan' => 'IIID/01',
            'tanggal_dalam_jabatan' => '2025-07-01',
        ]);
        JobHistory::where('employee_nik', $employee->nik)->forceDelete();

        // 2023-2024: Kebun Parindu (TAN, RM-3); 2025: Jul 1 promoted to Bagian SDM (UMU, RM-2) -> 2025 longest tenure is Kebun Parindu (181 days) vs Bagian SDM (184 days)
        JobHistory::create([
            'employee_nik' => $employee->nik,
            'jabatan' => 'Asisten Afdeling I',
            'unit_kerja' => 'Kebun Parindu',
            'status_penugasan' => Employee::STATUS_DEFINITIF,
            'level' => 'Karpim',
            'golongan' => 'IIIB/01',
            'tmt_awal' => '2023-01-01',
            'tmt_akhir' => '2025-06-30',
            'sumber' => JobHistory::SUMBER_BEZETTING,
            'is_applied' => true,
        ]);
        JobHistory::create([
            'employee_nik' => $employee->nik,
            'jabatan' => 'Kepala Sub Bagian Pengembangan SDM & Talenta',
            'unit_kerja' => 'Bagian Sumber Daya Manusia',
            'status_penugasan' => Employee::STATUS_DEFINITIF,
            'level' => 'Karpim',
            'golongan' => 'IIID/01',
            'tmt_awal' => '2025-07-01',
            'tmt_akhir' => null,
            'sumber' => JobHistory::SUMBER_MUTASI,
            'is_applied' => true,
        ]);

        // Pre-existing 2023 evaluation with stale snapshot to test rollback restoration
        Evaluation::create([
            'employee_nik' => $employee->nik,
            'tahun' => 2023,
            'sistem_kinerja' => 'SMKBK',
            'skor_smkbk_9box' => 82.0,
            'bidang_tugas' => 'KEU',
            'jabatan' => 'Stale Role',
            'unit_kerja' => 'Stale Unit',
            'rm_level' => 'RM-1',
        ]);

        $ss = new Spreadsheet;
        $sheet = $ss->getActiveSheet()->setTitle('DBASE OK');
        $sheet->setCellValue('B2', 'NIK SAP');
        $sheet->setCellValue('C2', 'NAMA');
        $sheet->setCellValue('B3', '13004853');
        $sheet->setCellValue('C3', 'DJOKO PURWANTO');
        // 2022 (uncovered by job_histories -> must remain null)
        $sheet->setCellValue('M3', '86.84');
        $sheet->setCellValue('N3', 'Average');
        // 2023 (Asisten Afdeling I / Kebun Parindu / TAN)
        $sheet->setCellValue('O3', '90.84');
        $sheet->setCellValue('P3', 'On Target');
        $sheet->setCellValue('U3', '94.64');
        $sheet->setCellValue('W3', 'High Potential');
        // 2024 (Asisten Afdeling I / Kebun Parindu / TAN)
        $sheet->setCellValue('Q3', '86.24');
        $sheet->setCellValue('R3', 'Outstanding');
        $sheet->setCellValue('V3', '100.00');
        $sheet->setCellValue('X3', 'High Potential');
        // 2025 (longest tenure: Jul 1-Dec 31 = 184 days -> Kasubag SDM / UMU)
        $sheet->setCellValue('S3', '97.01');
        $sheet->setCellValue('T3', 'Above Target');
        // Assessment on 2024-05-10 -> Asisten Afdeling I / Kebun Parindu / RM-3
        $sheet->setCellValue('Z3', '2024-05-10');
        $sheet->setCellValue('AA3', '4.10');
        $sheet->setCellValue('AB3', 'Disarankan');

        $service = new EvaluationImportService;
        $preview = $service->preview($this->makeUploadedWorkbook($ss, 'multi_year_alignment.xlsx'), $admin);
        $result = $service->commit($preview['token'], $admin);

        $eval2022 = Evaluation::where('employee_nik', $employee->nik)->where('tahun', 2022)->firstOrFail();
        $this->assertNull($eval2022->jabatan);
        $this->assertNull($eval2022->unit_kerja);
        $this->assertNull($eval2022->rm_level);
        $this->assertNull($eval2022->bidang_tugas);

        $eval2023 = Evaluation::where('employee_nik', $employee->nik)->where('tahun', 2023)->firstOrFail();
        $this->assertSame('Asisten Afdeling I', $eval2023->jabatan);
        $this->assertSame('Kebun Parindu', $eval2023->unit_kerja);
        $this->assertSame('RM-3', $eval2023->rm_level);
        $this->assertSame('TAN', $eval2023->bidang_tugas);

        $eval2025 = Evaluation::where('employee_nik', $employee->nik)->where('tahun', 2025)->firstOrFail();
        $this->assertSame('Kepala Sub Bagian Pengembangan SDM & Talenta', $eval2025->jabatan);
        $this->assertSame('Bagian Sumber Daya Manusia', $eval2025->unit_kerja);
        $this->assertSame('RM-2', $eval2025->rm_level);
        $this->assertSame('UMU', $eval2025->bidang_tugas);

        $assess = EmployeeAssessment::where('employee_nik', $employee->nik)->firstOrFail();
        $this->assertSame('Asisten Afdeling I', $assess->jabatan);
        $this->assertSame('Kebun Parindu', $assess->unit_kerja);
        $this->assertSame('RM-3', $assess->rm_level);

        // Rollback restores 2023's previous snapshot and deletes 2022/2024/2025 & assessment
        $log = EvaluationImportLog::findOrFail($result['log_id']);
        $service->rollback($log, $admin, 'Pembatalan uji coba keselarasan historis');

        $restored2023 = Evaluation::where('employee_nik', $employee->nik)->where('tahun', 2023)->firstOrFail();
        $this->assertSame('Stale Role', $restored2023->jabatan);
        $this->assertSame('Stale Unit', $restored2023->unit_kerja);
        $this->assertSame('RM-1', $restored2023->rm_level);
        $this->assertSame('KEU', $restored2023->bidang_tugas);
        $this->assertDatabaseMissing('evaluations', ['employee_nik' => $employee->nik, 'tahun' => 2025]);
    }

    public function test_unauthorized_commit_preserves_owner_preview_session_and_validates_template_strictly(): void
    {
        $owner = User::factory()->create(['role' => 'kasubbag_sdm']);
        $attacker = User::factory()->create(['role' => 'kasubbag_sdm']);
        Employee::factory()->create([
            'nik' => '13004521',
            'jabatan' => 'Asisten Afdeling I',
            'unit_kerja' => 'Kebun Parindu',
            'tanggal_dalam_jabatan' => '2024-01-01',
        ]);

        $longInstitution = str_repeat('Lembaga Asesmen Nasional ', 6); // > 100 chars
        $longNote = str_repeat('Catatan evaluasi mendalam untuk pengembangan karir. ', 4); // > 100 chars

        $ss = new Spreadsheet;
        $eval = $ss->getActiveSheet()->setTitle('Evaluasi Tahunan');
        $eval->fromArray(['NIK', 'Tahun', 'Sistem Kinerja', 'Skor Kinerja', 'Performance Rating', 'Skor CLI', 'Kategori 9-Box', 'Keterangan'], null, 'A1');
        // Row 2: valid with long note
        $eval->fromArray(['13004521', 2025, 'APMS', 102.5, 'Outstanding', 88, 'High Potential', $longNote], null, 'A2');
        // Row 3: duplicate (NIK, Tahun) inside same file -> skipped
        $eval->fromArray(['13004521', 2025, 'APMS', 99.0, 'Outstanding', 85, 'High Potential', 'Duplikat'], null, 'A3');
        // Row 4: invalid score > 150 and unrecognized 9-box category -> skipped
        $eval->fromArray(['13004521', 2024, 'SMKBK', 200.0, 'On Target', 80, 'Kategori Salah', ''], null, 'A4');

        $assess = $ss->createSheet()->setTitle('Asesmen');
        $assess->fromArray(['NIK', 'Tanggal Pelaksanaan', 'Masa Berlaku', 'Skor Asesmen', 'Kategori Hasil', 'Keterangan Kompetensi', 'Lembaga Asesmen', 'Keterangan'], null, 'A1');
        // Row 2: valid assessment with >100-char institution and note
        $assess->fromArray(['13004521', '2025-06-18', '', 4.2, 'Disarankan', '14 Kompetensi', $longInstitution, $longNote], null, 'A2');
        // Row 3: expired earlier than execution -> skipped
        $assess->fromArray(['13004521', '2025-06-18', '2025-01-01', 4.0, 'Disarankan', 'Psikotes', 'Holding', ''], null, 'A3');

        $service = new EvaluationImportService;
        $preview = $service->preview($this->makeUploadedWorkbook($ss, 'strict_validation.xlsx'), $owner);

        $this->assertSame(2, $preview['summary']['created']);
        $this->assertSame(3, $preview['summary']['skipped']);

        // Unauthorized commit fails without consuming owner's token
        try {
            $service->commit($preview['token'], $attacker);
            $this->fail('Expected RuntimeException for unauthorized user commit.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('bukan milik akun Anda', $e->getMessage());
        }

        // Owner can still commit cleanly afterwards
        $result = $service->commit($preview['token'], $owner);
        $this->assertSame(1, $result['evaluations_saved']);
        $this->assertSame(1, $result['assessments_saved']);

        $savedEval = Evaluation::where('employee_nik', '13004521')->where('tahun', 2025)->firstOrFail();
        $this->assertGreaterThan(100, mb_strlen((string) $savedEval->keterangan));

        $savedAssess = EmployeeAssessment::where('employee_nik', '13004521')->firstOrFail();
        $this->assertGreaterThan(100, mb_strlen((string) $savedAssess->lembaga_asesmen));
        $this->assertGreaterThan(100, mb_strlen((string) $savedAssess->keterangan));

        $this->assertDatabaseCount('evaluation_import_changes', 2);
        $log = EvaluationImportLog::firstOrFail();
        $rolled = $service->rollback($log, $owner, 'Verifikasi bulk insert perubahan & rollback evaluasi');
        $this->assertSame(2, $rolled['deleted']);
        $this->assertDatabaseCount('evaluations', 0);
        $this->assertDatabaseCount('employee_assessments', 0);
    }
}
