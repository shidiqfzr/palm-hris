<?php

namespace App\Exports;

use App\Exports\Concerns\FormatsBezettingSheet;
use App\Models\BezettingPeriod;
use App\Models\Employee;
use App\Models\User;
use App\Support\SpreadsheetCell;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

/**
 * Sheet 1 of BezettingRecapExport: Monthly Bezetting roster grouped by Unit Kerja.
 */
class BezettingRecapRosterSheet extends DefaultValueBinder implements FromArray, WithColumnFormatting, WithCustomValueBinder, WithEvents, WithTitle
{
    use FormatsBezettingSheet;

    /** @var list<int> */
    private array $bannerRowNumbers = [];

    /** @var list<int> */
    private array $dataRowNumbers = [];

    /**
     * @param  array<string, mixed>  $recap
     * @param  array<string, string>  $filters
     */
    public function __construct(
        private readonly array $recap,
        private readonly array $filters,
        private readonly ?User $user,
    ) {}

    public function title(): string
    {
        $short = (string) ($this->recap['meta']['short_label'] ?? 'Bulanan');

        return mb_substr("Bezetting {$short}", 0, 31);
    }

    public function bindValue(Cell $cell, mixed $value): bool
    {
        // Preserve leading zeros on 8-digit NIK in column C for all roster rows.
        if ($cell->getColumn() === 'C' && $cell->getRow() >= 7 && is_string($value) && $value !== '') {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    public function array(): array
    {
        $meta = $this->recap['meta'];
        $rows = $this->recap['rows'];
        $unitCounts = $this->recap['unit_counts'] ?? [];

        $level = (string) ($this->filters['level'] ?? '');
        $titleSuffix = match ($level) {
            Employee::LEVEL_KARPIM => ' PIMPINAN (KARPIM)',
            Employee::LEVEL_KARPEL => ' PELAKSANA (KARPEL)',
            default => '',
        };

        $statusTag = $this->statusTag($meta['state'] ?? 'live', $meta['period'] ?? null);
        $filterParts = $this->formatFilterParts($this->filters);
        $filterLine = 'Jumlah Tercatat: '.count($rows).' Karyawan'
            .($filterParts !== [] ? ' · Filter: '.implode(', ', $filterParts) : ' · Seluruh Unit & Strata');

        $sheetRows = [
            ['PT PERKEBUNAN NUSANTARA IV REGIONAL V'],
            ["DAFTAR BEZETTING KARYAWAN{$titleSuffix}"],
            ['PER '.mb_strtoupper((string) $meta['period_label'])." ({$statusTag})"],
            [SpreadsheetCell::neutralise($filterLine)],
            [''],
            [
                'NO',
                'NAMA',
                'NIK',
                'JABATAN',
                'UNIT KERJA',
                'WILAYAH',
                'STRATA',
                'RM BAND',
                'BIDANG',
                'GOLONGAN',
                'STATUS PENUGASAN',
                'TUGAS RANGKAP',
                'TGL. DALAM JABATAN',
                'TMT DI UNIT KERJA',
                'TMT BEKERJA',
                'TGL. LAHIR',
                'TGL. PENSIUN',
                'STATUS KEPEGAWAIAN',
            ],
        ];

        $this->bannerRowNumbers = [];
        $this->dataRowNumbers = [];
        $currentUnit = null;
        $seq = 0;

        foreach ($rows as $row) {
            $unitName = (string) ($row['unit_kerja'] ?: 'Tanpa Unit Kerja');
            if ($unitName !== $currentUnit) {
                $currentUnit = $unitName;
                $wilayah = (string) ($row['wilayah'] ?? '');
                $count = (int) ($unitCounts[$row['unit_kerja']] ?? 0);
                $bannerText = $wilayah !== ''
                    ? "{$unitName} — {$wilayah} ({$count} Karyawan)"
                    : "{$unitName} ({$count} Karyawan)";
                $sheetRows[] = [SpreadsheetCell::neutralise($bannerText)];
                $this->bannerRowNumbers[] = count($sheetRows);
            }

            $seq++;
            $sheetRows[] = [
                $seq,
                SpreadsheetCell::neutralise($row['nama'] ?? ''),
                SpreadsheetCell::neutralise($row['nik'] ?? ''),
                SpreadsheetCell::neutralise($row['jabatan'] ?? ''),
                SpreadsheetCell::neutralise($row['unit_kerja'] ?? ''),
                SpreadsheetCell::neutralise($row['wilayah'] ?? ''),
                SpreadsheetCell::neutralise($row['level'] ?? ''),
                SpreadsheetCell::neutralise($row['rm_level'] ?? ''),
                SpreadsheetCell::neutralise($row['bidang'] ?? ''),
                SpreadsheetCell::neutralise($row['golongan'] ?? ''),
                SpreadsheetCell::neutralise($row['status_penugasan'] ?? ''),
                SpreadsheetCell::neutralise($row['tugas_rangkap'] ?? ''),
                $row['tanggal_dalam_jabatan'] ?? '',
                $row['tmt_unit_kerja'] ?? '',
                $row['tmt_bekerja'] ?? '',
                $row['tanggal_lahir'] ?? '',
                $row['tanggal_pensiun'] ?? '',
                SpreadsheetCell::neutralise($row['status_kepegawaian'] ?? 'Aktif'),
            ];
            $this->dataRowNumbers[] = count($sheetRows);
        }

        return $sheetRows;
    }

    public function columnFormats(): array
    {
        return [
            'C' => NumberFormat::FORMAT_TEXT,
            'M' => NumberFormat::FORMAT_DATE_YYYYMMDD,
            'N' => NumberFormat::FORMAT_DATE_YYYYMMDD,
            'O' => NumberFormat::FORMAT_DATE_YYYYMMDD,
            'P' => NumberFormat::FORMAT_DATE_YYYYMMDD,
            'Q' => NumberFormat::FORMAT_DATE_YYYYMMDD,
        ];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                $sheet = $event->sheet->getDelegate();

                $this->applyTitleBlock($sheet, 'R');
                $sheet->freezePane('A7');
                $this->applyTableHeaderStyle($sheet, 'A6:R6', 6);

                if ($this->dataRowNumbers !== []) {
                    $firstData = $this->dataRowNumbers[0];
                    $lastData = $this->dataRowNumbers[count($this->dataRowNumbers) - 1];
                    $sheet->getStyle("A{$firstData}:R{$lastData}")->applyFromArray([
                        'font' => ['size' => 9],
                        'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
                        'borders' => [
                            'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'E2E8F0']],
                        ],
                    ]);
                    $sheet->getStyle("A{$firstData}:A{$lastData}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                    $sheet->getStyle("G{$firstData}:J{$lastData}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                    $sheet->getStyle("M{$firstData}:R{$lastData}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                    $sheet->getStyle("L{$firstData}:L{$lastData}")->getAlignment()->setWrapText(true);
                }

                // Re-apply after data range styling so 2nd+ unit banners aren't centered or unstyled by A{$firstData}:R{$lastData}.
                foreach ($this->bannerRowNumbers as $rowNum) {
                    $sheet->mergeCells("A{$rowNum}:R{$rowNum}");
                    $sheet->getRowDimension($rowNum)->setRowHeight(22);
                    $sheet->getStyle("A{$rowNum}:R{$rowNum}")->applyFromArray([
                        'font' => ['bold' => true, 'size' => 9, 'color' => ['rgb' => '143F24']],
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'EBF5EE']],
                        'alignment' => [
                            'horizontal' => Alignment::HORIZONTAL_LEFT,
                            'vertical' => Alignment::VERTICAL_CENTER,
                        ],
                        'borders' => [
                            'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'BBDEC6']],
                        ],
                    ]);
                }

                foreach (range('A', 'R') as $col) {
                    if ($col === 'L') {
                        continue;
                    }
                    $sheet->getColumnDimension($col)->setAutoSize(true);
                }
                $sheet->getColumnDimension('L')->setWidth(34);

                $sheet->freezePane('A7', 'A7');
                $this->applyPrintSetupAndFooter($sheet, $this->user, 6);
            },
        ];
    }

    private function statusTag(string $state, ?BezettingPeriod $period): string
    {
        return match ($state) {
            'closed' => 'Periode Ditutup · Revisi '.($period?->revision ?? 1),
            'draft' => 'Draf Tersimpan · Revisi '.($period?->revision ?? 1),
            'unclosed' => 'Belum Ditutup · Rekonstruksi Riwayat',
            default => 'Data Langsung',
        };
    }
}
