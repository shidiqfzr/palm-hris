<?php

namespace Tests\Feature;

use App\Exports\EvaluationImportFailedExport;
use App\Exports\EvaluationImportSummaryExport;
use App\Exports\EvaluationTemplateExport;
use App\Livewire\Admin\Evaluations\ImportPreviewTable;
use App\Models\Employee;
use App\Models\EvaluationImportLog;
use App\Models\MasterAuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * SUT: App\Http\Controllers\Admin\EvaluationImportController (3-step wizard, JSON preview/commit, exports, batch rollback).
 */
class EvaluationImportControllerTest extends TestCase
{
    use RefreshDatabase;

    private function makeWorkbook(): UploadedFile
    {
        $ss = new Spreadsheet;
        $eval = $ss->getActiveSheet()->setTitle('Evaluasi Tahunan');
        $eval->fromArray(['NIK', 'Tahun', 'Sistem Kinerja', 'Skor Kinerja', 'Performance Rating', 'Skor CLI', 'Kategori 9-Box', 'Bidang Tugas', 'Keterangan'], null, 'A1');
        $eval->fromArray(['13004521', 2025, 'APMS', 96.5, 'Outstanding', 88, 'High Potential', 'TAN', ''], null, 'A2');
        $eval->fromArray(['99998888', 2025, 'APMS', 80.0, 'On Target', 70, 'Solid Contributor', 'TAN', ''], null, 'A3');

        $path = storage_path('app/private/test_ctrl_import.xlsx');
        @mkdir(dirname($path), 0777, true);
        (new Xlsx($ss))->save($path);

        return new UploadedFile($path, 'penilaian.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    public function test_admin_can_view_wizard_page_and_download_template(): void
    {
        $admin = User::factory()->create(['role' => 'kasubbag_sdm']);

        $this->actingAs($admin)
            ->get(route('admin.evaluations.import'))
            ->assertOk()
            ->assertSee('Impor Data Penilaian &amp; Asesmen', false)
            ->assertDontSee('&amp;amp;', false)
            ->assertDontSee('DBASE')
            ->assertSee('Unggah &amp; Panduan Kolom', false)
            ->assertSee('Kamus Format (16 Kolom)')
            ->assertSeeLivewire(ImportPreviewTable::class);

        $this->actingAs($admin)
            ->get(route('admin.evaluations.import.template'))
            ->assertOk();
    }

    public function test_non_excel_upload_is_rejected_with_json(): void
    {
        $admin = User::factory()->create(['role' => 'kasubbag_sdm']);
        $fake = UploadedFile::fake()->create('bad.pdf', 100, 'application/pdf');

        $this->actingAs($admin)
            ->postJson(route('admin.evaluations.import.preview'), ['import_file' => $fake])
            ->assertStatus(422)
            ->assertJsonValidationErrors('import_file');
    }

    public function test_full_wizard_preview_commit_downloads_and_batch_rollback(): void
    {
        $admin = User::factory()->create(['role' => 'kasubbag_sdm']);
        Employee::factory()->create(['nik' => '13004521', 'nama' => 'BUDI SANTOSO']);

        $previewRes = $this->actingAs($admin)
            ->postJson(route('admin.evaluations.import.preview'), ['import_file' => $this->makeWorkbook()])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('summary.created', 1)
            ->assertJsonPath('summary.skipped', 1);

        $token = $previewRes->json('token');

        // Download failed rows while in Step 2
        $this->actingAs($admin)
            ->post(route('admin.evaluations.import.downloadFailed'), ['token' => $token])
            ->assertOk();

        // Commit Step 2 -> Step 3
        $commitRes = $this->actingAs($admin)
            ->postJson(route('admin.evaluations.import.commit'), ['token' => $token])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('summary.created', 1)
            ->assertJsonPath('summary.skipped', 1);

        $this->assertDatabaseHas('evaluations', ['employee_nik' => '13004521', 'tahun' => 2025]);

        // Download summary report on Step 3
        $this->actingAs($admin)
            ->post(route('admin.evaluations.import.downloadReport'), ['token' => $token])
            ->assertOk();

        $downloadLogs = MasterAuditLog::where('action', 'evaluation.import_report_downloaded')->get();
        $this->assertCount(2, $downloadLogs);
        $this->assertEqualsCanonicalizing(['baris_terkendala', 'rekap_impor'], $downloadLogs->pluck('new_values.jenis')->all());
        $this->assertStringNotContainsString('99998888', json_encode($downloadLogs->toArray()));

        // View batch history & rollback
        $log = EvaluationImportLog::findOrFail($commitRes->json('summary.log_id'));

        $this->actingAs($admin)
            ->get(route('admin.evaluations.import.batches.index'))
            ->assertOk()
            ->assertSee('Riwayat Impor Penilaian')
            ->assertSee('Impor Data Penilaian')
            ->assertSee('penilaian.xlsx')
            ->assertSee('Tersimpan Sebagian')
            ->assertSee('Lihat Detail')
            ->assertSee(route('admin.evaluations.import.batches.show', $log));

        // Status & search filters work on batch history (including multi-word token queries)
        $this->actingAs($admin)
            ->get(route('admin.evaluations.import.batches.index', ['status' => EvaluationImportLog::STATUS_COMPLETED, 'search' => 'penilaian']))
            ->assertOk()
            ->assertSee('penilaian.xlsx');

        $this->actingAs($admin)
            ->get(route('admin.evaluations.import.batches.index', ['search' => 'penilaian  xlsx']))
            ->assertOk()
            ->assertSee('penilaian.xlsx');

        $this->actingAs($admin)
            ->get(route('admin.evaluations.import.batches.index', ['search' => 'penilaian tidak-ada']))
            ->assertOk()
            ->assertDontSee('penilaian.xlsx');

        // View batch detail page (consistent with Karyawan & Pelatihan)
        $this->actingAs($admin)
            ->get(route('admin.evaluations.import.batches.show', $log))
            ->assertOk()
            ->assertSee('Impor #'.$log->id)
            ->assertSee('Ringkasan Hasil')
            ->assertSee('Baris yang Dilewati (1)')
            ->assertSee('Jejak Keputusan')
            ->assertSee('Verifikasi Berkas')
            ->assertSee('Siap dibatalkan.')
            ->assertSee('Batalkan Impor');

        $this->actingAs($admin)
            ->post(route('admin.evaluations.import.batches.rollback', $log), ['reason' => 'Koreksi data hasil evaluasi tahunan'])
            ->assertRedirect(route('admin.evaluations.import.batches.show', $log));

        $this->assertDatabaseMissing('evaluations', ['employee_nik' => '13004521', 'tahun' => 2025]);
        $this->assertSame(EvaluationImportLog::STATUS_ROLLED_BACK, $log->fresh()->status);
    }

    public function test_import_failed_and_summary_exports_neutralize_formula_cells(): void
    {
        $failedExport = new EvaluationImportFailedExport([[
            'row' => '2',
            'nik' => '13004521',
            'nama' => '=CMD("calc")',
            'errors' => ['+1+1'],
        ]]);
        $failedResponse = $failedExport->download();
        ob_start();
        $failedResponse->sendContent();
        $failedBinary = (string) ob_get_clean();

        $tmpFailed = tempnam(sys_get_temp_dir(), 'eval_fail_').'.xlsx';
        file_put_contents($tmpFailed, $failedBinary);
        $failedBook = IOFactory::load($tmpFailed);
        $sheetFailed = $failedBook->getActiveSheet();
        $this->assertSame('PT Perkebunan Nusantara IV (Persero) Regional V', $failedBook->getProperties()->getCompany());
        $this->assertSame('A2', $sheetFailed->getFreezePane());
        $this->assertSame('991B1B', strtoupper($sheetFailed->getStyle('A1')->getFill()->getStartColor()->getRGB()));
        $this->assertSame(DataType::TYPE_STRING, $sheetFailed->getCell('B2')->getDataType());
        $this->assertStringContainsString('UU PDP No. 27/2022', $sheetFailed->getHeaderFooter()->getOddFooter());
        $this->assertSame("'=CMD(\"calc\")", $sheetFailed->getCell('C2')->getValue());
        $this->assertSame("'+1+1", $sheetFailed->getCell('D2')->getValue());
        @unlink($tmpFailed);

        $summaryExport = new EvaluationImportSummaryExport([
            'file_name' => '=SUM(A1:A2).xlsx',
            'actor_name' => '+Admin',
            'committed_at' => '06 Des 2026 21:00 WIB',
            'sha256' => 'abc123',
            'summary' => ['format_label' => 'Template Baku'],
            'errors' => [['row' => '3', 'nik' => '00999999', 'nama' => '@Nama', 'errors' => ['-invalid']]],
        ]);
        $summaryResponse = $summaryExport->download();
        ob_start();
        $summaryResponse->sendContent();
        $summaryBinary = (string) ob_get_clean();

        $tmpSum = tempnam(sys_get_temp_dir(), 'eval_sum_').'.xlsx';
        file_put_contents($tmpSum, $summaryBinary);
        $workbook = IOFactory::load($tmpSum);
        $this->assertSame('PT Perkebunan Nusantara IV (Persero) Regional V', $workbook->getProperties()->getCompany());
        $this->assertSame("'=SUM(A1:A2).xlsx", $workbook->getSheet(0)->getCell('B3')->getValue());
        $this->assertSame("'+Admin", $workbook->getSheet(0)->getCell('B5')->getValue());
        $this->assertSame('991B1B', strtoupper($workbook->getSheet(1)->getStyle('A1')->getFill()->getStartColor()->getRGB()));
        $this->assertSame(DataType::TYPE_STRING, $workbook->getSheet(1)->getCell('B2')->getDataType());
        $this->assertSame("'@Nama", $workbook->getSheet(1)->getCell('C2')->getValue());
        @unlink($tmpSum);
    }

    public function test_generated_template_meets_enterprise_standards_and_passes_roundtrip_preview(): void
    {
        Employee::factory()->create(['nik' => '13004521', 'nama' => 'BUDI SANTOSO']);
        $admin = User::factory()->create(['role' => 'kasubbag_sdm', 'employee_nik' => '13004521', 'name' => 'Operator SDM']);

        $book = app(EvaluationTemplateExport::class)->build($admin);

        // 1. Corporate workbook properties
        $props = $book->getProperties();
        $this->assertSame('PT Perkebunan Nusantara IV (Persero) Regional V', $props->getCompany());
        $this->assertSame('HRIS Import Template', $props->getCategory());
        $this->assertStringContainsString('13004521', $props->getCreator());

        // 2. Three sheets with Referensi Master Data last
        $this->assertSame(['Evaluasi Tahunan', 'Asesmen', 'Referensi Master Data'], $book->getSheetNames());

        $evalSheet = $book->getSheet(0);
        $assessSheet = $book->getSheet(1);
        $refSheet = $book->getSheet(2);

        // 3. Header styling (#2F8250), Freeze Pane A2, AutoFilter, and RichText red (*)
        foreach ([$evalSheet, $assessSheet] as $sheet) {
            $this->assertSame('A2', $sheet->getFreezePane());
            $this->assertSame('A1:H1', $sheet->getAutoFilter()->getRange());
            $this->assertSame('2F8250', strtoupper($sheet->getStyle('A1')->getFill()->getStartColor()->getRGB()));
            $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('A2')->getDataType());
            $this->assertSame('13004521', $sheet->getCell('A2')->getValue());
            $this->assertSame(NumberFormat::FORMAT_TEXT, $sheet->getStyle('A2')->getNumberFormat()->getFormatCode());
        }

        foreach ([[$evalSheet, 'A1'], [$evalSheet, 'B1'], [$assessSheet, 'A1'], [$assessSheet, 'B1']] as [$sheet, $coord]) {
            $rich = $sheet->getCell($coord)->getValue();
            $this->assertInstanceOf(RichText::class, $rich);
            $runs = $rich->getRichTextElements();
            $star = end($runs);
            $this->assertSame('*', $star->getText());
            $this->assertSame('EF4444', strtoupper($star->getFont()->getColor()->getRGB()));
        }

        // 4. ISO date columns and formula-backed dropdowns pointing to Referensi Master Data
        $this->assertSame(NumberFormat::FORMAT_DATE_YYYYMMDD, $assessSheet->getStyle('B2')->getNumberFormat()->getFormatCode());
        $this->assertSame(NumberFormat::FORMAT_DATE_YYYYMMDD, $assessSheet->getStyle('C2')->getNumberFormat()->getFormatCode());
        $this->assertSame('1E293B', strtoupper($refSheet->getStyle('A1')->getFill()->getStartColor()->getRGB()));
        $this->assertStringContainsString("'Referensi Master Data'!", $evalSheet->getCell('C2')->getDataValidation()->getFormula1());
        $this->assertStringContainsString("'Referensi Master Data'!", $evalSheet->getCell('E2')->getDataValidation()->getFormula1());
        $this->assertStringContainsString("'Referensi Master Data'!", $evalSheet->getCell('G2')->getDataValidation()->getFormula1());
        $this->assertStringContainsString("'Referensi Master Data'!", $assessSheet->getCell('E2')->getDataValidation()->getFormula1());

        // 5. Round-trip compatibility through EvaluationImportController::preview (including RichText * headers + Referensi sheet)
        $tmp = tempnam(sys_get_temp_dir(), 'eval_tpl_').'.xlsx';
        (new Xlsx($book))->save($tmp);
        $upload = new UploadedFile($tmp, 'template_evaluasi.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        $preview = $this->actingAs($admin)
            ->postJson(route('admin.evaluations.import.preview'), ['import_file' => $upload])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('summary.evaluations_create', 1)
            ->assertJsonPath('summary.assessments_create', 1)
            ->assertJsonPath('summary.skipped', 0);

        $this->assertNotEmpty($preview->json('token'));
        @unlink($tmp);
    }

    public function test_rbac_restricts_evaluation_import_strictly_to_penilaian_manage(): void
    {
        $kabag = User::factory()->create(['role' => 'kabag_sdm']);
        $employee = User::factory()->create(['role' => 'user']);

        foreach ([$kabag, $employee] as $actor) {
            $this->actingAs($actor)->get(route('admin.evaluations.import'))->assertForbidden();
            $this->actingAs($actor)->get(route('admin.evaluations.import.template'))->assertForbidden();
            $this->actingAs($actor)->get(route('admin.evaluations.import.batches.index'))->assertForbidden();
            $this->actingAs($actor)->post(route('admin.evaluations.import.preview'))->assertForbidden();
        }
    }

    public function test_permanent_skipped_rows_export_for_evaluation_import_batch(): void
    {
        $admin = User::factory()->create(['role' => 'kasubbag_sdm']);
        $log = EvaluationImportLog::create([
            'token' => (string) Str::uuid(),
            'user_id' => $admin->id,
            'user_name' => $admin->name,
            'file_name' => 'penilaian_gagal.xlsx',
            'file_size' => 1024,
            'file_sha256' => hash('sha256', 'eval-skip'),
            'status' => EvaluationImportLog::STATUS_COMPLETED,
            'committed_at' => now()->subDays(2),
            'skipped_count' => 1,
            'metadata' => ['errors' => [
                ['row' => 5, 'errors' => ['NIK 13004521 belum terdaftar pada data karyawan']],
            ]],
        ]);

        $response = $this->actingAs($admin)
            ->get(route('admin.evaluations.import.batches.skipped-export', $log))
            ->assertOk();

        $tmp = tempnam(sys_get_temp_dir(), 'eval_skip_').'.xlsx';
        file_put_contents($tmp, $response->streamedContent());
        $book = IOFactory::load($tmp);
        $sheet = $book->getActiveSheet();

        $this->assertSame('5', $sheet->getCell('A2')->getValue());
        $this->assertSame('NIK 13****21 belum terdaftar pada data karyawan', $sheet->getCell('B2')->getValue());
        @unlink($tmp);

        $audit = MasterAuditLog::query()->where('action', 'evaluation.import_skipped_exported')->first();
        $this->assertNotNull($audit);
        $this->assertSame($log->id, $audit->entity_id);
        $this->assertSame(1, $audit->new_values['skipped_count']);
    }
}
