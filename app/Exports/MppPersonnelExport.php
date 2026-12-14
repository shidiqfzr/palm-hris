<?php

namespace App\Exports;

use App\Exports\Concerns\BuildsConfidentialWorkbook;
use App\Models\User;
use App\Support\SpreadsheetCell;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithProperties;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

/**
 * Ekspor rincian personil satu sel matriks MPP ke Excel. Memuat NIK dan nama (UU PDP No. 27/2022).
 */
class MppPersonnelExport extends DefaultValueBinder implements FromArray, WithColumnFormatting, WithCustomValueBinder, WithEvents, WithHeadings, WithProperties, WithTitle
{
    use BuildsConfidentialWorkbook;

    /**
     * @param  array<int, array<string, mixed>>  $employees  Baris rincian personil dari drilldown MPP.
     * @param  string  $cellLabel  Mis. "RM-1 TAN — Realisasi per Nov 2026".
     */
    public function __construct(
        private readonly array $employees,
        private readonly string $cellLabel,
        private readonly ?User $user = null,
    ) {}

    public function bindValue(Cell $cell, mixed $value): bool
    {
        if ($this->bindTextColumns($cell, $value, ['B'])) {
            return true;
        }

        return parent::bindValue($cell, $value);
    }

    public function title(): string
    {
        return 'Rincian Personil';
    }

    public function properties(): array
    {
        return $this->confidentialPropertiesArray(
            title: 'Rincian Personil MPP — '.$this->cellLabel,
            subject: 'Man Power Planning',
            user: $this->user,
            description: 'Dokumen Sangat Rahasia Data Karyawan diekspor sesuai UU PDP No. 27/2022',
            keywords: 'ptpn4, hris, mpp, personil, confidential',
        );
    }

    public function headings(): array
    {
        return ['No.', 'NIK', 'NAMA LENGKAP', 'JABATAN', 'UNIT KERJA', 'GOLONGAN', 'TANGGAL PENEMPATAN KARPIM', 'TANGGAL PENSIUN', 'STATUS'];
    }

    public function array(): array
    {
        $rows = [];
        foreach (array_values($this->employees) as $i => $emp) {
            $rows[] = [
                $i + 1,
                SpreadsheetCell::neutralise($emp['nik'] ?? ''),
                SpreadsheetCell::neutralise($emp['nama'] ?? ''),
                SpreadsheetCell::neutralise($emp['jabatan'] ?? ''),
                SpreadsheetCell::neutralise($emp['unit_kerja'] ?? ''),
                SpreadsheetCell::neutralise($emp['golongan'] ?? '—'),
                SpreadsheetCell::neutralise($emp['tanggal_penempatan'] ?? '—'),
                SpreadsheetCell::neutralise($emp['tanggal_pensiun'] ?? ''),
                SpreadsheetCell::neutralise($emp['status_karyawan'] ?? ''),
            ];
        }

        return $rows;
    }

    /** NIK tetap teks agar leading zero tidak hilang. */
    public function columnFormats(): array
    {
        return [
            'B' => NumberFormat::FORMAT_TEXT,
        ];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                $sheet = $event->sheet->getDelegate();
                $highestRow = max(1, $sheet->getHighestRow());

                $this->stylePrimaryHeaderRow($sheet, 'A1:I1', true, self::REPORT_HEADER_BG, 32);
                $sheet->setAutoFilter("A1:I{$highestRow}");
                $this->autoSizeColumnsWithFilterBuffer($sheet, $this->columnRange('A', 'I'));

                $sheet->freezePane('A2', 'A2');
                $this->applyConfidentialFooter($sheet, $this->user, 1, $this->cellLabel);
            },
        ];
    }
}
