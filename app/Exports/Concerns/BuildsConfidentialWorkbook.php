<?php

namespace App\Exports\Concerns;

use App\Models\User;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Standar bersama seluruh ekspor Excel PTPN IV Regional V:
 * - Metadata dokumen korporat & klasifikasi kerahasiaan UU PDP No. 27/2022
 * - Gaya baris tajuk primer (#2F8250) & baris galat (#991B1B) yang seragam
 * - Tata letak cetak A4 Landscape, Freeze Pane, AutoFilter, dan footer UU PDP
 * - Pemformatan kolom NIK/Nomor SK/ID Batch sebagai teks (DataType::TYPE_STRING + FORMAT_TEXT)
 */
trait BuildsConfidentialWorkbook
{
    private const REPORT_HEADER_BG = '2F8250';

    private const REPORT_ERROR_HEADER_BG = '991B1B';

    private const REPORT_ACCENT_DARK_BG = '1E293B';

    private const REPORT_BORDER_COLOR = 'CBD5E1';

    private const REPORT_CONFIDENTIAL_FOOTER_LEFT = 'Dokumen Sangat Rahasia PT Perkebunan Nusantara IV Regional V - UU PDP No. 27/2022';

    private const REPORT_CATEGORY = 'HR Confidential Document';

    /**
     * @return array<string, string>
     */
    protected function confidentialPropertiesArray(
        string $title,
        string $subject,
        ?User $user = null,
        string $description = 'Dokumen Sangat Rahasia Data Karyawan diekspor sesuai UU PDP No. 27/2022',
        string $keywords = 'ptpn4, hris, confidential',
        string $category = self::REPORT_CATEGORY,
    ): array {
        $userName = $user?->name ?? 'Pengelola SDM';
        $userNik = $user?->nik ?? 'ADMIN';

        return [
            'creator' => "{$userName} ({$userNik})",
            'lastModifiedBy' => 'PTPN IV Regional V HRIS System',
            'title' => $title,
            'description' => $description,
            'subject' => $subject,
            'keywords' => $keywords,
            'category' => $category,
            'manager' => 'Bagian SDM & TI PTPN IV Regional V',
            'company' => 'PT Perkebunan Nusantara IV (Persero) Regional V',
        ];
    }

    protected function createConfidentialSpreadsheet(
        string $title,
        string $subject,
        ?User $user = null,
        string $description = 'Dokumen Sangat Rahasia Data Karyawan diekspor sesuai UU PDP No. 27/2022',
    ): Spreadsheet {
        $spreadsheet = new Spreadsheet;
        $props = $this->confidentialPropertiesArray($title, $subject, $user, $description);

        $spreadsheet->getProperties()
            ->setCreator($props['creator'])
            ->setLastModifiedBy($props['lastModifiedBy'])
            ->setTitle($props['title'])
            ->setDescription($props['description'])
            ->setSubject($props['subject'])
            ->setKeywords($props['keywords'])
            ->setCategory($props['category'])
            ->setManager($props['manager'])
            ->setCompany($props['company']);

        return $spreadsheet;
    }

    protected function stylePrimaryHeaderRow(
        Worksheet $sheet,
        string $range,
        bool $wrapText = true,
        string $fillHex = self::REPORT_HEADER_BG,
        ?float $rowHeight = null,
        int $fontSize = 10,
    ): void {
        if ($rowHeight !== null && preg_match('/^[A-Z]+(\d+)/i', $range, $match) === 1) {
            $sheet->getRowDimension((int) $match[1])->setRowHeight($rowHeight);
        }

        $sheet->getStyle($range)->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => $fontSize],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $fillHex]],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => $wrapText,
            ],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => self::REPORT_BORDER_COLOR]]],
        ]);
    }

    protected function styleErrorHeaderRow(Worksheet $sheet, string $range, float $rowHeight = 28): void
    {
        $this->stylePrimaryHeaderRow($sheet, $range, true, self::REPORT_ERROR_HEADER_BG, $rowHeight);
    }

    protected function applyConfidentialFooter(
        Worksheet $sheet,
        ?User $user = null,
        ?int $repeatHeaderEndRow = 1,
        ?string $leftHeader = null,
    ): void {
        $this->applyCorporatePrintSetup($sheet, $repeatHeaderEndRow);

        $userName = $user?->name ?? 'Pengelola SDM';
        $safeUser = str_replace('&', '&&', $userName);
        $headerFooter = $sheet->getHeaderFooter();

        if ($leftHeader !== null && $leftHeader !== '') {
            $headerFooter->setOddHeader('&L&8'.str_replace('&', '&&', $leftHeader));
        }

        $headerFooter->setOddFooter(
            '&L&8'.self::REPORT_CONFIDENTIAL_FOOTER_LEFT.'&R&8Diunduh oleh: '.$safeUser.' (&D &T) - Hal &P dari &N'
        );

        $this->finaliseFrozenSelection($sheet);
    }

    /**
     * Menghasilkan daftar huruf kolom secara aman melampaui kolom Z (mis. AA, AB).
     *
     * @return list<string>
     */
    protected function columnRange(string $startColumn, string $endColumn): array
    {
        $startIndex = Coordinate::columnIndexFromString($startColumn);
        $endIndex = Coordinate::columnIndexFromString($endColumn);

        if ($endIndex < $startIndex) {
            return [];
        }

        return array_map(
            static fn (int $index): string => Coordinate::stringFromColumnIndex($index),
            range($startIndex, $endIndex)
        );
    }

    /**
     * Menghitung lebar kolom otomatis dengan tambahan ruang untuk ikon AutoFilter
     * agar teks tajuk tidak terpotong atau tersembunyi di bawah tombol filter Excel.
     *
     * @param  list<string>  $columns
     * @param  array<string, float>  $maxWidths
     */
    protected function autoSizeColumnsWithFilterBuffer(
        Worksheet $sheet,
        array $columns,
        float $extraPadding = 4.0,
        array $maxWidths = [],
    ): void {
        foreach ($columns as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $sheet->calculateColumnWidths();

        foreach ($columns as $col) {
            $dimension = $sheet->getColumnDimension($col);
            $computedWidth = $dimension->getWidth();
            $width = $computedWidth > 0 ? max(10.0, ceil($computedWidth) + $extraPadding) : 12.0;

            if (isset($maxWidths[$col])) {
                $width = min((float) $maxWidths[$col], $width);
            }

            $dimension->setAutoSize(false)->setWidth($width);
        }
    }

    /**
     * Memastikan sel aktif/seleksi pada worksheet tidak tertinggal di baris tajuk beku
     * akibat pemanggilan getStyle() sebelumnya, sehingga panel beku Excel merender stabil.
     */
    protected function finaliseFrozenSelection(Worksheet $sheet): void
    {
        $freezePane = $sheet->getFreezePane();

        if ($freezePane !== null && $freezePane !== '') {
            $topLeft = $sheet->getTopLeftCell() ?: $freezePane;
            $sheet->freezePane($freezePane, $topLeft);
            $sheet->setSelectedCell($topLeft);
        }
    }

    protected function applyCorporatePrintSetup(Worksheet $sheet, ?int $repeatHeaderEndRow = null): void
    {
        $pageSetup = $sheet->getPageSetup()
            ->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)
            ->setPaperSize(PageSetup::PAPERSIZE_A4)
            ->setFitToPage(true)
            ->setFitToWidth(1)
            ->setFitToHeight(0);

        if ($repeatHeaderEndRow !== null) {
            $pageSetup->setRowsToRepeatAtTopByStartAndEnd(1, $repeatHeaderEndRow);
        }
    }

    /**
     * @param  list<string>  $columns
     */
    protected function bindTextColumns(Cell $cell, mixed $value, array $columns, int $startRow = 2): bool
    {
        if (
            in_array($cell->getColumn(), $columns, true)
            && $cell->getRow() >= $startRow
            && $value !== null
            && $value !== ''
        ) {
            $cell->setValueExplicit((string) $value, DataType::TYPE_STRING);

            return true;
        }

        return false;
    }

    protected function writeTextCell(Worksheet $sheet, string $coordinate, string $value): void
    {
        $sheet->setCellValueExplicit($coordinate, $value, DataType::TYPE_STRING);
        $sheet->getStyle($coordinate)
            ->getNumberFormat()
            ->setFormatCode(NumberFormat::FORMAT_TEXT);
    }

    protected function streamWorkbook(Spreadsheet $spreadsheet, string $fileName): StreamedResponse
    {
        $spreadsheet->setActiveSheetIndex(0);

        $tmpPath = tempnam(sys_get_temp_dir(), 'hris_xlsx_');
        if ($tmpPath === false) {
            throw new \RuntimeException('Gagal membuat berkas sementara untuk ekspor Excel.');
        }

        try {
            $writer = new Xlsx($spreadsheet);
            $writer->save($tmpPath);
        } catch (\Throwable $exception) {
            @unlink($tmpPath);
            $spreadsheet->disconnectWorksheets();

            throw $exception;
        }

        $spreadsheet->disconnectWorksheets();
        $size = filesize($tmpPath);

        return response()->streamDownload(function () use ($tmpPath): void {
            try {
                readfile($tmpPath);
            } finally {
                @unlink($tmpPath);
            }
        }, $fileName, array_filter([
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Length' => $size !== false ? (string) $size : null,
        ], fn (?string $value): bool => $value !== null));
    }
}
