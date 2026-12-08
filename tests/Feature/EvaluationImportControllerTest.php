<?php

namespace Tests\Feature;

use App\Livewire\Admin\Evaluations\ImportPreviewTable;
use App\Models\Employee;
use App\Models\EvaluationImportLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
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
        $admin = User::factory()->create(['role' => 'admin']);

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
        $admin = User::factory()->create(['role' => 'admin']);
        $fake = UploadedFile::fake()->create('bad.pdf', 100, 'application/pdf');

        $this->actingAs($admin)
            ->postJson(route('admin.evaluations.import.preview'), ['import_file' => $fake])
            ->assertStatus(422)
            ->assertJsonValidationErrors('import_file');
    }

    public function test_full_wizard_preview_commit_downloads_and_batch_rollback(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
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

        // View batch history & rollback
        $log = EvaluationImportLog::findOrFail($commitRes->json('summary.log_id'));

        $this->actingAs($admin)
            ->get(route('admin.evaluations.import.batches.index'))
            ->assertOk()
            ->assertSee('Riwayat Impor Penilaian')
            ->assertSee('Impor Data Penilaian')
            ->assertSee('penilaian.xlsx')
            ->assertSee('Tersimpan Sebagian')
            ->assertSee('Batalkan Impor');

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

        $this->actingAs($admin)
            ->post(route('admin.evaluations.import.batches.rollback', $log), ['reason' => 'Koreksi data hasil evaluasi tahunan'])
            ->assertRedirect(route('admin.evaluations.import.batches.index'));

        $this->assertDatabaseMissing('evaluations', ['employee_nik' => '13004521', 'tahun' => 2025]);
        $this->assertSame(EvaluationImportLog::STATUS_ROLLED_BACK, $log->fresh()->status);
    }
}
