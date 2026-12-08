<?php

namespace App\Exports;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EvaluationImportFailedExport
{
    /**
     * @param  list<array<string, mixed>>  $errors
     */
    public function __construct(
        private readonly array $errors,
        private readonly string $fileName = 'Koreksi_Impor_Penilaian.xlsx',
    ) {}

    public function download(): StreamedResponse
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Baris Terkendala');

        $sheet->fromArray(['Baris', 'NIK', 'Nama', 'Penyebab Kendala'], null, 'A1');
        $sheet->getStyle('A1:D1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'B91C1C'],
            ],
        ]);

        $rowIndex = 2;
        foreach ($this->errors as $err) {
            $reasons = is_array($err['errors'] ?? null)
                ? implode('; ', $err['errors'])
                : (string) ($err['reason'] ?? '-');

            $sheet->fromArray([
                (string) ($err['row'] ?? '-'),
                (string) ($err['nik'] ?? '-'),
                (string) ($err['nama'] ?? '-'),
                $reasons,
            ], null, 'A'.$rowIndex);
            $rowIndex++;
        }

        foreach (range('A', 'D') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        return response()->streamDownload(function () use ($spreadsheet): void {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $this->fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
