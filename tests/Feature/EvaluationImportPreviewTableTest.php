<?php

namespace Tests\Feature;

use App\Livewire\Admin\Evaluations\ImportPreviewTable;
use App\Models\Employee;
use App\Models\Evaluation;
use App\Models\User;
use App\Services\EvaluationImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * SUT: App\Livewire\Admin\Evaluations\ImportPreviewTable (pratinjau diff, tab, pencarian, masking NIK, isolasi pemilik).
 */
class EvaluationImportPreviewTableTest extends TestCase
{
    use RefreshDatabase;

    private function makeWorkbook(): UploadedFile
    {
        $ss = new Spreadsheet;
        $eval = $ss->getActiveSheet()->setTitle('Evaluasi Tahunan');
        $eval->fromArray(['NIK', 'Tahun', 'Sistem Kinerja', 'Skor Kinerja', 'Performance Rating', 'Skor CLI', 'Kategori 9-Box', 'Keterangan'], null, 'A1');
        $eval->fromArray(['13004521', 2025, 'APMS', 99.0, 'Outstanding', 90, 'High Potential', ''], null, 'A2');
        $eval->fromArray(['13004522', 2025, 'APMS', 85.0, 'On Target', 80, 'Solid Contributor', ''], null, 'A3');
        $eval->fromArray(['99997777', 2025, 'APMS', 70.0, 'On Target', 70, 'Solid Contributor', ''], null, 'A4');

        $path = storage_path('app/private/test_preview_table.xlsx');
        @mkdir(dirname($path), 0777, true);
        (new Xlsx($ss))->save($path);

        return new UploadedFile($path, 'preview_table.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    public function test_switches_tabs_masks_nik_and_isolates_token_by_owner(): void
    {
        $admin = User::factory()->create(['role' => 'kasubbag_sdm']);
        $otherAdmin = User::factory()->create(['role' => 'kasubbag_sdm']);

        Employee::factory()->create(['nik' => '13004521', 'nama' => 'ANDI WIJAYA', 'jabatan' => 'Asisten Afdeling I', 'unit_kerja' => 'Kebun Parindu', 'tanggal_dalam_jabatan' => '2024-01-01']);
        Employee::factory()->create(['nik' => '13004522', 'nama' => 'SITI RAHMA', 'jabatan' => 'Asisten Afdeling I', 'unit_kerja' => 'Kebun Parindu', 'tanggal_dalam_jabatan' => '2024-01-01']);

        Evaluation::create([
            'employee_nik' => '13004521',
            'tahun' => 2025,
            'sistem_kinerja' => 'APMS',
            'skor_smkbk_9box' => 75.0,
            'performance_rating' => 'On Target',
            'skor_cli_9box' => 70.0,
            'kategori_9box' => 'Solid Contributor',
            'bidang_tugas' => 'TAN',
            'jabatan' => 'Asisten Afdeling I',
            'unit_kerja' => 'Kebun Parindu',
            'rm_level' => 'RM-3',
        ]);

        $preview = (new EvaluationImportService)->preview($this->makeWorkbook(), $admin);

        // Owner sees masked NIKs, update diff button, created row, and error row
        $component = Livewire::actingAs($admin)
            ->test(ImportPreviewTable::class)
            ->dispatch('import-preview-loaded', token: $preview['token'], tab: 'all')
            ->assertSee('ANDI WIJAYA')
            ->assertSee('SITI RAHMA')
            ->assertSee('*****521')
            ->assertDontSee('13004521')
            ->assertSee('Lihat Perubahan');

        $component->dispatch('import-preview-tab', tab: 'updated');
        $this->assertSame(1, $component->instance()->render()->getData()['rows']->total());

        $component->dispatch('import-preview-tab', tab: 'created');
        $this->assertSame(1, $component->instance()->render()->getData()['rows']->total());

        $component->dispatch('import-preview-tab', tab: 'errors')
            ->assertSee('*****777')
            ->assertSee('Unduh Berkas Koreksi');

        // Different admin cannot load another user's token
        Livewire::actingAs($otherAdmin)
            ->test(ImportPreviewTable::class)
            ->dispatch('import-preview-loaded', token: $preview['token'], tab: 'all')
            ->assertSet('token', '')
            ->assertDontSee('ANDI WIJAYA');

        // Read-only kabag_sdm (lacking penilaian.manage) cannot mount preview table
        $kabag = User::factory()->create(['role' => 'kabag_sdm']);
        Livewire::actingAs($kabag)
            ->test(ImportPreviewTable::class)
            ->assertForbidden();
    }
}
