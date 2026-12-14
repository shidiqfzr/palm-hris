<?php

namespace App\Exports;

use App\Exports\Concerns\BuildsImportTemplate;
use App\Models\EmployeeAssessment;
use App\Models\Evaluation;
use App\Models\User;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EvaluationTemplateExport
{
    use BuildsImportTemplate;

    public const FILE_NAME = 'Template_Import_Penilaian_Karyawan.xlsx';

    public function build(?User $user = null): Spreadsheet
    {
        $spreadsheet = new Spreadsheet;
        $this->applyTemplateProperties(
            $spreadsheet,
            'Template Impor Penilaian & Asesmen',
            'Template Baku Impor Evaluasi Kinerja Tahunan, Matriks 9-Box, dan Asesmen Kompetensi Karyawan',
            $user,
        );

        // Lembar 1: Evaluasi Tahunan (Bidang Tugas & RM Band diturunkan otomatis dari riwayat formasi jabatan)
        $evalSheet = $spreadsheet->getActiveSheet();
        $evalSheet->setTitle('Evaluasi Tahunan');
        $evalSheet->fromArray([
            'NIK',
            'Tahun',
            'Sistem Kinerja',
            'Skor Kinerja',
            'Performance Rating',
            'Skor CLI',
            'Kategori 9-Box',
            'Keterangan',
        ], null, 'A1');

        $this->writeTemplateTextCell($evalSheet, 'A2', '13004521');
        $evalSheet->fromArray([
            2025,
            'APMS',
            96.5,
            'Outstanding',
            88.0,
            'High Potential',
            'Contoh baris — hapus atau timpa sebelum impor',
        ], null, 'B2');

        $this->styleTemplateHeaderRow($evalSheet, 'H');
        $this->markRequiredHeaders($evalSheet, ['A1', 'B1']);
        $this->formatTextColumn($evalSheet, 'A', 2, 250);
        $this->applyHeaderInputPrompts($evalSheet, [
            'A1' => [
                'title' => 'Panduan NIK (Wajib)',
                'prompt' => 'Format 8 digit angka (contoh: 13004521). Sel diformat teks agar angka nol di depan tidak hilang.',
            ],
            'B1' => [
                'title' => 'Panduan Tahun Penilaian (Wajib)',
                'prompt' => 'Tahun penilaian kinerja antara '.Evaluation::TAHUN_MIN.' sampai '.Evaluation::TAHUN_MAX.' (contoh: 2025).',
            ],
            'C1' => [
                'title' => 'Panduan Sistem Kinerja',
                'prompt' => 'Pilih SMKBK atau APMS. Bila kosong, sistem otomatis mengisi APMS untuk tahun >= 2025 dan SMKBK untuk tahun sebelumnya.',
            ],
            'D1' => [
                'title' => 'Panduan Skor Kinerja',
                'prompt' => 'Skor numerik SMK-BK / APMS (rentang 0 sampai '.Evaluation::SKOR_KINERJA_MAX.').',
            ],
            'E1' => [
                'title' => 'Panduan Performance Rating',
                'prompt' => 'Pilih predikat resmi dari daftar pilihan atau lembar Referensi Master Data.',
            ],
            'F1' => [
                'title' => 'Panduan Skor CLI',
                'prompt' => 'Skor Kepemimpinan / CLI (rentang 0 sampai '.Evaluation::SKOR_CLI_MAX.').',
            ],
            'G1' => [
                'title' => 'Panduan Kategori 9-Box',
                'prompt' => 'Pilih kategori kuadran Matriks Talenta 9-Box dari daftar pilihan resmi.',
            ],
        ]);

        // Lembar 2: Asesmen Kompetensi
        $assessSheet = $spreadsheet->createSheet();
        $assessSheet->setTitle('Asesmen');
        $assessSheet->fromArray([
            'NIK',
            'Tanggal Pelaksanaan',
            'Masa Berlaku',
            'Skor Asesmen',
            'Kategori Hasil',
            'Keterangan Kompetensi',
            'Lembaga Asesmen',
            'Keterangan',
        ], null, 'A1');

        $this->writeTemplateTextCell($assessSheet, 'A2', '13004521');
        $assessSheet->fromArray([
            '2025-06-15',
            '2028-06-15',
            3.85,
            'Disarankan Dengan Pengembangan',
            '14 Kompetensi',
            'Assessment Center Holding Perkebunan',
            'Contoh baris — hapus atau timpa sebelum impor (masa berlaku otomatis +3 tahun bila kosong)',
        ], null, 'B2');

        $this->styleTemplateHeaderRow($assessSheet, 'H');
        $this->markRequiredHeaders($assessSheet, ['A1', 'B1']);
        $this->formatTextColumn($assessSheet, 'A', 2, 250);
        $this->formatIsoDateColumn($assessSheet, 'B', 2, 250);
        $this->formatIsoDateColumn($assessSheet, 'C', 2, 250);
        $this->applyHeaderInputPrompts($assessSheet, [
            'A1' => [
                'title' => 'Panduan NIK (Wajib)',
                'prompt' => 'Format 8 digit angka (contoh: 13004521). Sel diformat teks agar angka nol di depan tidak hilang.',
            ],
            'B1' => [
                'title' => 'Panduan Tanggal Pelaksanaan (Wajib)',
                'prompt' => 'Format tanggal baku YYYY-MM-DD (contoh: 2025-06-15).',
            ],
            'C1' => [
                'title' => 'Panduan Masa Berlaku',
                'prompt' => 'Opsional, format YYYY-MM-DD. Jika dikosongkan, sistem otomatis menghitung +'.EmployeeAssessment::DEFAULT_VALIDITY_YEARS.' tahun dari Tanggal Pelaksanaan.',
            ],
            'D1' => [
                'title' => 'Panduan Skor Asesmen',
                'prompt' => 'Skor hasil asesmen kompetensi (rentang 0 sampai '.EmployeeAssessment::SKOR_MAX.').',
            ],
            'E1' => [
                'title' => 'Panduan Kategori Hasil',
                'prompt' => 'Pilih kategori hasil rekomendasi asesmen dari daftar pilihan resmi.',
            ],
        ]);

        // Lembar 3: Referensi Master Data
        $sistemKinerja = array_keys(Evaluation::SISTEM_KINERJA);
        $performanceRatings = array_values(array_unique(array_merge(
            Evaluation::PERFORMANCE_RATINGS,
            Evaluation::HISTORICAL_PERFORMANCE_RATINGS,
        )));
        $kategori9Box = array_keys(Evaluation::BOX_CATEGORIES);
        $kategoriAsesmen = EmployeeAssessment::KATEGORI_HASIL_OPTIONS;

        $this->buildReferenceSheet($spreadsheet, [
            'SISTEM KINERJA' => $sistemKinerja,
            'PERFORMANCE RATING' => $performanceRatings,
            'KATEGORI 9-BOX' => $kategori9Box,
            'KATEGORI HASIL ASESMEN' => $kategoriAsesmen,
        ]);

        // Pasang validasi dropdown berbasis lembar referensi (baris 2 s.d. 250)
        $this->applyListDropdown($evalSheet, 'C2:C250', $this->referenceRangeFormula('A', count($sistemKinerja)), 'Sistem Kinerja');
        $this->applyListDropdown($evalSheet, 'E2:E250', $this->referenceRangeFormula('B', count($performanceRatings)), 'Performance Rating');
        $this->applyListDropdown($evalSheet, 'G2:G250', $this->referenceRangeFormula('C', count($kategori9Box)), 'Kategori 9-Box');
        $this->applyListDropdown($assessSheet, 'E2:E250', $this->referenceRangeFormula('D', count($kategoriAsesmen)), 'Kategori Hasil Asesmen');

        foreach (range('A', 'H') as $col) {
            $evalSheet->getColumnDimension($col)->setAutoSize(true);
            $assessSheet->getColumnDimension($col)->setAutoSize(true);
        }

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    public function download(?User $user = null): StreamedResponse
    {
        return $this->streamTemplateWorkbook($this->build($user), self::FILE_NAME);
    }
}
