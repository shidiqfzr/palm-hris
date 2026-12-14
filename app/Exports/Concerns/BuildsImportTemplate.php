<?php

namespace App\Exports\Concerns;

use App\Models\User;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Color;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Standar bersama template impor Excel PTPN IV Regional V:
 * - Metadata dokumen korporat (Properties)
 * - Gaya baris header primer (#2F8250), Freeze Pane (A2), dan AutoFilter
 * - Penanda kolom wajib RichText bintang merah (#EF4444)
 * - Panduan Input Message melayang pada header (tanpa VML comment)
 * - Validasi dropdown berbasis daftar/lembar referensi & pemformatan NIK teks + tanggal ISO
 */
trait BuildsImportTemplate
{
    private const TEMPLATE_HEADER_BG = '2F8250';

    private const TEMPLATE_REF_HEADER_BG = '1E293B';

    private const TEMPLATE_BORDER_COLOR = 'CBD5E1';

    private const TEMPLATE_REQUIRED_STAR_COLOR = 'EF4444';

    private const TEMPLATE_CATEGORY = 'HRIS Import Template';

    /**
     * @return array<string, string>
     */
    protected function templatePropertiesArray(string $title, string $subject, ?User $user = null): array
    {
        $userName = $user?->name ?? 'Pengelola SDM';
        $userNik = $user?->nik ?? 'ADMIN';

        return [
            'creator' => "{$userName} ({$userNik})",
            'lastModifiedBy' => 'PTPN IV Regional V HRIS System',
            'title' => $title,
            'subject' => $subject,
            'category' => self::TEMPLATE_CATEGORY,
            'manager' => 'Bagian SDM & TI PTPN IV Regional V',
            'company' => 'PT Perkebunan Nusantara IV (Persero) Regional V',
        ];
    }

    protected function applyTemplateProperties(Spreadsheet $spreadsheet, string $title, string $subject, ?User $user = null): void
    {
        $props = $this->templatePropertiesArray($title, $subject, $user);

        $spreadsheet->getProperties()
            ->setCreator($props['creator'])
            ->setLastModifiedBy($props['lastModifiedBy'])
            ->setTitle($props['title'])
            ->setSubject($props['subject'])
            ->setCategory($props['category'])
            ->setManager($props['manager'])
            ->setCompany($props['company']);
    }

    protected function styleTemplateHeaderRow(
        Worksheet $sheet,
        string $lastColumn,
        int $headerRow = 1,
        bool $freezeBelow = true,
        bool $autoFilter = true,
        float $rowHeight = 28,
    ): void {
        $range = "A{$headerRow}:{$lastColumn}{$headerRow}";

        $sheet->getRowDimension($headerRow)->setRowHeight($rowHeight);
        $sheet->getStyle($range)->applyFromArray([
            'font' => [
                'bold' => true,
                'color' => ['rgb' => 'FFFFFF'],
                'size' => 10,
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => self::TEMPLATE_HEADER_BG],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => true,
            ],
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['rgb' => self::TEMPLATE_BORDER_COLOR],
                ],
            ],
        ]);

        if ($freezeBelow) {
            $freezeCell = 'A'.($headerRow + 1);
            $sheet->freezePane($freezeCell, $freezeCell);
            $sheet->setSelectedCell($freezeCell);
        }

        if ($autoFilter) {
            $sheet->setAutoFilter($range);
        }
    }

    /**
     * @param  list<string>  $cells
     */
    protected function markRequiredHeaders(Worksheet $sheet, array $cells): void
    {
        foreach ($cells as $cellId) {
            $cell = $sheet->getCell($cellId);
            $raw = $cell->getValue();
            $text = $raw instanceof RichText ? $raw->getPlainText() : (string) $raw;
            $label = trim(str_replace('*', '', $text));

            $richText = new RichText;

            $titleRun = $richText->createTextRun($label.' ');
            $titleRun->getFont()->setBold(true)->setColor(new Color('FFFFFF'))->setSize(10);

            $starRun = $richText->createTextRun('*');
            $starRun->getFont()->setBold(true)->setColor(new Color(self::TEMPLATE_REQUIRED_STAR_COLOR))->setSize(10);

            $cell->setValue($richText);
        }
    }

    /**
     * @param  array<string, array{title: string, prompt: string}>  $prompts
     */
    protected function applyHeaderInputPrompts(Worksheet $sheet, array $prompts): void
    {
        foreach ($prompts as $cell => $guide) {
            $validation = new DataValidation;
            $validation->setType(DataValidation::TYPE_NONE);
            $validation->setShowInputMessage(true);
            $validation->setShowErrorMessage(false);
            $validation->setPromptTitle($guide['title']);
            $validation->setPrompt($guide['prompt']);

            $sheet->getCell($cell)->setDataValidation($validation);
        }
    }

    protected function applyListDropdown(
        Worksheet $sheet,
        string $sqref,
        string $formula1,
        string $promptTitle = 'Pilih dari Daftar Referensi',
        string $prompt = 'Gunakan nilai yang tersedia pada daftar pilihan atau lembar Referensi Master Data.',
    ): void {
        $validation = new DataValidation;
        $validation->setType(DataValidation::TYPE_LIST);
        $validation->setErrorStyle(DataValidation::STYLE_INFORMATION);
        $validation->setAllowBlank(true);
        $validation->setShowInputMessage(true);
        $validation->setShowErrorMessage(true);
        $validation->setShowDropDown(true);
        $validation->setPromptTitle($promptTitle);
        $validation->setPrompt($prompt);
        $validation->setErrorTitle('Nilai Tidak Sesuai Referensi');
        $validation->setError('Silakan pilih nilai yang valid dari daftar pilihan.');
        $validation->setFormula1($formula1);

        $sheet->setDataValidation($sqref, $validation);
    }

    protected function formatTextColumn(Worksheet $sheet, string $column, int $startRow = 2, int $endRow = 250): void
    {
        $sheet->getStyle("{$column}{$startRow}:{$column}{$endRow}")
            ->getNumberFormat()
            ->setFormatCode(NumberFormat::FORMAT_TEXT);
    }

    protected function writeTemplateTextCell(Worksheet $sheet, string $coordinate, string $value): void
    {
        $sheet->setCellValueExplicit($coordinate, $value, DataType::TYPE_STRING);
        $sheet->getStyle($coordinate)
            ->getNumberFormat()
            ->setFormatCode(NumberFormat::FORMAT_TEXT);
    }

    protected function formatIsoDateColumn(Worksheet $sheet, string $column, int $startRow = 2, int $endRow = 250): void
    {
        $sheet->getStyle("{$column}{$startRow}:{$column}{$endRow}")
            ->getNumberFormat()
            ->setFormatCode(NumberFormat::FORMAT_DATE_YYYYMMDD);
    }

    /**
     * @param  array<string, list<string>>  $columns
     */
    protected function buildReferenceSheet(
        Spreadsheet $spreadsheet,
        array $columns,
        string $title = 'Referensi Master Data',
    ): Worksheet {
        $refSheet = $spreadsheet->createSheet();
        $refSheet->setTitle($title);

        $colIndex = 1;
        foreach ($columns as $header => $values) {
            $refSheet->setCellValueExplicit([$colIndex, 1], $header, DataType::TYPE_STRING);
            foreach (array_values($values) as $rowOffset => $value) {
                $refSheet->setCellValueExplicit([$colIndex, $rowOffset + 2], (string) $value, DataType::TYPE_STRING);
            }
            $colIndex++;
        }

        $totalCols = max(1, count($columns));
        $lastCol = Coordinate::stringFromColumnIndex($totalCols);
        $refSheet->getRowDimension(1)->setRowHeight(24);
        $refSheet->getStyle("A1:{$lastCol}1")->applyFromArray([
            'font' => [
                'bold' => true,
                'color' => ['rgb' => 'FFFFFF'],
                'size' => 10,
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => self::TEMPLATE_REF_HEADER_BG],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['rgb' => self::TEMPLATE_BORDER_COLOR],
                ],
            ],
        ]);

        for ($c = 1; $c <= $totalCols; $c++) {
            $colLetter = Coordinate::stringFromColumnIndex($c);
            $refSheet->getColumnDimension($colLetter)->setAutoSize(true);
        }

        $refSheet->freezePane('A2', 'A2');
        $refSheet->setSelectedCell('A2');

        return $refSheet;
    }

    protected function referenceRangeFormula(
        string $columnLetter,
        int $itemCount,
        string $sheetTitle = 'Referensi Master Data',
    ): string {
        $endRow = max(2, $itemCount + 1);

        return "'{$sheetTitle}'!\${$columnLetter}\$2:\${$columnLetter}\${$endRow}";
    }

    protected function streamTemplateWorkbook(Spreadsheet $spreadsheet, string $fileName): StreamedResponse
    {
        $spreadsheet->setActiveSheetIndex(0);

        return response()->streamDownload(function () use ($spreadsheet): void {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
