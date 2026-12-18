<?php

namespace App\Exports;

use App\Exports\Concerns\BuildsConfidentialWorkbook;
use App\Models\User;
use App\Support\SpreadsheetCell;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TrainingImportSummaryExport
{
    use BuildsConfidentialWorkbook;

    /**
     * @param  array<string, mixed>  $report
     */
    public function __construct(
        private readonly array $report,
        private readonly string $fileName = 'Laporan_Rekapitulasi_Impor_Pelatihan.xlsx',
        private readonly ?User $user = null,
    ) {}

    public function download(): StreamedResponse
    {
        $spreadsheet = $this->createConfidentialSpreadsheet(
            'Laporan Rekapitulasi Impor Pelatihan & Pengembangan SDM',
            'Rekapitulasi Hasil Impor Program & Kepesertaan Pelatihan',
            $this->user,
        );

        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Rekapitulasi Impor');

        $sheet->fromArray(['LAPORAN REKAPITULASI IMPOR DATA PELATIHAN & PENGEMBANGAN SDM'], null, 'A1');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13)->getColor()->setRGB(self::REPORT_HEADER_BG);

        $summary = $this->report['summary'] ?? [];
        $rows = [
            ['Nama Berkas', SpreadsheetCell::neutralise((string) ($this->report['file_name'] ?? '-'))],
            ['Format Terdeteksi', SpreadsheetCell::neutralise((string) ($this->report['format_label'] ?? '-'))],
            ['Otorisator', SpreadsheetCell::neutralise((string) ($this->report['actor'] ?? '-'))],
            ['Waktu Eksekusi', SpreadsheetCell::neutralise((string) ($this->report['committed_at'] ?? '-'))],
            ['', ''],
            ['Ringkasan Hasil', 'Jumlah'],
            ['Program Pelatihan Baru', (int) ($summary['trainings_created'] ?? 0)],
            ['Program Pelatihan Diperbarui', (int) ($summary['trainings_updated'] ?? 0)],
            ['Kepesertaan Baru Ditambahkan', (int) ($summary['participants_created'] ?? 0)],
            ['Kepesertaan Diperbarui', (int) ($summary['participants_updated'] ?? 0)],
            ['Data Tetap (Sudah Mutakhir)', (int) ($summary['unchanged'] ?? 0)],
            ['Baris Dilewati / Terkendala', (int) ($summary['skipped'] ?? 0)],
        ];

        $sheet->fromArray($rows, null, 'A3');
        $this->stylePrimaryHeaderRow($sheet, 'A8:B8', true, self::REPORT_HEADER_BG, 24);

        foreach (['A', 'B'] as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $this->applyConfidentialFooter($sheet, $this->user, null);

        $errors = $this->report['errors'] ?? [];
        if ($errors !== []) {
            $errSheet = $spreadsheet->createSheet();
            $errSheet->setTitle('Baris Terkendala');
            $errSheet->fromArray(['Baris', 'NIK', 'Nama', 'Judul Pelatihan', 'Penyebab Kendala'], null, 'A1');
            $this->styleErrorHeaderRow($errSheet, 'A1:E1', 32);

            $r = 2;
            foreach ($errors as $err) {
                $reasons = is_array($err['errors'] ?? null)
                    ? implode('; ', $err['errors'])
                    : (string) ($err['reason'] ?? '-');

                $errSheet->setCellValue('A'.$r, SpreadsheetCell::neutralise((string) ($err['row'] ?? '-')));
                $this->writeTextCell($errSheet, 'B'.$r, SpreadsheetCell::neutralise((string) ($err['nik'] ?? '-')));
                $errSheet->setCellValue('C'.$r, SpreadsheetCell::neutralise((string) ($err['nama'] ?? '-')));
                $errSheet->setCellValue('D'.$r, SpreadsheetCell::neutralise((string) ($err['judul'] ?? '-')));
                $errSheet->setCellValue('E'.$r, SpreadsheetCell::neutralise($reasons));
                $r++;
            }

            $highestRow = max(1, $r - 1);
            $errSheet->setAutoFilter("A1:E{$highestRow}");
            $this->autoSizeColumnsWithFilterBuffer($errSheet, $this->columnRange('A', 'E'));

            $errSheet->freezePane('A2', 'A2');
            $this->applyConfidentialFooter($errSheet, $this->user, 1);
        }

        return $this->streamWorkbook($spreadsheet, $this->fileName);
    }
}
