<?php

namespace App\Exports;

use App\Exports\Concerns\BuildsConfidentialWorkbook;
use App\Models\User;
use App\Support\SpreadsheetCell;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Ekspor Excel permanen berisi daftar baris yang dilewati tanpa data pribadi (tanpa NIK utuh/nama),
 * dengan penyamaran NIK defensif dan penetralan formula Excel (UU PDP No. 27/2022).
 */
class ImportSkippedRowsExport
{
    use BuildsConfidentialWorkbook;

    /**
     * @param  list<array<string, mixed>>  $skippedRows
     */
    public function __construct(
        private readonly array $skippedRows,
        private readonly string $moduleLabel,
        private readonly int $batchId,
        private readonly string $sourceFileName,
        private readonly ?User $user = null,
    ) {}

    public function download(): StreamedResponse
    {
        $spreadsheet = $this->createConfidentialSpreadsheet(
            "Daftar Baris Dilewati Impor {$this->moduleLabel} #{$this->batchId}",
            "Daftar Baris Dilewati Tanpa Data Pribadi - {$this->sourceFileName}",
            $this->user,
        );

        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Baris Dilewati');

        $sheet->fromArray(['Baris', 'Penyebab Kendala'], null, 'A1');
        $this->styleErrorHeaderRow($sheet, 'A1:B1', 30);

        $rowIndex = 2;
        foreach ($this->skippedRows as $err) {
            $reasons = is_array($err['errors'] ?? null)
                ? implode('; ', array_map('strval', $err['errors']))
                : (string) ($err['reason'] ?? '-');

            $maskedReasons = preg_replace_callback(
                '/\b[0-9]{8}\b/',
                static fn (array $m): string => substr($m[0], 0, 2).'****'.substr($m[0], -2),
                $reasons !== '' ? $reasons : '-',
            ) ?? ($reasons !== '' ? $reasons : '-');

            $this->writeTextCell($sheet, 'A'.$rowIndex, SpreadsheetCell::neutralise((string) ($err['row'] ?? '-')));
            $this->writeTextCell($sheet, 'B'.$rowIndex, SpreadsheetCell::neutralise($maskedReasons));

            $sheet->getStyle("A{$rowIndex}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_TOP);
            $sheet->getStyle("B{$rowIndex}")->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
            $sheet->getStyle("A{$rowIndex}:B{$rowIndex}")->getBorders()->getAllBorders()
                ->setBorderStyle(Border::BORDER_THIN)
                ->getColor()->setRGB(self::REPORT_BORDER_COLOR);

            $rowIndex++;
        }

        $highestRow = max(1, $rowIndex - 1);
        $sheet->setAutoFilter("A1:B{$highestRow}");
        $this->autoSizeColumnsWithFilterBuffer($sheet, ['A', 'B'], 4.0, ['A' => 16.0, 'B' => 95.0]);

        $sheet->freezePane('A2', 'A2');
        $this->applyConfidentialFooter($sheet, $this->user, 1);

        $slug = strtolower(preg_replace('/[^a-z0-9]+/i', '_', $this->moduleLabel) ?? 'impor');
        $fileName = "daftar_baris_dilewati_impor_{$slug}_{$this->batchId}_".now()->format('Ymd_His').'.xlsx';

        return $this->streamWorkbook($spreadsheet, $fileName);
    }
}
