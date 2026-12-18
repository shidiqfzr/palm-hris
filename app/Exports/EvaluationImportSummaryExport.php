<?php

namespace App\Exports;

use App\Exports\Concerns\BuildsConfidentialWorkbook;
use App\Models\User;
use App\Support\SpreadsheetCell;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EvaluationImportSummaryExport
{
    use BuildsConfidentialWorkbook;

    /**
     * @param  array<string, mixed>  $report
     */
    public function __construct(
        private readonly array $report,
        private readonly string $fileName = 'Laporan_Rekapitulasi_Impor_Penilaian.xlsx',
        private readonly ?User $user = null,
    ) {}

    public function download(): StreamedResponse
    {
        $spreadsheet = $this->createConfidentialSpreadsheet(
            'Laporan Rekapitulasi Impor Penilaian & Asesmen',
            'Rekapitulasi Hasil Impor Evaluasi Kinerja & Asesmen Kompetensi',
            $this->user,
        );

        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Rekapitulasi Impor');

        $sheet->fromArray(['LAPORAN REKAPITULASI IMPOR DATA PENILAIAN & ASESMEN'], null, 'A1');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13)->getColor()->setRGB(self::REPORT_HEADER_BG);

        $summary = $this->report['summary'] ?? [];
        $rows = [
            ['Nama Berkas', SpreadsheetCell::neutralise((string) ($this->report['file_name'] ?? '-'))],
            ['Format Terdeteksi', SpreadsheetCell::neutralise((string) ($summary['format_label'] ?? '-'))],
            ['Otorisator', SpreadsheetCell::neutralise((string) ($this->report['actor_name'] ?? '-'))],
            ['Waktu Eksekusi', SpreadsheetCell::neutralise((string) ($this->report['committed_at'] ?? '-'))],
            ['Sidik Jari Berkas (SHA-256)', SpreadsheetCell::neutralise((string) ($this->report['sha256'] ?? '-'))],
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
        $this->stylePrimaryHeaderRow($sheet, 'A9:B9', true, self::REPORT_HEADER_BG, 24);

        foreach (['A', 'B'] as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $this->applyConfidentialFooter($sheet, $this->user, null);

        $errors = $this->report['errors'] ?? [];
        if ($errors !== []) {
            $errSheet = $spreadsheet->createSheet();
            $errSheet->setTitle('Baris Terkendala');
            $errSheet->fromArray(['Baris', 'NIK', 'Nama', 'Penyebab Kendala'], null, 'A1');
            $this->styleErrorHeaderRow($errSheet, 'A1:D1', 32);

            $r = 2;
            foreach ($errors as $err) {
                $reasons = is_array($err['errors'] ?? null)
                    ? implode('; ', $err['errors'])
                    : (string) ($err['reason'] ?? '-');

                $errSheet->setCellValue('A'.$r, SpreadsheetCell::neutralise((string) ($err['row'] ?? '-')));
                $this->writeTextCell($errSheet, 'B'.$r, SpreadsheetCell::neutralise((string) ($err['nik'] ?? '-')));
                $errSheet->setCellValue('C'.$r, SpreadsheetCell::neutralise((string) ($err['nama'] ?? '-')));
                $errSheet->setCellValue('D'.$r, SpreadsheetCell::neutralise($reasons));
                $r++;
            }

            $highestRow = max(1, $r - 1);
            $errSheet->setAutoFilter("A1:D{$highestRow}");
            $this->autoSizeColumnsWithFilterBuffer($errSheet, $this->columnRange('A', 'D'));

            $errSheet->freezePane('A2', 'A2');
            $this->applyConfidentialFooter($errSheet, $this->user, 1);
        }

        return $this->streamWorkbook($spreadsheet, $this->fileName);
    }
}
