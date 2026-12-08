<?php

namespace App\Exports;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EvaluationTemplateExport
{
    public function download(): StreamedResponse
    {
        $spreadsheet = new Spreadsheet;

        // Sheet 1: Evaluasi Tahunan (Bidang Tugas diturunkan otomatis dari Master Formasi)
        $evalSheet = $spreadsheet->getActiveSheet();
        $evalSheet->setTitle('Evaluasi Tahunan');
        $evalHeaders = [
            'NIK',
            'Tahun',
            'Sistem Kinerja',
            'Skor Kinerja',
            'Performance Rating',
            'Skor CLI',
            'Kategori 9-Box',
            'Keterangan',
        ];
        $evalSheet->fromArray($evalHeaders, null, 'A1');
        $evalSheet->fromArray([
            '13004521',
            2025,
            'APMS',
            95.40,
            'On Target',
            88.50,
            'High Potential',
            'Contoh baris evaluasi tahunan (hapus sebelum unggah)',
        ], null, 'A2');
        $this->styleHeader($evalSheet, 'A1:H1');
        foreach (range('A', 'H') as $col) {
            $evalSheet->getColumnDimension($col)->setAutoSize(true);
        }

        // Sheet 2: Asesmen
        $assessSheet = $spreadsheet->createSheet();
        $assessSheet->setTitle('Asesmen');
        $assessHeaders = [
            'NIK',
            'Tanggal Pelaksanaan',
            'Masa Berlaku',
            'Skor Asesmen',
            'Kategori Hasil',
            'Keterangan Kompetensi',
            'Lembaga Asesmen',
            'Keterangan',
        ];
        $assessSheet->fromArray($assessHeaders, null, 'A1');
        $assessSheet->fromArray([
            '13004521',
            '2025-06-18',
            '2028-06-18',
            3.85,
            'Disarankan Dengan Pengembangan',
            '14 Kompetensi',
            'Assessment Center Holding Perkebunan',
            'Masa berlaku otomatis +3 tahun bila dikosongkan',
        ], null, 'A2');
        $this->styleHeader($assessSheet, 'A1:H1');
        foreach (range('A', 'H') as $col) {
            $assessSheet->getColumnDimension($col)->setAutoSize(true);
        }

        $spreadsheet->setActiveSheetIndex(0);

        return response()->streamDownload(function () use ($spreadsheet): void {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, 'Template_Import_Penilaian_Karyawan.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    private function styleHeader(Worksheet $sheet, string $range): void
    {
        $sheet->getStyle($range)->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '2F8250'],
            ],
        ]);
    }
}
