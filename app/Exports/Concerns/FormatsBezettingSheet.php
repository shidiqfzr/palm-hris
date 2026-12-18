<?php

namespace App\Exports\Concerns;

use App\Models\User;
use App\Services\Bezetting\BezettingRecapService;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Shared styling, print page setup, filter summary, and UU PDP confidentiality footer
 * for the monthly Bezetting multi-sheet Excel export (DOMAIN.md §5.5a; SECURITY.md §5.6c).
 */
trait FormatsBezettingSheet
{
    use BuildsConfidentialWorkbook;

    /**
     * Merges and styles the 4-line corporate title block at the top of the sheet.
     */
    protected function applyTitleBlock(Worksheet $sheet, string $lastCol): void
    {
        for ($row = 1; $row <= 4; $row++) {
            $sheet->mergeCells("A{$row}:{$lastCol}{$row}");
        }

        $sheet->getStyle('A1:A3')->applyFromArray([
            'font' => ['bold' => true, 'size' => 11, 'color' => ['rgb' => '143F24']],
        ]);
        $sheet->getStyle('A1')->getFont()->setSize(12);
        $sheet->getStyle('A4')->applyFromArray([
            'font' => ['italic' => true, 'size' => 9, 'color' => ['rgb' => '475569']],
        ]);
    }

    /**
     * Applies corporate green table header styling (`#2F8250` fill, centered bold white text).
     */
    protected function applyTableHeaderStyle(Worksheet $sheet, string $range, int $headerRow, int $rowHeight = 28): void
    {
        $sheet->getRowDimension($headerRow)->setRowHeight($rowHeight);
        $this->stylePrimaryHeaderRow($sheet, $range, true, self::REPORT_HEADER_BG, (float) $rowHeight, 9);
    }

    /**
     * Configures A4 landscape print scaling and appends the UU PDP confidentiality footer.
     */
    protected function applyPrintSetupAndFooter(Worksheet $sheet, ?User $user, ?int $repeatHeaderEndRow = null): void
    {
        $this->applyConfidentialFooter($sheet, $user, $repeatHeaderEndRow);
    }

    /**
     * @param  array<string, string>  $filters
     * @return list<string>
     */
    protected function formatFilterParts(array $filters): array
    {
        return BezettingRecapService::formatFilterSummary($filters);
    }
}
