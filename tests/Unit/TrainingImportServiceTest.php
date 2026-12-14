<?php

namespace Tests\Unit;

use App\Jobs\ProcessTrainingImportCommitJob;
use App\Models\Employee;
use App\Models\JobHistory;
use App\Models\MasterAuditLog;
use App\Models\Training;
use App\Models\TrainingImportChange;
use App\Models\TrainingImportLog;
use App\Models\User;
use App\Services\TrainingImportService;
use App\Services\TrainingService;
use App\Support\ImportBatchHelper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * SUT: App\Services\TrainingImportService (Template Baku & Diklat Holding 30 Kolom, normalisasi, commit atomik, rollback 7 hari, purge).
 */
class TrainingImportServiceTest extends TestCase
{
    use RefreshDatabase;

    private TrainingImportService $service;

    private User $kasubbag;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->service = app(TrainingImportService::class);
        $this->kasubbag = User::factory()->create(['role' => 'kasubbag_sdm', 'name' => 'Rina Kasubbag']);
    }

    /**
     * @param  list<array<int, mixed>>  $rows
     */
    private function makeExcelUpload(string $sheetTitle, array $rows, int $headerOffsetRows = 0, string $filename = 'diklat.xlsx'): UploadedFile
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle($sheetTitle);

        $r = 1 + $headerOffsetRows;
        foreach ($rows as $row) {
            $sheet->fromArray($row, null, 'A'.$r);
            $r++;
        }

        $tmp = tempnam(sys_get_temp_dir(), 'tr_imp_').'.xlsx';
        (new Xlsx($spreadsheet))->save($tmp);

        return new UploadedFile($tmp, $filename, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    public function test_preview_commit_and_rollback_support_diklat_holding_30_columns(): void
    {
        $emp = Employee::factory()->create([
            'nik' => '19003374',
            'nama' => 'MHD AULIA ROHIM L.',
            'jabatan' => 'Asisten Pertanahan',
            'unit_kerja' => 'Bagian Sekretariat & Hukum',
            'rm_level' => 'RM-3',
            'level' => 'Karpim',
        ]);

        JobHistory::create([
            'employee_nik' => $emp->nik,
            'jabatan' => 'Asisten Pertanahan',
            'unit_kerja' => 'Bagian Sekretariat & Hukum',
            'level' => 'Karpim',
            'tmt_awal' => '2025-01-01',
            'tmt_akhir' => null,
            'status_penugasan' => 'Definitif',
            'jenis_mutasi' => 'PENUGASAN',
            'sumber' => 'data_awal',
            'is_applied' => true,
        ]);

        // Header persis format Diklat 2026 (baris 6, dengan kolom V dan AA sama-sama bernama "JENIS PELATIHAN")
        $header = [
            'NO', 'N A M A', 'NIK', 'JABATAN', 'UNIT KERJA', 'LEVEL', 'JUDUL PELATIHAN', 'LOKASI PELATIHAN',
            'METODE PEMBELAJARAN', 'KATEGORI PEMBELAJARAN', 'PEMBEBANAN', 'BULAN PELAKSANAAN', 'URUTAN BULAN',
            'RKAP YANG DIGUNAKAN', 'VENDOR PELATIHAN', 'TANGGAL PELAKSANAAN', 'JUMLAH HARI', 'JAM BELAJAR PER HARI',
            'JAM PEMBELAJARAN', 'JUMLAH ORANG', 'JUMLAH MAN HOURS', 'JENIS PELATIHAN', 'TIKET PESERTA (Rp)',
            'BIAYA PELATIHAN/KEGIATAN (Rp)', 'NOMOR SURAT', 'TANGGAL SURAT', 'JENIS PELATIHAN',
            'BIDANG PELATIHAN', 'METODE PELATIHAN', 'TAHUN PELAKSANAAN',
        ];

        $validRow1 = [
            1, 'Mhd Aulia Rohim L.', 1.9003374E7, 'Asisten Pertanahan', 'Bagian Sekretariat & Hukum', 'RM-3',
            'Plantation Leadership Development Program (PLDP) III', 'Yogyakarta',
            'Soft Competency - Metode 10', '10 - Offline Learning', 'LPP', 'Januari', 1,
            'PEMBELAJARAN DAN PENGEMBANGAN SDM - Kursus Jabatan (Leadership Development Program)', 'PT LPP Agro Nusantara',
            "Online (Pre-Learning) : 19 - 31 Januari 2026\nOffline (Tatap Muka) : 02 - 14 Februari 2026",
            12, 8, 96, 1, 96, 'Pembelajaran Wajib Korporat', 3000000, 24400000,
            '5RHE/KOL/eM-21/I/2026', '2026-01-12', 'Soft Competency', 'UMUM', 'Offline', 2026,
        ];

        // Baris invalid: NIK '-' (kasus non-karyawan di Excel asli) dan NIK tidak terdaftar
        $invalidRow = $validRow1;
        $invalidRow[0] = 2;
        $invalidRow[2] = '-';

        $upload = $this->makeExcelUpload('Diklat 2026', [$header, $validRow1, $invalidRow], 5, 'Laporan_Diklat_2026.xlsx');
        $preview = $this->service->preview($upload, $this->kasubbag);

        $this->assertSame('diklat_holding', $preview['summary']['format']);
        $this->assertSame(1, $preview['summary']['created']);
        $this->assertSame(1, $preview['summary']['skipped']);
        $this->assertGreaterThan(0, $preview['summary']['warning_count']);

        // Pastikan pratinjau terenkripsi di cache dan hanya bisa diakses pemiliknya
        $this->assertNotNull($this->service->getOwnedPreviewSession($preview['token'], $this->kasubbag->id));
        $this->assertNull($this->service->getOwnedPreviewSession($preview['token'], 999999));

        // Komit atomik
        $commit = $this->service->commit($preview['token'], $this->kasubbag);
        $this->assertSame(1, $commit['trainings_created']);
        $this->assertSame(1, $commit['participants_created']);

        $training = Training::firstOrFail();
        $this->assertSame('UMU', $training->bidang_pelatihan);
        $this->assertSame('LPP', $training->pembebanan);
        $this->assertSame('PLDP 3', $training->klasifikasi_sertifikasi);
        $this->assertSame('2026-01-19', $training->tanggal_mulai->format('Y-m-d'));
        $this->assertSame('2026-02-14', $training->tanggal_akhir->format('Y-m-d'));
        $this->assertSame(12, (int) $training->jumlah_hari);
        $this->assertSame(96, (int) $training->jumlah_man_hours);
        $this->assertSame(3000000, (int) $training->biaya_tiket_peserta);
        $this->assertSame(24400000, (int) $training->biaya_pelatihan);

        $pivot = $training->employees()->where('employee_nik', $emp->nik)->firstOrFail()->pivot;
        $this->assertSame('Asisten Pertanahan', $pivot->jabatan);
        $this->assertSame('Bagian Sekretariat & Hukum', $pivot->unit_kerja);
        $this->assertSame('RM-3', $pivot->rm_level);

        $this->assertDatabaseHas('master_audit_logs', ['action' => 'training.imported']);

        // Rollback dalam jendela 7 hari
        $log = TrainingImportLog::firstOrFail();
        $this->assertTrue($log->canRollback());

        $rolledBack = $this->service->rollback($log, $this->kasubbag, 'Kesalahan berkas uji coba impor');
        $this->assertSame(2, $rolledBack['deleted']);
        $this->assertDatabaseCount('trainings', 0);
        $this->assertDatabaseCount('employee_training', 0);
        $this->assertSame(TrainingImportLog::STATUS_ROLLED_BACK, $log->fresh()->status);
        $this->assertNotNull(MasterAuditLog::where('action', 'training.import_rolled_back')->first());
    }

    public function test_template_format_updates_existing_training_and_purges_expired_snapshots(): void
    {
        $emp = Employee::factory()->create(['nik' => '13004521', 'nama' => 'DONNY USMAN']);

        $existing = Training::create([
            'judul' => 'Sertifikasi Askep Batch I',
            'jenis' => 'Hard Competency',
            'metode' => 'Offline',
            'tanggal_mulai' => '2026-04-23',
            'tanggal_akhir' => '2026-04-25',
            'biaya_tiket_peserta' => 1000000,
            'biaya_pelatihan' => 5000000,
            'penyelenggara' => 'PT LPP Agro Nusantara',
            'bidang_pelatihan' => 'TAN',
            'jam_belajar_per_hari' => 8,
            'jumlah_man_hours' => 24,
        ]);
        $existing->employees()->attach($emp->nik, ['biaya_pelatihan' => 5000000, 'biaya_tiket' => 1000000]);

        $header = [
            'NIK', 'Judul Pelatihan', 'Jenis Pelatihan', 'Metode', 'Model Pembelajaran', 'Bidang Pelatihan',
            'Lokasi Pelatihan', 'Penyelenggara', 'Pembebanan', 'Pos RKAP', 'Kategori Program', 'Klasifikasi Sertifikasi',
            'Tanggal Mulai', 'Tanggal Akhir', 'Hari Belajar Efektif', 'Jam Belajar per Hari',
            'Biaya Pelatihan (Rp)', 'Biaya Tiket (Rp)', 'Nomor Surat', 'Tanggal Surat', 'Keterangan',
        ];
        $row = [
            '13004521', 'Sertifikasi Askep Batch I', 'Hard Competency', 'Offline', '10 - Offline Learning', 'TAN',
            'Yogyakarta', 'PT LPP Agro Nusantara', 'LPP', '', 'Pembelajaran Wajib Korporat', 'Sertifikasi Askep',
            '2026-04-23', '2026-04-25', 3, 8, 7000000, 3600000, '5BSH/KOL/eM-89/IV/2026', '2026-04-15', 'Updated',
        ];

        $upload = $this->makeExcelUpload('Data Pelatihan', [$header, $row], 0, 'template_pelatihan.xlsx');
        $preview = $this->service->preview($upload, $this->kasubbag);

        $this->assertSame('template', $preview['summary']['format']);
        $this->assertSame(1, $preview['summary']['updated']);

        $this->service->commit($preview['token'], $this->kasubbag);
        $existing->refresh();
        $this->assertSame(7000000, (int) $existing->biaya_pelatihan);
        $this->assertSame(3600000, (int) $existing->biaya_tiket_peserta);

        // Uji rollback memulihkan nilai lama, lalu uji pembersihan snapshot kadaluarsa (> 7 hari)
        $log = TrainingImportLog::firstOrFail();
        $log->forceFill(['committed_at' => now()->subDays(10)])->save();
        $this->assertFalse($log->fresh()->canRollback());

        $purged = $this->service->purgeExpiredSnapshots();
        $this->assertGreaterThan(0, $purged);
        $this->assertSame(0, TrainingImportChange::count());
    }

    public function test_bulk_commit_and_rollback_handle_1200_rows_without_n_plus_one_queries(): void
    {
        // 50 karyawan × 24 program = 1.200 baris kepesertaan (> ASYNC_THRESHOLD = 1.000)
        $niks = [];
        for ($e = 1; $e <= 50; $e++) {
            $nik = str_pad((string) (13100000 + $e), 8, '0', STR_PAD_LEFT);
            $niks[] = $nik;
            Employee::factory()->create(['nik' => $nik, 'nama' => 'Karyawan Bulk '.$e]);
        }

        $header = [
            'NIK', 'Judul Pelatihan', 'Jenis Pelatihan', 'Metode', 'Model Pembelajaran', 'Bidang Pelatihan',
            'Lokasi Pelatihan', 'Penyelenggara', 'Pembebanan', 'Pos RKAP', 'Kategori Program', 'Klasifikasi Sertifikasi',
            'Tanggal Mulai', 'Tanggal Akhir', 'Hari Belajar Efektif', 'Jam Belajar per Hari',
            'Biaya Pelatihan (Rp)', 'Biaya Tiket (Rp)', 'Nomor Surat', 'Tanggal Surat', 'Keterangan',
        ];

        $rows = [$header];
        for ($p = 1; $p <= 24; $p++) {
            $startDay = str_pad((string) $p, 2, '0', STR_PAD_LEFT);
            foreach ($niks as $nik) {
                $rows[] = [
                    $nik, 'Program Bulk '.$p, 'Hard Competency', 'Offline', '10 - Offline Learning', 'TAN',
                    'Pontianak', 'PT LPP Agro Nusantara', 'LPP', '', 'Pembelajaran Wajib Korporat', '',
                    "2026-05-{$startDay}", "2026-05-{$startDay}", 2, 4, 100000, 50000, "SRT/BULK/{$p}", '2026-05-01', '',
                ];
            }
        }

        $upload = $this->makeExcelUpload('Data Pelatihan', $rows, 0, 'bulk_1200.xlsx');
        $preview = $this->service->preview($upload, $this->kasubbag);

        $this->assertSame(1200, $preview['summary']['created']);
        $this->assertSame(0, $preview['summary']['skipped']);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $result = $this->service->commit($preview['token'], $this->kasubbag);
        $queryCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame(24, $result['trainings_created']);
        $this->assertSame(1200, $result['participants_created']);
        $this->assertLessThan(200, $queryCount, "Bulk commit 1.200 baris tidak boleh menghasilkan O(N) query ({$queryCount} dijalankan).");

        $this->assertDatabaseCount('trainings', 24);
        $this->assertDatabaseCount('employee_training', 1200);
        $this->assertDatabaseCount('training_import_changes', 1224);

        // Verifikasi total Man Hours dan biaya per program (50 peserta × 2 hr × 4 jam = 400 JPL)
        $firstTraining = Training::where('judul', 'Program Bulk 1')->firstOrFail();
        $this->assertSame(400, (int) $firstTraining->jumlah_man_hours);
        $this->assertSame(5000000, (int) $firstTraining->biaya_pelatihan);
        $this->assertSame(2500000, (int) $firstTraining->biaya_tiket_peserta);

        // Rollback massal batch pertama menghapus bersih seluruh 24 program & 1.200 peserta (memerlukan kata konfirmasi)
        $log = TrainingImportLog::where('token', $preview['token'])->firstOrFail();
        $this->assertGreaterThan(0, (int) $log->file_size);
        $this->assertSame(1200, $log->totalRows());

        $readiness = $this->service->rollbackReadiness($log);
        $this->assertTrue($readiness['ready']);
        $this->assertSame(1200, $readiness['total']);
        $this->assertSame(0, $readiness['conflicts']);

        $rolledBack = $this->service->rollback($log, $this->kasubbag, 'Pembatalan uji beban 1200 baris pelatihan', ImportBatchHelper::CONFIRMATION_WORD);
        $this->assertSame(1224, $rolledBack['deleted']);
        $this->assertDatabaseCount('trainings', 0);
        $this->assertDatabaseCount('employee_training', 0);

        // Uji dispatch antrean asinkron ketika volume > ASYNC_THRESHOLD (1.000 baris)
        config(['queue.default' => 'database']);
        Queue::fake();
        $previewAsync = $this->service->preview($this->makeExcelUpload('Data Pelatihan', $rows, 0, 'bulk_async.xlsx'), $this->kasubbag);
        $asyncStart = $this->service->startCommit($previewAsync['token'], $this->kasubbag);

        $this->assertTrue($asyncStart['is_async']);
        Queue::assertPushed(ProcessTrainingImportCommitJob::class, fn (ProcessTrainingImportCommitJob $job) => $job->token === $previewAsync['token'] && $job->userId === $this->kasubbag->id);
    }

    public function test_async_commit_worker_and_sync_fallback_are_idempotent(): void
    {
        $emp = Employee::factory()->create(['nik' => '13004521', 'nama' => 'BUDI SANTOSO']);
        $header = [
            'NIK', 'Judul Pelatihan', 'Jenis Pelatihan', 'Metode', 'Model Pembelajaran', 'Bidang Pelatihan',
            'Lokasi Pelatihan', 'Penyelenggara', 'Pembebanan', 'Pos RKAP', 'Kategori Program', 'Klasifikasi Sertifikasi',
            'Tanggal Mulai', 'Tanggal Akhir', 'Hari Belajar Efektif', 'Jam Belajar per Hari',
            'Biaya Pelatihan (Rp)', 'Biaya Tiket (Rp)', 'Nomor Surat', 'Tanggal Surat', 'Keterangan',
        ];
        $row = [
            $emp->nik, 'Workshop Idempotensi', 'Hard Competency', 'Offline', '10 - Offline Learning', 'TAN',
            'Pontianak', 'PTPN IV', 'NON LPP', '', 'Pembelajaran Wajib Korporat', '',
            '2026-06-10', '2026-06-11', 2, 8, 500000, 0, 'SRT/99', '2026-06-01', '',
        ];

        $preview = $this->service->preview($this->makeExcelUpload('Data Pelatihan', [$header, $row]), $this->kasubbag);

        $firstRun = $this->service->processCommitJob($preview['token'], $this->kasubbag);
        $this->assertSame('completed', $firstRun['status']);
        $this->assertDatabaseCount('trainings', 1);
        $this->assertDatabaseCount('employee_training', 1);

        // Panggilan fallback berulang mengembalikan hasil yang sudah selesai tanpa menulis ganda
        $secondRun = $this->service->fallbackToSync($preview['token'], $this->kasubbag);
        $this->assertSame('completed', $secondRun['status']);
        $this->assertDatabaseCount('trainings', 1);
        $this->assertDatabaseCount('employee_training', 1);
    }

    public function test_in_file_duplicate_participants_are_quarantined_and_commit_counts_match_database(): void
    {
        $empA = Employee::factory()->create(['nik' => '13004521', 'nama' => 'BUDI SANTOSO']);
        $empB = Employee::factory()->create(['nik' => '13004522', 'nama' => 'SITI RAHAYU']);
        $header = [
            'NIK', 'Judul Pelatihan', 'Jenis Pelatihan', 'Metode', 'Model Pembelajaran', 'Bidang Pelatihan',
            'Lokasi Pelatihan', 'Penyelenggara', 'Pembebanan', 'Pos RKAP', 'Kategori Program', 'Klasifikasi Sertifikasi',
            'Tanggal Mulai', 'Tanggal Akhir', 'Hari Belajar Efektif', 'Jam Belajar per Hari',
            'Biaya Pelatihan (Rp)', 'Biaya Tiket (Rp)', 'Nomor Surat', 'Tanggal Surat', 'Keterangan',
        ];
        $row1 = [
            $empA->nik, 'Audit Internal Sawit', 'Hard Competency', 'Offline', '10 - Offline Learning', 'TAN',
            'Pontianak', 'PTPN IV', 'NON LPP', '', 'Pembelajaran Wajib Korporat', '',
            '2026-07-05', '2026-07-06', 2, 8, 500000, 100000, 'SRT/DUP-1', '2026-07-01', '',
        ];
        $row2Duplicate = $row1;
        $row3 = [
            $empB->nik, 'Audit Internal Sawit', 'Hard Competency', 'Offline', '10 - Offline Learning', 'TAN',
            'Pontianak', 'PTPN IV', 'NON LPP', '', 'Pembelajaran Wajib Korporat', '',
            '2026-07-05', '2026-07-06', 2, 8, 500000, 100000, 'SRT/DUP-1', '2026-07-01', '',
        ];

        $preview = $this->service->preview(
            $this->makeExcelUpload('Data Pelatihan', [$header, $row1, $row2Duplicate, $row3]),
            $this->kasubbag
        );

        $this->assertSame(3, $preview['summary']['total_processed']);
        $this->assertSame(2, $preview['summary']['created']);
        $this->assertSame(0, $preview['summary']['updated']);
        $this->assertSame(1, $preview['summary']['skipped']);
        $this->assertSame(2, $preview['summary']['valid_count']);
        $this->assertSame(1, $preview['summary']['programs_count']);

        $failedPayload = $this->service->getOwnedFailedRows($preview['token'], $this->kasubbag->id);
        $failed = $failedPayload['errors'] ?? [];
        $this->assertCount(1, $failed);
        $this->assertSame(3, $failed[0]['row']);
        $this->assertStringContainsString('Duplikat kepesertaan', $failed[0]['errors'][0]);

        $commit = $this->service->commit($preview['token'], $this->kasubbag);

        $this->assertSame(2, $commit['created']);
        $this->assertSame(2, $commit['participants_created']);
        $this->assertSame(2, $commit['participants_saved']);
        $this->assertSame(1, $commit['skipped']);
        $this->assertDatabaseCount('trainings', 1);
        $this->assertDatabaseCount('employee_training', 2);

        $log = TrainingImportLog::query()->findOrFail($commit['log_id']);
        $this->assertSame(2, $log->participants_created);
        $this->assertSame(1, $log->skipped_count);
    }

    public function test_same_title_and_date_with_different_letter_or_vendor_do_not_collide(): void
    {
        $empA = Employee::factory()->create(['nik' => '13004521', 'nama' => 'BUDI SANTOSO']);
        $empB = Employee::factory()->create(['nik' => '13004522', 'nama' => 'SITI RAHAYU']);
        $header = [
            'NIK', 'Judul Pelatihan', 'Jenis Pelatihan', 'Metode', 'Model Pembelajaran', 'Bidang Pelatihan',
            'Lokasi Pelatihan', 'Penyelenggara', 'Pembebanan', 'Pos RKAP', 'Kategori Program', 'Klasifikasi Sertifikasi',
            'Tanggal Mulai', 'Tanggal Akhir', 'Hari Belajar Efektif', 'Jam Belajar per Hari',
            'Biaya Pelatihan (Rp)', 'Biaya Tiket (Rp)', 'Nomor Surat', 'Tanggal Surat', 'Keterangan',
        ];
        $batch1 = [
            $empA->nik, 'Pelatihan Batch Paralel', 'Hard Competency', 'Offline', '10 - Offline Learning', 'TAN',
            'Pontianak', 'PTPN IV', 'NON LPP', '', 'Pembelajaran Wajib Korporat', '',
            '2026-08-01', '2026-08-02', 2, 8, 500000, 0, 'SRT/B1', '2026-07-20', '',
        ];
        $batch2DiffLetter = [
            $empA->nik, 'Pelatihan Batch Paralel', 'Hard Competency', 'Offline', '10 - Offline Learning', 'TAN',
            'Pontianak', 'PTPN IV', 'NON LPP', '', 'Pembelajaran Wajib Korporat', '',
            '2026-08-01', '2026-08-02', 2, 8, 500000, 0, 'SRT/B2', '2026-07-20', '',
        ];
        $batch3DiffVendor = [
            $empB->nik, 'Pelatihan Batch Paralel', 'Hard Competency', 'Offline', '10 - Offline Learning', 'TAN',
            'Samarinda', 'LPP Agro', 'LPP', '', 'Pembelajaran Wajib Korporat', '',
            '2026-08-01', '2026-08-02', 2, 8, 750000, 0, 'SRT/B1', '2026-07-20', '',
        ];

        $file = $this->makeExcelUpload('Data Pelatihan', [$header, $batch1, $batch2DiffLetter, $batch3DiffVendor]);
        $preview = $this->service->preview($file, $this->kasubbag);

        $this->assertSame(3, $preview['summary']['programs_count']);
        $this->assertSame(3, $preview['summary']['created']);
        $this->assertSame(0, $preview['summary']['skipped']);

        $commit = $this->service->commit($preview['token'], $this->kasubbag);
        $this->assertSame(3, $commit['trainings_created']);
        $this->assertSame(3, $commit['participants_created']);
        $this->assertDatabaseCount('trainings', 3);
        $this->assertDatabaseCount('employee_training', 3);

        // Re-impor batch ke-4 dengan nomor surat berbeda tidak menabrak batch yang sudah ada
        $batch4NewLetter = [
            $empA->nik, 'Pelatihan Batch Paralel', 'Hard Competency', 'Offline', '10 - Offline Learning', 'TAN',
            'Pontianak', 'PTPN IV', 'NON LPP', '', 'Pembelajaran Wajib Korporat', '',
            '2026-08-01', '2026-08-02', 2, 8, 500000, 0, 'SRT/B4', '2026-07-20', '',
        ];
        $reimportPreview = $this->service->preview(
            $this->makeExcelUpload('Data Pelatihan', [$header, $batch1, $batch4NewLetter]),
            $this->kasubbag
        );

        $this->assertSame(1, $reimportPreview['summary']['unchanged']);
        $this->assertSame(1, $reimportPreview['summary']['created']);
        $this->assertSame(0, $reimportPreview['summary']['skipped']);
    }

    public function test_rich_text_cells_and_reimport_unchanged_idempotency_work_accurately(): void
    {
        $emp = Employee::factory()->create(['nik' => '13004521', 'nama' => 'BUDI SANTOSO']);
        $header = [
            'NIK', 'Judul Pelatihan', 'Jenis Pelatihan', 'Metode', 'Model Pembelajaran', 'Bidang Pelatihan',
            'Lokasi Pelatihan', 'Penyelenggara', 'Pembebanan', 'Pos RKAP', 'Kategori Program', 'Klasifikasi Sertifikasi',
            'Tanggal Mulai', 'Tanggal Akhir', 'Hari Belajar Efektif', 'Jam Belajar per Hari',
            'Biaya Pelatihan (Rp)', 'Biaya Tiket (Rp)', 'Nomor Surat', 'Tanggal Surat', 'Keterangan',
        ];

        $richTitle = new RichText;
        $richTitle->createTextRun('Pelatihan ');
        $richTitle->createTextRun('RichText Sawit');

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Data Pelatihan');
        $sheet->fromArray($header, null, 'A1');
        $sheet->fromArray([
            $emp->nik, '', 'Hard Competency', 'Offline', '10 - Offline Learning', 'TAN',
            'Pontianak', 'PTPN IV', 'NON LPP', '', 'Pembelajaran Wajib Korporat', '',
            '2026-09-10', '2026-09-11', 2, 8, 600000, 150000, 'SRT/RT-1', '2026-09-01', '',
        ], null, 'A2');
        $sheet->getCell('B2')->setValue($richTitle);

        $tmp = tempnam(sys_get_temp_dir(), 'tr_rt_').'.xlsx';
        (new Xlsx($spreadsheet))->save($tmp);
        $upload = new UploadedFile($tmp, 'rich_text_diklat.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        $firstPreview = $this->service->preview($upload, $this->kasubbag);
        $this->assertSame(1, $firstPreview['summary']['created']);
        $this->assertSame(0, $firstPreview['summary']['skipped']);

        $this->service->commit($firstPreview['token'], $this->kasubbag);
        $this->assertDatabaseHas('trainings', ['judul' => 'Pelatihan RichText Sawit']);

        $uploadReimport = new UploadedFile($tmp, 'rich_text_diklat.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
        $secondPreview = $this->service->preview($uploadReimport, $this->kasubbag);
        $this->assertSame(1, $secondPreview['summary']['unchanged']);
        $this->assertSame(0, $secondPreview['summary']['created']);
        $this->assertSame(0, $secondPreview['summary']['updated']);
        $this->assertSame(0, $secondPreview['summary']['skipped']);
        @unlink($tmp);
    }

    public function test_leading_zero_niks_indonesian_cross_month_and_typo_year_dates_and_decimal_currency_parse_accurately(): void
    {
        $empLeadingZero = Employee::factory()->create(['nik' => '04011883', 'nama' => 'SARI NOL DEPAN']);
        Employee::factory()->create(['nik' => '13004521', 'nama' => 'BUDI SANTOSO']);

        $headers = [
            'NO', 'N A M A', 'NIK', 'JABATAN', 'UNIT KERJA', 'LEVEL',
            'JUDUL PELATIHAN', 'LOKASI PELATIHAN', 'METODE PEMBELAJARAN', 'KATEGORI PEMBELAJARAN',
            'PEMBEBANAN', 'BULAN PELAKSANAAN', 'URUTAN BULAN', 'RKAP YANG DIGUNAKAN',
            'VENDOR PELATIHAN', 'TANGGAL PELAKSANAAN', 'JUMLAH HARI', 'JAM BELAJAR PER HARI',
            'JAM PEMBELAJARAN', 'JUMLAH ORANG', 'JUMLAH MAN HOURS', 'JENIS PELATIHAN',
            'TIKET PESERTA (Rp)', 'BIAYA PELATIHAN/KEGIATAN (Rp)', 'NOMOR SURAT', 'TANGGAL SURAT',
            'JENIS PELATIHAN', 'BIDANG PELATIHAN', 'METODE PELATIHAN', 'TAHUN PELAKSANAAN',
        ];

        $rowCrossMonth = [
            1, $empLeadingZero->nama, 4011883.0, 'Asisten', 'Kebun A', 'RM-3',
            'Cross Month Program', 'Pontianak', 'Soft Competency - Metode 10', '10 - Offline Learning',
            'NON LPP', 'Maret', 3, '', 'PTPN IV', '27 - 04 Maret 2026', 6, 8, 48, 1, 48,
            'Pembelajaran Wajib Korporat', 'Rp 150.000,00', '500.000,00', 'SRT/CM-1', '2026-02-20',
            'Soft Competency', 'TAN', 'Offline', 2026,
        ];

        $rowTypoYear = [
            2, 'BUDI SANTOSO', 13004521, 'Asisten', 'Kebun A', 'RM-3',
            'Typo Year Program', 'Pontianak', 'Soft Competency - Metode 10', '10 - Online Learning',
            'LPP', 'November', 11, '', 'LPP Agro', '16 - 21 November 2926', 6, 4, 24, 1, 24,
            'Pembelajaran Wajib Korporat', '250000.00', '0', 'SRT/TY-1', '2026-11-10',
            'Soft Competency', 'UMU', 'Online', 2026,
        ];

        $rowAmpersandAndBadNik = [
            3, 'BAD NIK', 12345, 'Asisten', 'Kebun A', 'RM-3',
            'Ampersand Program', 'Pontianak', 'Soft Competency - Metode 10', '10 - Offline Learning',
            'NON LPP', 'Februari', 2, '', 'PTPN IV', '06 & 11 Februari 2026', 2, 8, 16, 1, 16,
            'Pembelajaran Wajib Korporat', 0, 0, '', '', 'Soft Competency', 'TEK', 'Offline', 2026,
        ];

        $rowAmpersandValid = [
            4, 'BUDI SANTOSO', 13004521, 'Asisten', 'Kebun A', 'RM-3',
            'Ampersand Program', 'Pontianak', 'Soft Competency - Metode 10', '10 - Offline Learning',
            'NON LPP', 'Februari', 2, '', 'PTPN IV', '06 & 11 Februari 2026', 2, 8, 16, 1, 16,
            'Pembelajaran Wajib Korporat', 0, 0, '', '', 'Soft Competency', 'TEK', 'Offline', 2026,
        ];

        $preview = $this->service->preview(
            $this->makeExcelUpload('Diklat 2026', [$headers, $rowCrossMonth, $rowTypoYear, $rowAmpersandAndBadNik, $rowAmpersandValid]),
            $this->kasubbag
        );

        $this->assertSame(3, $preview['summary']['created']);
        $this->assertSame(1, $preview['summary']['skipped']);

        $commit = $this->service->commit($preview['token'], $this->kasubbag);
        $this->assertSame(3, $commit['trainings_created']);
        $this->assertSame(3, $commit['participants_created']);

        $crossTraining = Training::query()->where('judul', 'Cross Month Program')->firstOrFail();
        $this->assertSame('2026-02-27', $crossTraining->tanggal_mulai->format('Y-m-d'));
        $this->assertSame('2026-03-04', $crossTraining->tanggal_akhir->format('Y-m-d'));
        $this->assertSame(500000, $crossTraining->biaya_pelatihan);
        $this->assertSame(150000, $crossTraining->biaya_tiket_peserta);
        $this->assertTrue($crossTraining->employees()->where('employee_nik', '04011883')->exists());

        $typoTraining = Training::query()->where('judul', 'Typo Year Program')->firstOrFail();
        $this->assertSame('2026-11-16', $typoTraining->tanggal_mulai->format('Y-m-d'));
        $this->assertSame('2026-11-21', $typoTraining->tanggal_akhir->format('Y-m-d'));
        $this->assertSame(250000, $typoTraining->biaya_tiket_peserta);

        $ampTraining = Training::query()->where('judul', 'Ampersand Program')->firstOrFail();
        $this->assertSame('2026-02-06', $ampTraining->tanggal_mulai->format('Y-m-d'));
        $this->assertSame('2026-02-11', $ampTraining->tanggal_akhir->format('Y-m-d'));
    }

    public function test_canonical_consolidation_prevents_ping_pong_updates_and_quarantines_overlong_fields(): void
    {
        $empA = Employee::factory()->create(['nik' => '13004521', 'nama' => 'BUDI SANTOSO']);
        $empB = Employee::factory()->create(['nik' => '13004522', 'nama' => 'SITI RAHAYU']);
        $empC = Employee::factory()->create(['nik' => '13004523', 'nama' => 'ANDI WIJAYA']);

        $header = [
            'NIK', 'Judul Pelatihan', 'Jenis Pelatihan', 'Metode', 'Model Pembelajaran', 'Bidang Pelatihan',
            'Lokasi Pelatihan', 'Penyelenggara', 'Pembebanan', 'Pos RKAP', 'Kategori Program', 'Klasifikasi Sertifikasi',
            'Tanggal Mulai', 'Tanggal Akhir', 'Hari Belajar Efektif', 'Jam Belajar per Hari',
            'Biaya Pelatihan (Rp)', 'Biaya Tiket (Rp)', 'Nomor Surat', 'Tanggal Surat', 'Keterangan',
        ];

        $rowA = [
            $empA->nik, 'Virtue Program', 'Soft Competency', 'Online', '10 - Online Learning', 'UMU',
            'Unit Kerja', 'PTPN IV', 'NON LPP', 'RKAP KARPIM', 'Pembelajaran Wajib Korporat', '',
            '2026-07-30', '2026-07-30', 1, 4, 0, 0, 'SRT/V-1', '2026-07-25', '',
        ];
        // Baris peserta ke-2 di program yang sama memiliki RKAP & kategori berbeda pada sumber Excel
        $rowB = [
            $empB->nik, 'Virtue Program', 'Soft Competency', 'Online', '10 - Online Learning', 'UMU',
            'Unit Kerja', 'PTPN IV', 'NON LPP', 'RKAP KARPEL', 'Pembelajaran Akademi', '',
            '2026-07-30', '2026-07-30', 1, 4, 0, 0, 'SRT/V-1', '2026-07-25', 'Catatan Pertama Non-Kosong',
        ];

        $firstPreview = $this->service->preview(
            $this->makeExcelUpload('Data Pelatihan', [$header, $rowA, $rowB]),
            $this->kasubbag
        );
        $this->assertSame(2, $firstPreview['summary']['created']);
        $this->service->commit($firstPreview['token'], $this->kasubbag);

        // Re-upload berkas identik tidak boleh memicu ping-pong update
        $reimport = $this->service->preview(
            $this->makeExcelUpload('Data Pelatihan', [$header, $rowA, $rowB]),
            $this->kasubbag
        );
        $this->assertSame(0, $reimport['summary']['updated']);
        $this->assertSame(2, $reimport['summary']['unchanged']);

        // Menambahkan peserta ke-3 pada program yang sama tanpa mengubah atribut program tidak boleh menaikkan trainings_updated
        $rowC = [
            $empC->nik, 'Virtue Program', 'Soft Competency', 'Online', '10 - Online Learning', 'UMU',
            'Unit Kerja', 'PTPN IV', 'NON LPP', 'RKAP KARPIM', 'Pembelajaran Wajib Korporat', '',
            '2026-07-30', '2026-07-30', 1, 4, 0, 0, 'SRT/V-1', '2026-07-25', 'Catatan Pertama Non-Kosong',
        ];
        $addParticipantPreview = $this->service->preview(
            $this->makeExcelUpload('Data Pelatihan', [$header, $rowC]),
            $this->kasubbag
        );
        $this->assertSame(1, $addParticipantPreview['summary']['created']);
        $addCommit = $this->service->commit($addParticipantPreview['token'], $this->kasubbag);
        $this->assertSame(0, $addCommit['trainings_updated']);
        $this->assertSame(1, $addCommit['participants_created']);

        // Baris melebihi 255 karakter harus dikarantina ke Baris Terkendala pada tahap pratinjau
        $overlongRow = [
            $empA->nik, str_repeat('X', 260), 'Soft Competency', 'Online', '10 - Online Learning', 'UMU',
            'Unit Kerja', 'PTPN IV', 'NON LPP', '', 'Pembelajaran Wajib Korporat', '',
            '2026-07-30', '2026-07-30', 1, 4, 0, 0, '', '', '',
        ];
        $overlongPreview = $this->service->preview(
            $this->makeExcelUpload('Data Pelatihan', [$header, $overlongRow]),
            $this->kasubbag
        );
        $this->assertSame(0, $overlongPreview['summary']['created']);
        $this->assertSame(1, $overlongPreview['summary']['skipped']);
        $failed = $this->service->getOwnedFailedRows($overlongPreview['token'], $this->kasubbag->id);
        $this->assertStringContainsString('255 karakter', $failed['errors'][0]['errors'][0]);
    }

    public function test_imported_default_duration_recalculates_on_edit_and_blank_costs_preserve_global_cost_with_rollback(): void
    {
        $empA = Employee::factory()->create(['nik' => '13004521', 'nama' => 'BUDI SANTOSO']);
        $empB = Employee::factory()->create(['nik' => '13004522', 'nama' => 'SITI RAHAYU']);

        $header = [
            'NIK', 'Judul Pelatihan', 'Jenis Pelatihan', 'Metode', 'Model Pembelajaran', 'Bidang Pelatihan',
            'Lokasi Pelatihan', 'Penyelenggara', 'Pembebanan', 'Pos RKAP', 'Kategori Program', 'Klasifikasi Sertifikasi',
            'Tanggal Mulai', 'Tanggal Akhir', 'Hari Belajar Efektif', 'Jam Belajar per Hari',
            'Biaya Pelatihan (Rp)', 'Biaya Tiket (Rp)', 'Nomor Surat', 'Tanggal Surat', 'Keterangan',
        ];

        // 1. Impor program baru dengan biaya pelatihan kosong (tidak menimpa) dan durasi bawaan 2 hari x 4 jam = 8 MH
        $rowDefault = [
            $empA->nik, 'Pelatihan Durasi Dinamis', 'Hard Competency', 'Offline', '10 - Offline Learning', 'TAN',
            'Pontianak', 'PTPN IV', 'NON LPP', '', 'Pembelajaran Wajib Korporat', '',
            '2026-10-01', '2026-10-02', 2, 4, '', '', 'SRT/DUR-1', '2026-09-20', '',
        ];
        $previewDur = $this->service->preview(
            $this->makeExcelUpload('Data Pelatihan', [$header, $rowDefault]),
            $this->kasubbag
        );
        $this->service->commit($previewDur['token'], $this->kasubbag);

        $durTraining = Training::query()->where('judul', 'Pelatihan Durasi Dinamis')->firstOrFail();
        $pivotDur = DB::table('employee_training')->where('training_id', $durTraining->id)->first();
        $this->assertNull($pivotDur->jumlah_hari);
        $this->assertNull($pivotDur->jam_belajar_per_hari);
        $this->assertSame(8, (int) $durTraining->jumlah_man_hours);

        // Mengubah jam belajar program lewat TrainingService::update() harus ikut menghitung ulang Man Hours
        app(TrainingService::class)->update($durTraining, [
            'judul' => $durTraining->judul,
            'jenis' => $durTraining->jenis,
            'metode' => $durTraining->metode,
            'bidang_pelatihan' => $durTraining->bidang_pelatihan,
            'tanggal_mulai' => '2026-10-01',
            'tanggal_akhir' => '2026-10-02',
            'jumlah_hari' => 2,
            'jam_belajar_per_hari' => 8,
            'biaya_pelatihan' => 0,
            'biaya_tiket_peserta' => 0,
            'penyelenggara' => $durTraining->penyelenggara,
        ]);
        $this->assertSame(16, (int) $durTraining->fresh()->jumlah_man_hours);

        // 2. Pelatihan manual dengan biaya global Rp 10.000.000 tidak boleh tertimpa Rp 0 saat sel biaya dikosongkan
        $manualTraining = Training::create([
            'judul' => 'Pelatihan Global Manual',
            'jenis' => 'Hard Competency',
            'metode' => 'Offline',
            'tanggal_mulai' => '2026-11-01',
            'tanggal_akhir' => '2026-11-02',
            'biaya_pelatihan' => 10000000,
            'biaya_tiket_peserta' => 2000000,
            'penyelenggara' => 'PTPN IV',
            'nomor_surat' => 'SRT/MAN-1',
            'bidang_pelatihan' => 'TAN',
            'jam_belajar_per_hari' => 8,
            'jumlah_man_hours' => 0,
        ]);

        $rowBlankCost = [
            $empA->nik, 'Pelatihan Global Manual', 'Hard Competency', 'Offline', '10 - Offline Learning', 'TAN',
            'Pontianak', 'PTPN IV', 'NON LPP', '', 'Pembelajaran Wajib Korporat', '',
            '2026-11-01', '2026-11-02', 2, 8, '', '', 'SRT/MAN-1', '2026-10-20', '',
        ];
        $blankPreview = $this->service->preview(
            $this->makeExcelUpload('Data Pelatihan', [$header, $rowBlankCost]),
            $this->kasubbag
        );
        $this->service->commit($blankPreview['token'], $this->kasubbag);

        $manualTraining->refresh();
        $this->assertSame(10000000, (int) $manualTraining->biaya_pelatihan);
        $this->assertSame(2000000, (int) $manualTraining->biaya_tiket_peserta);

        // 3. Impor peserta dengan biaya eksplisit memperbarui biaya pelatihan lalu rollback memulihkan Rp 10.000.000
        $rowExplicitCost = [
            $empB->nik, 'Pelatihan Global Manual', 'Hard Competency', 'Offline', '10 - Offline Learning', 'TAN',
            'Pontianak', 'PTPN IV', 'NON LPP', '', 'Pembelajaran Wajib Korporat', '',
            '2026-11-01', '2026-11-02', 2, 8, 3000000, 500000, 'SRT/MAN-1', '2026-10-20', '',
        ];
        $explicitPreview = $this->service->preview(
            $this->makeExcelUpload('Data Pelatihan', [$header, $rowExplicitCost]),
            $this->kasubbag
        );
        $explicitCommit = $this->service->commit($explicitPreview['token'], $this->kasubbag);
        $manualTraining->refresh();
        $this->assertSame(3000000, (int) $manualTraining->biaya_pelatihan);
        $this->assertSame(500000, (int) $manualTraining->biaya_tiket_peserta);

        $log = TrainingImportLog::query()->findOrFail($explicitCommit['log_id']);
        $this->service->rollback($log, $this->kasubbag, 'Mengembalikan biaya global pelatihan ke kondisi semula.');

        $manualTraining->refresh();
        $this->assertSame(10000000, (int) $manualTraining->biaya_pelatihan);
        $this->assertSame(2000000, (int) $manualTraining->biaya_tiket_peserta);
    }

    public function test_rollback_blocks_when_records_were_modified_after_import(): void
    {
        $emp = Employee::factory()->create(['nik' => '13004521', 'nama' => 'BUDI SANTOSO']);
        $header = [
            'NIK', 'Judul Pelatihan', 'Jenis Pelatihan', 'Metode', 'Model Pembelajaran', 'Bidang Pelatihan',
            'Lokasi Pelatihan', 'Penyelenggara', 'Pembebanan', 'Pos RKAP', 'Kategori Program', 'Klasifikasi Sertifikasi',
            'Tanggal Mulai', 'Tanggal Akhir', 'Hari Belajar Efektif', 'Jam Belajar per Hari',
            'Biaya Pelatihan (Rp)', 'Biaya Tiket (Rp)', 'Nomor Surat', 'Tanggal Surat', 'Keterangan',
        ];
        $row = [
            $emp->nik, 'Workshop Fingerprint Guard', 'Hard Competency', 'Offline', '10 - Offline Learning', 'TAN',
            'Pontianak', 'PTPN IV', 'NON LPP', '', 'Pembelajaran Wajib Korporat', '',
            '2026-12-01', '2026-12-02', 2, 8, 500000, 100000, 'SRT/FP-1', '2026-11-20', '',
        ];

        $preview = $this->service->preview($this->makeExcelUpload('Data Pelatihan', [$header, $row]), $this->kasubbag);
        $commit = $this->service->commit($preview['token'], $this->kasubbag);
        $log = TrainingImportLog::query()->findOrFail($commit['log_id']);

        // Ubah data pelatihan pasca-impor agar sidik jari pasca-impor tidak lagi cocok
        Training::query()->where('judul', 'Workshop Fingerprint Guard')->update(['lokasi_pelatihan' => 'Balikpapan']);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('telah diubah setelah impor ini');

        try {
            $this->service->rollback($log, $this->kasubbag, 'Mencoba pembatalan setelah diubah manual.');
        } finally {
            $this->assertDatabaseHas('trainings', ['judul' => 'Workshop Fingerprint Guard', 'lokasi_pelatihan' => 'Balikpapan']);
            $this->assertSame(TrainingImportLog::STATUS_COMPLETED, $log->fresh()->status);
        }
    }

    public function test_prefixed_openxml_namespaces_iso8601_dates_and_whitespace_keys_merge_cleanly(): void
    {
        $empA = Employee::factory()->create(['nik' => '13004521', 'nama' => 'BUDI SANTOSO']);
        $empB = Employee::factory()->create(['nik' => '13004522', 'nama' => 'SITI RAHAYU']);

        $tmp = tempnam(sys_get_temp_dir(), 'tr_ns_').'.xlsx';
        $zip = new \ZipArchive;
        $zip->open($tmp, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?><x:workbook xmlns:x="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><x:sheets><x:sheet name="Data Pelatihan" sheetId="1" r:id="rId1"/></x:sheets></x:workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?><pr:Relationships xmlns:pr="http://schemas.openxmlformats.org/package/2006/relationships"><pr:Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="/xl/worksheets/sheet1.xml"/></pr:Relationships>');
        $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0" encoding="UTF-8"?><x:worksheet xmlns:x="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><x:sheetData>'
            .'<x:row r="1">'
            .'<x:c r="A1" t="inlineStr"><x:is><x:t>NIK</x:t></x:is></x:c>'
            .'<x:c r="B1" t="inlineStr"><x:is><x:t>Judul Pelatihan</x:t></x:is></x:c>'
            .'<x:c r="C1" t="inlineStr"><x:is><x:t>Jenis Pelatihan</x:t></x:is></x:c>'
            .'<x:c r="D1" t="inlineStr"><x:is><x:t>Metode</x:t></x:is></x:c>'
            .'<x:c r="E1" t="inlineStr"><x:is><x:t>Bidang Pelatihan</x:t></x:is></x:c>'
            .'<x:c r="F1" t="inlineStr"><x:is><x:t>Penyelenggara</x:t></x:is></x:c>'
            .'<x:c r="G1" t="inlineStr"><x:is><x:t>Tanggal Mulai</x:t></x:is></x:c>'
            .'<x:c r="H1" t="inlineStr"><x:is><x:t>Tanggal Akhir</x:t></x:is></x:c>'
            .'<x:c r="I1" t="inlineStr"><x:is><x:t>Jam Belajar per Hari</x:t></x:is></x:c>'
            .'</x:row>'
            .'<x:row r="2">'
            .'<x:c r="A2" t="inlineStr"><x:is><x:t>'.$empA->nik.'</x:t></x:is></x:c>'
            .'<x:c r="B2" t="inlineStr"><x:is><x:t>Workshop  Spasi   Ganda</x:t></x:is></x:c>'
            .'<x:c r="C2" t="inlineStr"><x:is><x:t>Hard Competency</x:t></x:is></x:c>'
            .'<x:c r="D2" t="inlineStr"><x:is><x:t>Offline</x:t></x:is></x:c>'
            .'<x:c r="E2" t="inlineStr"><x:is><x:t>TAN</x:t></x:is></x:c>'
            .'<x:c r="F2" t="inlineStr"><x:is><x:t>PT   LPP   Agro</x:t></x:is></x:c>'
            .'<x:c r="G2" t="d"><x:v>2026-04-23T00:00:00Z</x:v></x:c>'
            .'<x:c r="H2" t="d"><x:v>2026-04-24T00:00:00Z</x:v></x:c>'
            .'<x:c r="I2"><x:v>8</x:v></x:c>'
            .'</x:row>'
            .'<x:row r="3">'
            .'<x:c r="A3" t="inlineStr"><x:is><x:t>'.$empB->nik.'</x:t></x:is></x:c>'
            .'<x:c r="B3" t="inlineStr"><x:is><x:t>Workshop Spasi Ganda</x:t></x:is></x:c>'
            .'<x:c r="C3" t="inlineStr"><x:is><x:t>Hard Competency</x:t></x:is></x:c>'
            .'<x:c r="D3" t="inlineStr"><x:is><x:t>Offline</x:t></x:is></x:c>'
            .'<x:c r="E3" t="inlineStr"><x:is><x:t>TAN</x:t></x:is></x:c>'
            .'<x:c r="F3" t="inlineStr"><x:is><x:t>PT LPP Agro</x:t></x:is></x:c>'
            .'<x:c r="G3" t="d"><x:v>2026-04-23T00:00:00Z</x:v></x:c>'
            .'<x:c r="H3" t="d"><x:v>2026-04-24T00:00:00Z</x:v></x:c>'
            .'<x:c r="I3"><x:v>8</x:v></x:c>'
            .'</x:row>'
            .'</x:sheetData></x:worksheet>');
        $zip->close();

        try {
            $upload = new UploadedFile($tmp, 'prefixed.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
            $preview = $this->service->preview($upload, $this->kasubbag);

            $this->assertSame(1, $preview['summary']['programs_count']);
            $this->assertSame(2, $preview['summary']['created']);
            $this->assertSame(0, $preview['summary']['skipped']);

            $commit = $this->service->commit($preview['token'], $this->kasubbag);
            $this->assertSame(1, $commit['trainings_created']);
            $this->assertSame(2, $commit['participants_created']);
            $saved = Training::query()->firstOrFail();
            $this->assertSame('2026-04-23', $saved->tanggal_mulai->format('Y-m-d'));
        } finally {
            @unlink($tmp);
        }
    }

    public function test_bulk_chunked_insert_batched_upsert_preserves_certificates_and_supports_rollback(): void
    {
        $employees = Employee::factory()->count(605)->create([
            'jabatan' => 'Asisten Tanaman',
            'unit_kerja' => 'Kebun Inti',
            'level' => 'Karpim',
            'rm_level' => 'RM-3',
        ]);

        $now = now()->format('Y-m-d H:i:s');
        $historyRows = [];
        foreach ($employees as $emp) {
            $historyRows[] = [
                'employee_nik' => $emp->nik,
                'jabatan' => 'Asisten Tanaman',
                'unit_kerja' => 'Kebun Inti',
                'level' => 'Karpim',
                'tmt_awal' => '2025-01-01',
                'tmt_akhir' => null,
                'status_penugasan' => 'Definitif',
                'jenis_mutasi' => 'PENUGASAN',
                'sumber' => 'data_awal',
                'is_applied' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        foreach (array_chunk($historyRows, 500) as $chunk) {
            DB::table('job_histories')->insert($chunk);
        }

        $header = [
            'NIK',
            'Judul Pelatihan',
            'Jenis Pelatihan',
            'Metode',
            'Bidang Pelatihan',
            'Penyelenggara',
            'Tanggal Mulai',
            'Tanggal Akhir',
            'Jam Belajar per Hari',
            'Biaya Pelatihan (Rp)',
            'Biaya Tiket (Rp)',
        ];

        $initialRows = [$header];
        $updateRows = [$header];

        foreach ($employees->values() as $idx => $emp) {
            $programNumber = ($idx % 3) + 1;
            $initialRows[] = [
                $emp->nik,
                "Program Massal {$programNumber}",
                'Hard Competency',
                'Offline',
                'TAN',
                'PT LPP Agro Nusantara',
                '2026-05-10',
                '2026-05-11',
                8,
                100000,
                50000,
            ];
            $updateRows[] = [
                $emp->nik,
                "Program Massal {$programNumber}",
                'Hard Competency',
                'Offline',
                'TAN',
                'PT LPP Agro Nusantara',
                '2026-05-10',
                '2026-05-11',
                8,
                200000,
                75000,
            ];
        }

        $upload1 = $this->makeExcelUpload('Pelatihan', $initialRows, 0, 'bulk_create.xlsx');
        $upload2 = $this->makeExcelUpload('Pelatihan', $updateRows, 0, 'bulk_update.xlsx');

        try {
            // 1. Batch insert 605 peserta di 3 program (> PIVOT_INSERT_CHUNK = 500)
            $preview1 = $this->service->preview($upload1, $this->kasubbag);
            $this->assertSame(3, $preview1['summary']['programs_count']);
            $this->assertSame(605, $preview1['summary']['created']);
            $this->assertSame(0, $preview1['summary']['skipped']);

            $commit1 = $this->service->commit($preview1['token'], $this->kasubbag);
            $this->assertSame(3, $commit1['trainings_created']);
            $this->assertSame(605, $commit1['participants_created']);
            $this->assertSame(605, DB::table('employee_training')->count());

            // Tandai sertifikat yang sudah diunggah pada salah satu peserta agar tidak tertimpa oleh upsert
            $sampleEmp = $employees->first();
            DB::table('employee_training')
                ->where('employee_nik', $sampleEmp->nik)
                ->update(['sertifikat' => 'trainings/certificates/preserved-cert.pdf']);

            // 2. Batch upsert 605 peserta dengan biaya baru (> PIVOT_INSERT_CHUNK = 500)
            $preview2 = $this->service->preview($upload2, $this->kasubbag);
            $this->assertSame(605, $preview2['summary']['updated']);
            $this->assertSame(0, $preview2['summary']['created']);

            $commit2 = $this->service->commit($preview2['token'], $this->kasubbag);
            $this->assertSame(605, $commit2['participants_updated']);
            $this->assertSame(605, DB::table('employee_training')->where('biaya_pelatihan', 200000)->where('biaya_tiket', 75000)->count());
            $this->assertDatabaseHas('employee_training', [
                'employee_nik' => $sampleEmp->nik,
                'sertifikat' => 'trainings/certificates/preserved-cert.pdf',
                'biaya_pelatihan' => 200000,
                'biaya_tiket' => 75000,
            ]);

            $program1 = Training::query()->where('judul', 'Program Massal 1')->firstOrFail();
            $program1Count = $program1->employees()->count();
            $this->assertSame($program1Count * 200000, (int) $program1->biaya_pelatihan);
            $this->assertSame($program1Count * 75000, (int) $program1->biaya_tiket_peserta);
            $this->assertSame($program1Count * 16, (int) $program1->jumlah_man_hours);

            // 3. Rollback batch kedua harus mengembalikan biaya semula (605 peserta + 3 program) & menjaga sertifikat
            $log2 = TrainingImportLog::query()->findOrFail($commit2['log_id']);
            $rollback = $this->service->rollback($log2, $this->kasubbag, 'Menguji pembatalan batch update massal 605 peserta.', ImportBatchHelper::CONFIRMATION_WORD);
            $this->assertSame(608, $rollback['restored']);
            $this->assertSame(605, DB::table('employee_training')->where('biaya_pelatihan', 100000)->where('biaya_tiket', 50000)->count());
            $this->assertDatabaseHas('employee_training', [
                'employee_nik' => $sampleEmp->nik,
                'sertifikat' => 'trainings/certificates/preserved-cert.pdf',
                'biaya_pelatihan' => 100000,
                'biaya_tiket' => 50000,
            ]);
        } finally {
            @unlink($upload1->getRealPath());
            @unlink($upload2->getRealPath());
        }
    }
}
