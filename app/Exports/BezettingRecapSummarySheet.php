<?php

namespace App\Exports;

use App\Exports\Concerns\FormatsBezettingSheet;
use App\Models\User;
use App\Support\SpreadsheetCell;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

/**
 * Sheet 2 of BezettingRecapExport: Headcount summary per Wilayah & Unit Kerja + Monthly Dynamics.
 */
class BezettingRecapSummarySheet implements FromArray, WithEvents, WithTitle
{
    use FormatsBezettingSheet;

    /** @var list<int> */
    private array $subtotalRows = [];

    private ?int $grandTotalRow = null;

    private ?int $dinamikaHeaderRow = null;

    private ?int $lastTableRow = null;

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
        return 'Ringkasan per Unit';
    }

    public function array(): array
    {
        $meta = $this->recap['meta'];
        $summary = $this->recap['unit_summary'];
        $dinamika = $this->recap['kpi']['dinamika'] ?? ['masuk' => 0, 'mutasi' => 0, 'keluar' => 0];
        $hasFilters = $this->filters !== [];
        $filterParts = $this->formatFilterParts($this->filters);
        $filterLine = $filterParts !== [] ? 'Filter: '.implode(', ', $filterParts) : 'Seluruh Unit & Strata';

        $sheetRows = [
            ['PT PERKEBUNAN NUSANTARA IV REGIONAL V'],
            ['RINGKASAN BEZETTING PER UNIT KERJA & WILAYAH'],
            ['PER '.mb_strtoupper((string) $meta['period_label'])],
            [SpreadsheetCell::neutralise($filterLine)],
            [
                'NO',
                'WILAYAH',
                'UNIT KERJA',
                'RM-1',
                'RM-2',
                'RM-3',
                'TOTAL KARPIM',
                'TOTAL KARPEL',
                'KEU',
                'TAN',
                'TEK',
                'UMU',
                'TUGAS RANGKAP',
                'MENJELANG PENSIUN',
                'TOTAL KARYAWAN',
            ],
        ];

        $this->subtotalRows = [];
        $showSubtotals = count($summary['groups']) > 1;
        $seq = 0;

        foreach ($summary['groups'] as $group) {
            foreach ($group['units'] as $unitRow) {
                $seq++;
                $sheetRows[] = [
                    $seq,
                    SpreadsheetCell::neutralise($unitRow['wilayah']),
                    SpreadsheetCell::neutralise($unitRow['unit_kerja']),
                    (int) $unitRow['rm1'],
                    (int) $unitRow['rm2'],
                    (int) $unitRow['rm3'],
                    (int) $unitRow['karpim'],
                    (int) $unitRow['karpel'],
                    (int) $unitRow['keu'],
                    (int) $unitRow['tan'],
                    (int) $unitRow['tek'],
                    (int) $unitRow['umu'],
                    (int) $unitRow['rangkap'],
                    (int) $unitRow['menjelang_pensiun'],
                    (int) $unitRow['total'],
                ];
            }

            if ($showSubtotals) {
                $sub = $group['subtotal'];
                $sheetRows[] = [
                    '',
                    SpreadsheetCell::neutralise('Subtotal '.$group['wilayah']),
                    '',
                    (int) $sub['rm1'],
                    (int) $sub['rm2'],
                    (int) $sub['rm3'],
                    (int) $sub['karpim'],
                    (int) $sub['karpel'],
                    (int) $sub['keu'],
                    (int) $sub['tan'],
                    (int) $sub['tek'],
                    (int) $sub['umu'],
                    (int) $sub['rangkap'],
                    (int) $sub['menjelang_pensiun'],
                    (int) $sub['total'],
                ];
                $this->subtotalRows[] = count($sheetRows);
            }
        }

        $grand = $summary['grand_total'];
        $sheetRows[] = [
            '',
            $hasFilters ? 'TOTAL HASIL FILTER' : 'TOTAL REGIONAL V',
            '',
            (int) $grand['rm1'],
            (int) $grand['rm2'],
            (int) $grand['rm3'],
            (int) $grand['karpim'],
            (int) $grand['karpel'],
            (int) $grand['keu'],
            (int) $grand['tan'],
            (int) $grand['tek'],
            (int) $grand['umu'],
            (int) $grand['rangkap'],
            (int) $grand['menjelang_pensiun'],
            (int) $grand['total'],
        ];
        $this->grandTotalRow = count($sheetRows);
        $this->lastTableRow = $this->grandTotalRow;

        $sheetRows[] = [''];
        $sheetRows[] = ['DINAMIKA KARYAWAN BULAN INI', 'JUMLAH'];
        $this->dinamikaHeaderRow = count($sheetRows);
        $sheetRows[] = ['Masuk Baru (TMT Bekerja)', (int) ($dinamika['masuk'] ?? 0)];
        $sheetRows[] = ['Mutasi Resmi (SK Mutasi)', (int) ($dinamika['mutasi'] ?? 0)];
        $sheetRows[] = ['Keluar / Pensiun', (int) ($dinamika['keluar'] ?? 0)];

        return $sheetRows;
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                $sheet = $event->sheet->getDelegate();

                $this->applyTitleBlock($sheet, 'O');
                $sheet->freezePane('A6');
                $this->applyTableHeaderStyle($sheet, 'A5:O5', 5);

                if ($this->lastTableRow !== null && $this->lastTableRow >= 6) {
                    $sheet->getStyle("A6:O{$this->lastTableRow}")->applyFromArray([
                        'font' => ['size' => 9],
                        'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
                        'borders' => [
                            'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'E2E8F0']],
                        ],
                    ]);
                    $sheet->getStyle("A6:A{$this->lastTableRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                    $sheet->getStyle("D6:O{$this->lastTableRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                }

                foreach ($this->subtotalRows as $subRow) {
                    $sheet->getStyle("A{$subRow}:O{$subRow}")->applyFromArray([
                        'font' => ['bold' => true, 'size' => 9, 'color' => ['rgb' => '1E293B']],
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F1F5F9']],
                    ]);
                }

                if ($this->grandTotalRow !== null) {
                    $g = $this->grandTotalRow;
                    $sheet->getStyle("A{$g}:O{$g}")->applyFromArray([
                        'font' => ['bold' => true, 'size' => 9, 'color' => ['rgb' => 'FFFFFF']],
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::REPORT_ACCENT_DARK_BG]],
                    ]);
                }

                if ($this->dinamikaHeaderRow !== null) {
                    $dh = $this->dinamikaHeaderRow;
                    $sheet->getStyle("A{$dh}:B{$dh}")->applyFromArray([
                        'font' => ['bold' => true, 'size' => 9, 'color' => ['rgb' => 'FFFFFF']],
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::REPORT_HEADER_BG]],
                    ]);
                    $endDinamika = $dh + 3;
                    $sheet->getStyle("A{$dh}:B{$endDinamika}")->applyFromArray([
                        'borders' => [
                            'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']],
                        ],
                    ]);
                    $sheet->getStyle("B{$dh}:B{$endDinamika}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                }

                foreach (range('A', 'O') as $col) {
                    $sheet->getColumnDimension($col)->setAutoSize(true);
                }

                $this->applyPrintSetupAndFooter($sheet, $this->user);
            },
        ];
    }
}
