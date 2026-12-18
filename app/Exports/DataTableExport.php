<?php

namespace App\Exports;

use App\Exports\Concerns\BuildsConfidentialWorkbook;
use App\Models\User;
use App\Support\DataTable\Column;
use App\Support\SpreadsheetCell;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithCustomChunkSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithProperties;
use Maatwebsite\Excel\Events\AfterSheet;

/**
 * Generic Excel export for shared data tables: exports the columns flagged exportable,
 * neutralises spreadsheet formulas and stamps the confidentiality notice.
 */
final class DataTableExport implements FromQuery, WithCustomChunkSize, WithEvents, WithHeadings, WithMapping, WithProperties
{
    use BuildsConfidentialWorkbook;

    /** @var array<int, Column> */
    private array $columns;

    /** @param array<int, Column> $columns */
    public function __construct(
        private Builder $query,
        array $columns,
        private string $title,
        private ?User $user,
    ) {
        $this->columns = array_values(array_filter($columns, fn (Column $column) => $column->isExportable()));
    }

    public function query(): Builder
    {
        return $this->query;
    }

    /** @return array<int, string> */
    public function headings(): array
    {
        return array_map(fn (Column $column) => $column->exportHeading(), $this->columns);
    }

    /** @return array<int, string> */
    public function map($row): array
    {
        return array_map(
            fn (Column $column) => $this->neutralise((string) ($column->exportValue($row) ?? '')),
            $this->columns,
        );
    }

    public function chunkSize(): int
    {
        return 500;
    }

    /** @return array<string, string> */
    public function properties(): array
    {
        return $this->confidentialPropertiesArray(
            title: $this->title,
            subject: $this->title,
            user: $this->user,
            description: $this->notice(),
        );
    }

    /** @return array<class-string, callable> */
    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                $sheet = $event->sheet->getDelegate();
                $lastCol = $sheet->getHighestColumn();
                $highestRow = max(1, $sheet->getHighestRow());

                $this->stylePrimaryHeaderRow($sheet, "A1:{$lastCol}1", true, self::REPORT_HEADER_BG, 32);
                $sheet->setAutoFilter("A1:{$lastCol}{$highestRow}");

                $this->autoSizeColumnsWithFilterBuffer($sheet, $this->columnRange('A', $lastCol));

                $sheet->freezePane('A2', 'A2');
                $this->applyConfidentialFooter($sheet, $this->user, 1);
            },
        ];
    }

    /** Prefixes a quote so spreadsheet apps never evaluate the cell as a formula. */
    public function neutralise(string $value): string
    {
        return SpreadsheetCell::neutralise($value);
    }

    private function downloader(): string
    {
        return $this->user?->name ?? 'Pengelola SDM';
    }

    private function notice(): string
    {
        return 'Dokumen Sangat Rahasia — diunduh oleh '.$this->downloader().' pada '.now()->format('d-m-Y H:i').' (UU PDP No. 27/2022)';
    }
}
