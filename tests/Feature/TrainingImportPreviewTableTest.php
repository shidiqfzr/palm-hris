<?php

namespace Tests\Feature;

use App\Livewire\Admin\Trainings\ImportPreviewTable;
use App\Models\Employee;
use App\Models\User;
use App\Services\TrainingImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * SUT: App\Livewire\Admin\Trainings\ImportPreviewTable (pratinjau impor pelatihan, masking NIK, tab, pencarian, kepemilikan sesi).
 */
class TrainingImportPreviewTableTest extends TestCase
{
    use RefreshDatabase;

    private User $kasubbag;

    private User $otherAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->kasubbag = User::factory()->create(['role' => 'kasubbag_sdm']);
        $this->otherAdmin = User::factory()->create(['role' => 'kasubbag_sdm']);
    }

    private function previewToken(): string
    {
        Employee::factory()->create(['nik' => '13004521', 'nama' => 'KARYAWAN VALID']);

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray([
            'NIK', 'Judul Pelatihan', 'Jenis Pelatihan', 'Metode', 'Model Pembelajaran', 'Bidang Pelatihan',
            'Lokasi Pelatihan', 'Penyelenggara', 'Pembebanan', 'Pos RKAP', 'Kategori Program', 'Klasifikasi Sertifikasi',
            'Tanggal Mulai', 'Tanggal Akhir', 'Hari Belajar Efektif', 'Jam Belajar per Hari',
            'Biaya Pelatihan (Rp)', 'Biaya Tiket (Rp)', 'Nomor Surat', 'Tanggal Surat', 'Keterangan',
        ], null, 'A1');
        $sheet->fromArray([
            '13004521', 'Pelatihan Sawit Unggul', 'Hard Competency', 'Offline', '10 - Offline Learning', 'TAN',
            'Meliau', 'PTPN IV', 'LPP', '', '', '', '2026-06-01', '2026-06-02', 2, 8, 0, 0, '', '', '',
        ], null, 'A2');
        $sheet->fromArray([
            '99999999', 'Pelatihan Gagal', 'Hard Competency', 'Offline', '10 - Offline Learning', 'TAN',
            'Meliau', 'PTPN IV', 'LPP', '', '', '', '2026-06-01', '2026-06-02', 2, 8, 0, 0, '', '', '',
        ], null, 'A3');

        $tmp = tempnam(sys_get_temp_dir(), 'tr_prev_').'.xlsx';
        (new Xlsx($spreadsheet))->save($tmp);
        $upload = new UploadedFile($tmp, 'preview.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        return app(TrainingImportService::class)->preview($upload, $this->kasubbag)['token'];
    }

    public function test_displays_masked_nik_supports_tabs_search_and_isolates_session_ownership(): void
    {
        $token = $this->previewToken();

        Livewire::actingAs($this->kasubbag)
            ->test(ImportPreviewTable::class)
            ->dispatch('import-preview-loaded', token: $token, tab: 'all')
            ->assertSee('KARYAWAN VALID')
            ->assertSee('Pelatihan Sawit Unggul')
            ->assertSee('Pelatihan Gagal')
            ->assertSee('TERKENDALA')
            ->assertDontSee('13004521')
            ->dispatch('import-preview-tab', tab: 'errors')
            ->assertSee('*****999')
            ->assertDontSee('99999999')
            ->set('search', 'tidak terdaftar')
            ->assertSee('Daftar Baris Terkendala');

        $table = new ImportPreviewTable;
        $this->assertSame('-', $table->maskedNik(null));
        $this->assertSame('-', $table->maskedNik('-'));
        $this->assertSame('*****521', $table->maskedNik('13004521'));

        // Admin lain tidak dapat membaca sesi pratinjau milik pengaju
        Livewire::actingAs($this->otherAdmin)
            ->test(ImportPreviewTable::class)
            ->dispatch('import-preview-loaded', token: $token, tab: 'all')
            ->assertSet('token', '')
            ->assertDontSee('KARYAWAN VALID');

        // Kabag SDM tanpa izin pelatihan.manage ditolak mengakses komponen pratinjau impor
        $kabag = User::factory()->create(['role' => 'kabag_sdm']);
        Livewire::actingAs($kabag)
            ->test(ImportPreviewTable::class)
            ->assertForbidden();
    }
}
