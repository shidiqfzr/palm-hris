<?php

namespace App\Exports;

use App\Exports\Concerns\BuildsImportTemplate;
use App\Models\Position;
use App\Models\Training;
use App\Models\User;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TrainingTemplateExport
{
    use BuildsImportTemplate;

    public const FILE_NAME = 'Template_Import_Pelatihan_SDM.xlsx';

    public function build(?User $user = null): Spreadsheet
    {
        $spreadsheet = new Spreadsheet;
        $this->applyTemplateProperties(
            $spreadsheet,
            'Template Impor Pelatihan & Pengembangan',
            'Template Baku Impor Program Pelatihan, Sertifikasi, dan Jam Belajar Karyawan',
            $user,
        );

        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Data Pelatihan');

        $sheet->fromArray([
            'NIK',
            'Judul Pelatihan',
            'Jenis Pelatihan',
            'Metode',
            'Model Pembelajaran',
            'Bidang Pelatihan',
            'Lokasi Pelatihan',
            'Penyelenggara',
            'Pembebanan',
            'Pos RKAP',
            'Kategori Program',
            'Klasifikasi Sertifikasi',
            'Tanggal Mulai',
            'Tanggal Akhir',
            'Hari Belajar Efektif',
            'Jam Belajar per Hari',
            'Biaya Pelatihan (Rp)',
            'Biaya Tiket (Rp)',
            'Nomor Surat',
            'Tanggal Surat',
            'Keterangan',
        ], null, 'A1');

        $this->writeTemplateTextCell($sheet, 'A2', '13004521');
        $sheet->fromArray([
            'Sertifikasi Kompetensi Asisten Kepala Batch I',
            'Hard Competency',
            'Offline',
            '10 - Offline Learning',
            'TAN',
            'Yogyakarta',
            'PT LPP Agro Nusantara',
            'LPP',
            'PEMBELAJARAN DAN PENGEMBANGAN SDM - Program Sertifikasi Kompetensi Khusus Jabatan - Karyawan Pimpinan',
            'Pembelajaran Wajib Korporat',
            'Sertifikasi Askep',
            '2026-04-23',
            '2026-04-25',
            3,
            8,
            7000000,
            3600000,
            '5BSH/KOL/eM-89/IV/2026',
            '2026-04-15',
            'Contoh baris — hapus atau timpa sebelum impor',
        ], null, 'B2');

        $this->styleTemplateHeaderRow($sheet, 'U');
        $this->markRequiredHeaders($sheet, ['A1', 'B1', 'M1']);

        $this->formatTextColumn($sheet, 'A', 2, 250);
        $this->formatIsoDateColumn($sheet, 'M', 2, 250);
        $this->formatIsoDateColumn($sheet, 'N', 2, 250);
        $this->formatIsoDateColumn($sheet, 'T', 2, 250);
        $sheet->getStyle('Q2:R250')->getNumberFormat()->setFormatCode('#,##0');

        $this->applyHeaderInputPrompts($sheet, [
            'A1' => [
                'title' => 'Panduan NIK (Wajib)',
                'prompt' => 'Format 8 digit angka (contoh: 13004521). Sel diformat teks agar angka nol di depan tidak hilang.',
            ],
            'B1' => [
                'title' => 'Panduan Judul Pelatihan (Wajib)',
                'prompt' => 'Nama lengkap program pelatihan atau sertifikasi sesuai surat tugas/penyelenggara.',
            ],
            'C1' => [
                'title' => 'Panduan Jenis Pelatihan',
                'prompt' => 'Pilih Soft Competency atau Hard Competency sesuai daftar referensi.',
            ],
            'E1' => [
                'title' => 'Panduan Model Pembelajaran',
                'prompt' => 'Pilih model pembelajaran 70-20-10 dari daftar pilihan resmi.',
            ],
            'F1' => [
                'title' => 'Panduan Bidang Pelatihan',
                'prompt' => 'Pilih bidang fungsional resmi: KEU, TAN, TEK, atau UMU.',
            ],
            'I1' => [
                'title' => 'Panduan Pembebanan',
                'prompt' => 'Pilih LPP atau NON LPP.',
            ],
            'J1' => [
                'title' => 'Panduan Pos RKAP',
                'prompt' => 'Pilih pos anggaran RKAP dari daftar referensi resmi.',
            ],
            'K1' => [
                'title' => 'Panduan Kategori Program',
                'prompt' => 'Pilih kategori program pembelajaran Holding dari daftar referensi.',
            ],
            'L1' => [
                'title' => 'Panduan Klasifikasi Sertifikasi',
                'prompt' => 'Opsional. Pilih klasifikasi sertifikasi/PLDP/PEDP bila relevan.',
            ],
            'M1' => [
                'title' => 'Panduan Tanggal Mulai (Wajib)',
                'prompt' => 'Format tanggal baku YYYY-MM-DD (contoh: 2026-04-23).',
            ],
            'N1' => [
                'title' => 'Panduan Tanggal Akhir',
                'prompt' => 'Format tanggal baku YYYY-MM-DD; minimal sama dengan Tanggal Mulai.',
            ],
            'Q1' => [
                'title' => 'Panduan Biaya Pelatihan',
                'prompt' => 'Angka nominal rupiah tanpa simbol mata uang (maksimal '.number_format(Training::BIAYA_MAX, 0, ',', '.').').',
            ],
            'T1' => [
                'title' => 'Panduan Tanggal Surat',
                'prompt' => 'Opsional, format tanggal baku YYYY-MM-DD.',
            ],
        ]);

        // Lembar 2: Referensi Master Data (100% dari konstanta model)
        $jenisList = Training::JENIS_LIST;
        $metodeList = Training::METODE_LIST;
        $modelPembelajaranList = Training::KATEGORI_PEMBELAJARAN_LIST;
        $bidangList = array_keys(Position::BIDANG_LIST);
        $pembebananList = array_keys(Training::PEMBEBANAN_LIST);
        $rkapList = Training::RKAP_LIST;
        $kategoriProgramList = Training::KATEGORI_PROGRAM_LIST;
        $klasifikasiList = array_keys(Training::KLASIFIKASI_SERTIFIKASI_LIST);

        $this->buildReferenceSheet($spreadsheet, [
            'JENIS PELATIHAN' => $jenisList,
            'METODE' => $metodeList,
            'MODEL PEMBELAJARAN' => $modelPembelajaranList,
            'BIDANG PELATIHAN' => $bidangList,
            'PEMBEBANAN' => $pembebananList,
            'POS RKAP' => $rkapList,
            'KATEGORI PROGRAM' => $kategoriProgramList,
            'KLASIFIKASI SERTIFIKASI' => $klasifikasiList,
        ]);

        // Pasang validasi dropdown berbasis lembar referensi untuk seluruh 8 kolom kategori (baris 2 s.d. 250)
        $this->applyListDropdown($sheet, 'C2:C250', $this->referenceRangeFormula('A', count($jenisList)), 'Jenis Pelatihan');
        $this->applyListDropdown($sheet, 'D2:D250', $this->referenceRangeFormula('B', count($metodeList)), 'Metode Pelatihan');
        $this->applyListDropdown($sheet, 'E2:E250', $this->referenceRangeFormula('C', count($modelPembelajaranList)), 'Model Pembelajaran');
        $this->applyListDropdown($sheet, 'F2:F250', $this->referenceRangeFormula('D', count($bidangList)), 'Bidang Pelatihan');
        $this->applyListDropdown($sheet, 'I2:I250', $this->referenceRangeFormula('E', count($pembebananList)), 'Alokasi Pembebanan');
        $this->applyListDropdown($sheet, 'J2:J250', $this->referenceRangeFormula('F', count($rkapList)), 'Pos Anggaran RKAP');
        $this->applyListDropdown($sheet, 'K2:K250', $this->referenceRangeFormula('G', count($kategoriProgramList)), 'Kategori Program');
        $this->applyListDropdown($sheet, 'L2:L250', $this->referenceRangeFormula('H', count($klasifikasiList)), 'Klasifikasi Sertifikasi');

        foreach (range('A', 'U') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    public function download(?User $user = null): StreamedResponse
    {
        return $this->streamTemplateWorkbook($this->build($user), self::FILE_NAME);
    }
}
