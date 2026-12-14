<?php

namespace App\Exports;

use App\Exports\Concerns\BuildsConfidentialWorkbook;
use App\Models\User;
use App\Support\SpreadsheetCell;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithProperties;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;

/**
 * Ekspor tabel Master Formasi (daftar unit atau formasi jabatan satu unit) sesuai pencarian dan filter yang sedang aktif.
 * Berkas memuat nama pengakses dan waktu unduh pada properti dokumen; tidak memuat data pribadi karyawan.
 */
class FormasiExport implements FromCollection, WithEvents, WithHeadings, WithMapping, WithProperties, WithTitle
{
    use BuildsConfidentialWorkbook;

    /**
     * @param  list<string>  $headings
     * @param  Collection<int, list<scalar|null>>  $rows
     */
    public function __construct(
        private readonly string $sheetTitle,
        private readonly array $headings,
        private readonly Collection $rows,
        private readonly ?User $user = null,
    ) {}

    public function title(): string
    {
        return $this->sheetTitle;
    }

    public function headings(): array
    {
        return $this->headings;
    }

    public function collection(): Collection
    {
        return $this->rows;
    }

    /**
     * @param  list<scalar|null>  $row
     * @return list<scalar|null>
     */
    public function map($row): array
    {
        return array_map(fn ($value) => is_string($value) ? SpreadsheetCell::neutralise($value) : $value, $row);
    }

    public function properties(): array
    {
        $name = $this->user?->name ?? 'Pengelola SDM';

        return $this->confidentialPropertiesArray(
            title: $this->sheetTitle,
            subject: 'Master Formasi Jabatan',
            user: $this->user,
            description: 'Diunduh oleh '.$name.' pada '.now()->format('d/m/Y H:i:s').' WIB',
            keywords: 'ptpn4, hris, formasi, struktur organisasi',
            category: 'Master Formasi',
        );
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                $sheet = $event->sheet->getDelegate();
                $lastColumn = $sheet->getHighestColumn();
                $highestRow = max(1, $sheet->getHighestRow());

                $this->stylePrimaryHeaderRow($sheet, "A1:{$lastColumn}1", true, self::REPORT_HEADER_BG, 32);
                $sheet->setAutoFilter("A1:{$lastColumn}{$highestRow}");

                $this->autoSizeColumnsWithFilterBuffer($sheet, $this->columnRange('A', $lastColumn));

                $sheet->freezePane('A2', 'A2');
                $this->applyConfidentialFooter($sheet, $this->user, 1);
            },
        ];
    }
}
