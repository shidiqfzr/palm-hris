<?php

namespace App\Exports;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EvaluationImportSummaryExport
{
    /**
     * @param  array<string, mixed>  $report
     */
    public function __construct(
        private readonly array $report,
        private readonly string $fileName = 'Laporan_Rekapitulasi_Impor_Penilaian.xlsx',
    ) {}

    public function download(): StreamedResponse
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Rekapitulasi Impor');

        $sheet->fromArray(['LAPORAN REKAPITULASI IMPOR DATA PENILAIAN & ASESMEN'], null, 'A1');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);

        $summary = $this->report['summary'] ?? [];
        $rows = [
            ['Nama Berkas', (string) ($this->report['file_name'] ?? '-')],
            ['Format Terdeteksi', (string) ($summary['format_label'] ?? '-')],
            ['Otorisator', (string) ($this->report['actor_name'] ?? '-')],
            ['Waktu Eksekusi', (string) ($this->report['committed_at'] ?? '-')],
            ['Sidik Jari Berkas (SHA-256)', (string) ($this->report['sha256'] ?? '-')],
            ['', ''],
            ['Ringkasan Hasil', 'Jumlah'],
            ['Evaluasi Tahunan Baru', (int) ($summary['evaluations_create'] ?? 0)],
            ['Evaluasi Tahunan Diperbarui', (int) ($summary['evaluations_update'] ?? 0)],
            ['Asesmen Baru', (int) ($summary['assessments_create'] ?? 0)],
            ['Asesmen Diperbarui', (int) ($summary['assessments_update'] ?? 0)],
            ['Data Tetap (Sudah Mutakhir)', (int) ($summary['unchanged'] ?? 0)],
            ['Normalisasi Otomatis', (int) ($summary['normalizations_count'] ?? 0)],
            ['Baris Dilewati / Terkendala', (int) ($summary['skipped'] ?? 0)],
        ];

        $sheet->fromArray($rows, null, 'A3');
        $sheet->getStyle('A9:B9')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '2F8250'],
            ],
        ]);

        foreach (['A', 'B'] as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $errors = $this->report['errors'] ?? [];
        if ($errors !== []) {
            $errSheet = $spreadsheet->createSheet();
            $errSheet->setTitle('Baris Terkendala');
            $errSheet->fromArray(['Baris', 'NIK', 'Nama', 'Penyebab Kendala'], null, 'A1');
            $errSheet->getStyle('A1:D1')->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => 'B91C1C'],
                ],
            ]);
            $r = 2;
            foreach ($errors as $err) {
                $reasons = is_array($err['errors'] ?? null)
                    ? implode('; ', $err['errors'])
                    : (string) ($err['reason'] ?? '-');
                $errSheet->fromArray([
                    (string) ($err['row'] ?? '-'),
                    (string) ($err['nik'] ?? '-'),
                    (string) ($err['nama'] ?? '-'),
                    $reasons,
                ], null, 'A'.$r);
                $r++;
            }
            foreach (range('A', 'D') as $col) {
                $errSheet->getColumnDimension($col)->setAutoSize(true);
            }
        }

        $spreadsheet->setActiveSheetIndex(0);

        return response()->streamDownload(function () use ($spreadsheet): void {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $this->fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
