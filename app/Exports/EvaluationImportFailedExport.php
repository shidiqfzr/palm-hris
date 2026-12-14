<?php

namespace App\Exports;

use App\Exports\Concerns\BuildsConfidentialWorkbook;
use App\Models\User;
use App\Support\SpreadsheetCell;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EvaluationImportFailedExport
{
    use BuildsConfidentialWorkbook;

    /**
     * @param  list<array<string, mixed>>  $errors
     */
    public function __construct(
        private readonly array $errors,
        private readonly string $fileName = 'Koreksi_Impor_Penilaian.xlsx',
        private readonly ?User $user = null,
    ) {}

    public function download(): StreamedResponse
    {
        $spreadsheet = $this->createConfidentialSpreadsheet(
            'Daftar Baris Terkendala Impor Penilaian',
            'Koreksi Baris Gagal Impor Evaluasi Kinerja & Asesmen',
            $this->user,
        );

        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Baris Terkendala');

        $sheet->fromArray(['Baris', 'NIK', 'Nama', 'Penyebab Kendala'], null, 'A1');
        $this->styleErrorHeaderRow($sheet, 'A1:D1', 32);

        $rowIndex = 2;
        foreach ($this->errors as $err) {
            $reasons = is_array($err['errors'] ?? null)
                ? implode('; ', $err['errors'])
                : (string) ($err['reason'] ?? '-');

            $sheet->setCellValue('A'.$rowIndex, SpreadsheetCell::neutralise((string) ($err['row'] ?? '-')));
            $this->writeTextCell($sheet, 'B'.$rowIndex, SpreadsheetCell::neutralise((string) ($err['nik'] ?? '-')));
            $sheet->setCellValue('C'.$rowIndex, SpreadsheetCell::neutralise((string) ($err['nama'] ?? '-')));
            $sheet->setCellValue('D'.$rowIndex, SpreadsheetCell::neutralise($reasons));
            $rowIndex++;
        }

        $highestRow = max(1, $rowIndex - 1);
        $sheet->setAutoFilter("A1:D{$highestRow}");
        $this->autoSizeColumnsWithFilterBuffer($sheet, $this->columnRange('A', 'D'));

        $sheet->freezePane('A2', 'A2');
        $this->applyConfidentialFooter($sheet, $this->user, 1);

        return $this->streamWorkbook($spreadsheet, $this->fileName);
    }
}
