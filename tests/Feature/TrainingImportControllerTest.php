<?php

namespace Tests\Feature;

use App\Exports\TrainingImportFailedExport;
use App\Exports\TrainingImportSummaryExport;
use App\Exports\TrainingTemplateExport;
use App\Models\Employee;
use App\Models\MasterAuditLog;
use App\Models\Training;
use App\Models\TrainingImportLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * SUT: App\Http\Controllers\Admin\TrainingImportController (RBAC pelatihan.manage, template, preview, commit, unduhan, rollback).
 */
class TrainingImportControllerTest extends TestCase
{
    use RefreshDatabase;

    private User $kasubbag;

    private User $kabag;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->kasubbag = User::factory()->create(['role' => 'kasubbag_sdm']);
        $this->kabag = User::factory()->create(['role' => 'kabag_sdm']);
        $this->user = User::factory()->create(['role' => 'user']);
    }

    private function sampleUpload(string $nik = '13004521'): UploadedFile
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray([
            'NIK', 'Judul Pelatihan', 'Jenis Pelatihan', 'Metode', 'Model Pembelajaran', 'Bidang Pelatihan',
            'Lokasi Pelatihan', 'Penyelenggara', 'Pembebanan', 'Pos RKAP', 'Kategori Program', 'Klasifikasi Sertifikasi',
            'Tanggal Mulai', 'Tanggal Akhir', 'Hari Belajar Efektif', 'Jam Belajar per Hari',
            'Biaya Pelatihan (Rp)', 'Biaya Tiket (Rp)', 'Nomor Surat', 'Tanggal Surat', 'Keterangan',
        ], null, 'A1');
        $sheet->fromArray([
            $nik, 'Workshop Agronomi', 'Hard Competency', 'Offline', '10 - Offline Learning', 'TAN',
            'Pontianak', 'PTPN IV', 'NON LPP', '', 'Pembelajaran Wajib Korporat', '',
            '2026-05-04', '2026-05-05', 2, 8, 1000000, 0, 'SRT/10/2026', '2026-05-01', '',
        ], null, 'A2');

        $tmp = tempnam(sys_get_temp_dir(), 'tr_ctrl_').'.xlsx';
        (new Xlsx($spreadsheet))->save($tmp);

        return new UploadedFile($tmp, 'pelatihan.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    public function test_rbac_restricts_training_import_strictly_to_pelatihan_manage(): void
    {
        foreach ([$this->kabag, $this->user] as $actor) {
            $this->actingAs($actor)->get(route('admin.trainings.import'))->assertForbidden();
            $this->actingAs($actor)->get(route('admin.trainings.import.template'))->assertForbidden();
            $this->actingAs($actor)->get(route('admin.trainings.import.batches.index'))->assertForbidden();
            $this->actingAs($actor)->post(route('admin.trainings.import.preview'))->assertForbidden();
            $this->actingAs($actor)->get(route('admin.trainings.import.status', ['token' => '00000000-0000-4000-8000-000000000001']))->assertForbidden();
        }
    }

    public function test_import_page_renders_async_modal_and_status_endpoint_enforces_ownership_and_sync_fallback(): void
    {
        Employee::factory()->create(['nik' => '13004521']);
        $otherKasubbag = User::factory()->create(['role' => 'kasubbag_sdm']);

        $this->actingAs($this->kasubbag)
            ->get(route('admin.trainings.import'))
            ->assertOk()
            ->assertSee('Pemrosesan Antrean Latar Belakang')
            ->assertSee(route('admin.trainings.import.template'), false)
            ->assertDontSee(route('admin.employees.downloadTemplate'), false)
            ->assertSee('Maks. 20MB');

        $previewRes = $this->actingAs($this->kasubbag)
            ->postJson(route('admin.trainings.import.preview'), ['import_file' => $this->sampleUpload('13004521')])
            ->assertOk();
        $token = $previewRes->json('token');

        // Pengelola lain tidak dapat memicu atau mengintip sesi impor pengguna lain
        $this->actingAs($otherKasubbag)
            ->getJson(route('admin.trainings.import.status', ['token' => $token, 'fallback_sync' => 1]))
            ->assertNotFound();

        // Pemilik sesi dapat menyelesaikan via fallback_sync dan memantau status completed
        $this->actingAs($this->kasubbag)
            ->getJson(route('admin.trainings.import.status', ['token' => $token, 'fallback_sync' => 1]))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('status', 'completed')
            ->assertJsonPath('summary.trainings_created', 1);

        $this->actingAs($this->kasubbag)
            ->getJson(route('admin.trainings.import.status', ['token' => $token]))
            ->assertOk()
            ->assertJsonPath('status', 'completed');
    }

    public function test_kasubbag_can_download_template_preview_commit_download_reports_and_rollback(): void
    {
        Employee::factory()->create(['nik' => '13004521']);

        $this->actingAs($this->kasubbag)->get(route('admin.trainings.import'))->assertOk();
        $this->actingAs($this->kasubbag)->get(route('admin.trainings.import.template'))->assertOk();

        $previewRes = $this->actingAs($this->kasubbag)
            ->postJson(route('admin.trainings.import.preview'), ['import_file' => $this->sampleUpload('13004521')]);

        $previewRes->assertOk()->assertJsonPath('success', true)->assertJsonPath('summary.created', 1);
        $token = $previewRes->json('token');

        $commitRes = $this->actingAs($this->kasubbag)
            ->postJson(route('admin.trainings.import.commit'), ['token' => $token]);

        $commitRes->assertOk()->assertJsonPath('success', true)->assertJsonPath('summary.trainings_created', 1);
        $this->assertDatabaseCount('trainings', 1);

        $this->actingAs($this->kasubbag)
            ->post(route('admin.trainings.import.downloadReport'), ['token' => $token])
            ->assertOk();

        $this->actingAs($this->kasubbag)
            ->post(route('admin.trainings.import.downloadFailed'), ['token' => $token])
            ->assertOk();

        $downloadLogs = MasterAuditLog::where('action', 'training.import_report_downloaded')->get();
        $this->assertCount(2, $downloadLogs);
        $this->assertEqualsCanonicalizing(['baris_terkendala', 'rekap_impor'], $downloadLogs->pluck('new_values.jenis')->all());
        $rekapLog = $downloadLogs->firstWhere('new_values.jenis', 'rekap_impor');
        $this->assertSame(1, $rekapLog->new_values['jumlah_baris']);
        $this->assertStringNotContainsString('13004521', json_encode($downloadLogs->toArray()));

        $log = TrainingImportLog::firstOrFail();

        $this->actingAs($this->kasubbag)
            ->get(route('admin.trainings.import.batches.index'))
            ->assertOk()
            ->assertSee($log->file_name)
            ->assertSee('Lihat Detail')
            ->assertSee(route('admin.trainings.import.batches.show', $log));

        $this->actingAs($this->kasubbag)
            ->get(route('admin.trainings.import.batches.index', ['search' => 'pelatihan  xlsx']))
            ->assertOk()
            ->assertSee($log->file_name);

        $this->actingAs($this->kasubbag)
            ->get(route('admin.trainings.import.batches.index', ['search' => 'pelatihan tidak-ada']))
            ->assertOk()
            ->assertDontSee($log->file_name);

        $this->actingAs($this->kasubbag)
            ->get(route('admin.trainings.import.batches.show', $log))
            ->assertOk()
            ->assertSee('Impor #'.$log->id)
            ->assertSee('Ringkasan Hasil')
            ->assertSee('Jejak Keputusan')
            ->assertSee('Verifikasi Berkas')
            ->assertSee('Siap dibatalkan.')
            ->assertSee('Batalkan Impor');

        $this->actingAs($this->kasubbag)
            ->post(route('admin.trainings.import.batches.rollback', $log), ['reason' => 'Pembatalan uji coba impor pelatihan'])
            ->assertRedirect(route('admin.trainings.import.batches.show', $log))
            ->assertSessionHas('success');

        $this->assertSame(0, Training::count());
    }

    public function test_generated_template_meets_enterprise_standards_and_passes_roundtrip_preview(): void
    {
        Employee::factory()->create(['nik' => '13004521', 'nama' => 'BUDI SANTOSO']);

        $book = app(TrainingTemplateExport::class)->build($this->kasubbag);

        $props = $book->getProperties();
        $this->assertSame('PT Perkebunan Nusantara IV (Persero) Regional V', $props->getCompany());
        $this->assertSame('HRIS Import Template', $props->getCategory());
        $this->assertSame(['Data Pelatihan', 'Referensi Master Data'], $book->getSheetNames());

        $dataSheet = $book->getSheet(0);
        $refSheet = $book->getSheet(1);

        $this->assertSame('A2', $dataSheet->getFreezePane());
        $this->assertSame('A1:U1', $dataSheet->getAutoFilter()->getRange());
        $this->assertSame('2F8250', strtoupper($dataSheet->getStyle('A1')->getFill()->getStartColor()->getRGB()));
        $this->assertSame(DataType::TYPE_STRING, $dataSheet->getCell('A2')->getDataType());
        $this->assertSame('13004521', $dataSheet->getCell('A2')->getValue());
        $this->assertSame(NumberFormat::FORMAT_TEXT, $dataSheet->getStyle('A2')->getNumberFormat()->getFormatCode());

        foreach (['A1', 'B1', 'M1'] as $coord) {
            $rich = $dataSheet->getCell($coord)->getValue();
            $this->assertInstanceOf(RichText::class, $rich);
            $runs = $rich->getRichTextElements();
            $star = end($runs);
            $this->assertSame('*', $star->getText());
            $this->assertSame('EF4444', strtoupper($star->getFont()->getColor()->getRGB()));
        }

        foreach (['M2', 'N2', 'T2'] as $dateCoord) {
            $this->assertSame(NumberFormat::FORMAT_DATE_YYYYMMDD, $dataSheet->getStyle($dateCoord)->getNumberFormat()->getFormatCode());
        }

        $this->assertSame('1E293B', strtoupper($refSheet->getStyle('A1')->getFill()->getStartColor()->getRGB()));
        foreach (['C2', 'D2', 'E2', 'F2', 'I2', 'J2', 'K2', 'L2'] as $dropdownCoord) {
            $this->assertStringContainsString(
                "'Referensi Master Data'!",
                $dataSheet->getCell($dropdownCoord)->getDataValidation()->getFormula1(),
                "Dropdown {$dropdownCoord} harus merujuk ke Referensi Master Data",
            );
        }

        // Round-trip upload of the generated template (tests RichText + '*' header parsing in TrainingImportService)
        $tmp = tempnam(sys_get_temp_dir(), 'tr_tpl_').'.xlsx';
        (new Xlsx($book))->save($tmp);
        $upload = new UploadedFile($tmp, 'template_pelatihan.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        $this->actingAs($this->kasubbag)
            ->postJson(route('admin.trainings.import.preview'), ['import_file' => $upload])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('summary.created', 1)
            ->assertJsonPath('summary.skipped', 0);

        @unlink($tmp);
    }

    public function test_import_failed_and_summary_exports_follow_confidential_standards(): void
    {
        $failedExport = new TrainingImportFailedExport([[
            'row' => '=2',
            'nik' => '00134521',
            'nama' => '@Nama',
            'judul' => '+Judul',
            'errors' => ['-invalid'],
        ]], user: $this->kasubbag);
        $failedResponse = $failedExport->download();
        ob_start();
        $failedResponse->sendContent();
        $failedBinary = (string) ob_get_clean();

        $tmpFailed = tempnam(sys_get_temp_dir(), 'tr_fail_').'.xlsx';
        file_put_contents($tmpFailed, $failedBinary);
        $failedBook = IOFactory::load($tmpFailed);
        $failedSheet = $failedBook->getActiveSheet();
        $this->assertSame('PT Perkebunan Nusantara IV (Persero) Regional V', $failedBook->getProperties()->getCompany());
        $this->assertSame('A2', $failedSheet->getFreezePane());
        $this->assertSame('991B1B', strtoupper($failedSheet->getStyle('A1')->getFill()->getStartColor()->getRGB()));
        $this->assertSame("'=2", $failedSheet->getCell('A2')->getValue());
        $this->assertSame(DataType::TYPE_STRING, $failedSheet->getCell('B2')->getDataType());
        $this->assertSame('00134521', $failedSheet->getCell('B2')->getValue());
        $this->assertStringContainsString('UU PDP No. 27/2022', $failedSheet->getHeaderFooter()->getOddFooter());
        @unlink($tmpFailed);

        $summaryExport = new TrainingImportSummaryExport([
            'file_name' => '=SUM(A1).xlsx',
            'format_label' => 'Template Baku',
            'actor' => '+Operator',
            'committed_at' => '07 Des 2026 15:00 WIB',
            'summary' => ['trainings_created' => 1],
            'errors' => [['row' => '+3', 'nik' => '00999999', 'nama' => '@Nama', 'judul' => '=Cmd', 'errors' => ['-bad']]],
        ], user: $this->kasubbag);
        $summaryResponse = $summaryExport->download();
        ob_start();
        $summaryResponse->sendContent();
        $summaryBinary = (string) ob_get_clean();

        $tmpSum = tempnam(sys_get_temp_dir(), 'tr_sum_').'.xlsx';
        file_put_contents($tmpSum, $summaryBinary);
        $sumBook = IOFactory::load($tmpSum);
        $this->assertSame('PT Perkebunan Nusantara IV (Persero) Regional V', $sumBook->getProperties()->getCompany());
        $this->assertSame("'=SUM(A1).xlsx", $sumBook->getSheet(0)->getCell('B3')->getValue());
        $this->assertSame('2F8250', strtoupper($sumBook->getSheet(0)->getStyle('A8')->getFill()->getStartColor()->getRGB()));
        $this->assertSame('991B1B', strtoupper($sumBook->getSheet(1)->getStyle('A1')->getFill()->getStartColor()->getRGB()));
        $this->assertSame("'+3", $sumBook->getSheet(1)->getCell('A2')->getValue());
        $this->assertSame(DataType::TYPE_STRING, $sumBook->getSheet(1)->getCell('B2')->getDataType());
        @unlink($tmpSum);
    }

    public function test_permanent_skipped_rows_export_for_training_import_batch(): void
    {
        $log = TrainingImportLog::create([
            'token' => (string) Str::uuid(),
            'user_id' => $this->kasubbag->id,
            'user_name' => $this->kasubbag->name,
            'file_name' => 'pelatihan_gagal.xlsx',
            'file_size' => 1024,
            'file_sha256' => hash('sha256', 'tr-skip'),
            'format_detected' => 'template',
            'status' => TrainingImportLog::STATUS_COMPLETED,
            'committed_at' => now()->subDays(2),
            'skipped_count' => 1,
            'metadata' => ['errors' => [
                ['row' => 9, 'errors' => ['NIK 00134521 tidak ditemukan pada master karyawan']],
            ]],
        ]);

        $response = $this->actingAs($this->kasubbag)
            ->get(route('admin.trainings.import.batches.skipped-export', $log))
            ->assertOk();

        $tmp = tempnam(sys_get_temp_dir(), 'tr_skip_').'.xlsx';
        file_put_contents($tmp, $response->streamedContent());
        $book = IOFactory::load($tmp);
        $sheet = $book->getActiveSheet();

        $this->assertSame('9', $sheet->getCell('A2')->getValue());
        $this->assertSame('NIK 00****21 tidak ditemukan pada master karyawan', $sheet->getCell('B2')->getValue());
        @unlink($tmp);

        $audit = MasterAuditLog::query()->where('action', 'training.import_skipped_exported')->first();
        $this->assertNotNull($audit);
        $this->assertSame($log->id, $audit->entity_id);
        $this->assertSame(1, $audit->new_values['skipped_count']);
    }
}
