<?php

namespace App\Exports;

use App\Exports\Concerns\BuildsConfidentialWorkbook;
use App\Models\User;
use App\Services\Import\EmployeeImportColumns;
use App\Support\SpreadsheetCell;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

class FailedEmployeesExport extends DefaultValueBinder implements FromArray, ShouldAutoSize, WithColumnFormatting, WithCustomValueBinder, WithEvents, WithHeadings, WithTitle
{
    use BuildsConfidentialWorkbook;

    public function __construct(
        protected array $failedRows,
        protected ?User $user = null,
    ) {}

    public function bindValue(Cell $cell, mixed $value): bool
    {
        if ($this->bindTextColumns($cell, $value, [$this->nikColumnLetter()])) {
            return true;
        }

        return parent::bindValue($cell, $value);
    }

    public function title(): string
    {
        return 'Baris Gagal Validasi';
    }

    public function headings(): array
    {
        return [
            'NO. BARIS EXCEL',
            'ALASAN PENOLAKAN / KESALAHAN SISTEM',
            ...EmployeeImportColumns::headings(EmployeeImportColumns::LAYOUT_TABULAR, true),
        ];
    }

    /** @return array<string, string> */
    public function columnFormats(): array
    {
        return [$this->nikColumnLetter() => NumberFormat::FORMAT_TEXT];
    }

    public function array(): array
    {
        $exportData = [];

        foreach ($this->failedRows as $item) {
            $reasons = is_array($item['errors']) ? implode('; ', $item['errors']) : ($item['errors'] ?? '');
            $raw = $item['raw_data'] ?? [];

            // Nilai asli setiap kolom dicari pada baris mentah menurut nama bidang dan nama alternatifnya (daftar kolom bersama).
            $exportData[] = [
                $item['row'] ?? '',
                self::sanitizeCellValue($reasons),
                ...array_map(
                    fn (string $field): string => $this->findRawValue($raw, EmployeeImportColumns::rawKeys($field)),
                    EmployeeImportColumns::fields(EmployeeImportColumns::LAYOUT_TABULAR)
                ),
            ];
        }

        return $exportData;
    }

    /**
     * Mitigasi CWE-1236 (Formula / CSV Injection).
     * Mencegah karakter formula (=, +, -, @, \t, \r) dieksekusi oleh aplikasi spreadsheet.
     */
    public static function sanitizeCellValue(mixed $val): string
    {
        return SpreadsheetCell::neutralise($val);
    }

    protected function findRawValue(array $raw, array $possibleKeys): string
    {
        foreach ($raw as $k => $v) {
            $cleanKey = EmployeeImportColumns::normaliseHeading((string) $k);
            foreach ($possibleKeys as $pk) {
                $cleanPk = strtolower(trim(str_replace('*', '', $pk)));
                if ($cleanKey === $cleanPk || str_contains($cleanKey, $cleanPk)) {
                    return self::sanitizeCellValue($v);
                }
            }
        }

        return '';
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                $sheet = $event->sheet->getDelegate();
                $lastCol = $sheet->getHighestColumn();
                $highestRow = max(1, $sheet->getHighestRow());

                // 1. Styling Header Utama: Red Semantic Corporate (#991B1B)
                $this->styleErrorHeaderRow($sheet, "A1:{$lastCol}1", 32);

                // 2. Highlight Kolom B (Alasan Penolakan)
                if ($highestRow > 1) {
                    $sheet->getStyle("A2:A{$highestRow}")->applyFromArray([
                        'alignment' => [
                            'horizontal' => Alignment::HORIZONTAL_CENTER,
                        ],
                    ]);

                    $sheet->getStyle("B2:B{$highestRow}")->applyFromArray([
                        'font' => [
                            'bold' => true,
                            'color' => ['rgb' => self::REPORT_ERROR_HEADER_BG],
                        ],
                        'fill' => [
                            'fillType' => Fill::FILL_SOLID,
                            'startColor' => ['rgb' => 'FFF1F2'],
                        ],
                        'alignment' => [
                            'wrapText' => true,
                            'vertical' => Alignment::VERTICAL_CENTER,
                        ],
                    ]);
                }

                // 3. AutoFilter rentang data & AutoSize kolom dengan buffer filter
                $sheet->setAutoFilter("A1:{$lastCol}{$highestRow}");
                $this->autoSizeColumnsWithFilterBuffer($sheet, $this->columnRange('A', $lastCol), 4.0, ['B' => 45.0]);

                // 4. Freeze baris pertama dan dua kolom panduan (No. Baris + Alasan)
                $sheet->freezePane('C2', 'C2');
                $this->applyConfidentialFooter($sheet, $this->user, 1);
            },
        ];
    }

    private function nikColumnLetter(): string
    {
        $nikIndex = Coordinate::columnIndexFromString(EmployeeImportColumns::letter('nik', EmployeeImportColumns::LAYOUT_TABULAR));

        return Coordinate::stringFromColumnIndex($nikIndex + 2);
    }
}
