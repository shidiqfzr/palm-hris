<?php

namespace Tests\Feature\DataTable;

use App\Exports\DataTableExport;
use App\Models\User;
use App\Support\DataTable\Column;
use Maatwebsite\Excel\Concerns\WithCustomChunkSize;
use Maatwebsite\Excel\Events\AfterSheet;
use Maatwebsite\Excel\Sheet;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use Tests\Fixtures\DataTable\FixtureRow;
use Tests\TestCase;

class DataTableExportTest extends TestCase
{
    private function export(?User $user = null): DataTableExport
    {
        $columns = [
            Column::make('nama', 'Nama')->exportable(),
            Column::make('layar', 'Layar'),
            Column::make('kode', 'Kode')->exportable('Kode Unik'),
            Column::make('rahasia', 'Rahasia')->exportable('Tersembunyi', fn ($row) => 'x-'.$row->kode)->exportOnly(),
        ];

        return new DataTableExport(FixtureRow::query(), $columns, 'Tabel Uji', $user);
    }

    public function test_headings_and_rows_follow_exportable_columns(): void
    {
        $export = $this->export();
        $row = new FixtureRow(['nama' => 'Budi', 'kode' => 'K01']);

        $this->assertSame(['Nama', 'Kode Unik', 'Tersembunyi'], $export->headings());
        $this->assertSame(['Budi', 'K01', 'x-K01'], $export->map($row));
    }

    public function test_formula_prefixes_are_neutralised(): void
    {
        $export = $this->export();

        foreach (['=SUM(A1)', '+1', '-1', '@cmd', "\tx", "\rx"] as $payload) {
            $this->assertSame("'".$payload, $export->map(new FixtureRow(['nama' => $payload, 'kode' => 'K']))[0]);
        }

        $this->assertSame('aman', $export->map(new FixtureRow(['nama' => 'aman', 'kode' => null]))[0]);
        $this->assertSame('', $export->map(new FixtureRow(['nama' => 'aman', 'kode' => null]))[1]);
    }

    public function test_chunk_size_is_500(): void
    {
        // Query exports only honour WithCustomChunkSize; WithChunkReading applies to imports.
        $this->assertInstanceOf(WithCustomChunkSize::class, $this->export());
        $this->assertSame(500, $this->export()->chunkSize());
    }

    public function test_properties_and_sheet_events_follow_corporate_standard(): void
    {
        $this->travelTo('2026-11-06 10:00:00');
        $user = User::factory()->make(['name' => 'Siti Admin']);
        $export = $this->export($user);

        $properties = $export->properties();

        $this->assertStringContainsString('Siti Admin', $properties['creator']);
        $this->assertSame('Tabel Uji', $properties['title']);
        $this->assertSame('PT Perkebunan Nusantara IV (Persero) Regional V', $properties['company']);
        $this->assertSame('HR Confidential Document', $properties['category']);
        $this->assertStringContainsString('Siti Admin', $properties['description']);

        $events = $export->registerEvents();
        $this->assertArrayHasKey(AfterSheet::class, $events);

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray($export->headings(), null, 'A1');
        ($events[AfterSheet::class])(new AfterSheet(new Sheet($sheet), $export));

        $this->assertSame('A2', $sheet->getFreezePane());
        $this->assertSame('A2', $sheet->getSelectedCells());
        $this->assertSame('A1:C1', $sheet->getAutoFilter()->getRange());
        $this->assertSame('2F8250', strtoupper($sheet->getStyle('A1')->getFill()->getStartColor()->getRGB()));
        $this->assertSame(PageSetup::ORIENTATION_LANDSCAPE, $sheet->getPageSetup()->getOrientation());
        $this->assertStringContainsString('UU PDP No. 27/2022', $sheet->getHeaderFooter()->getOddFooter());
    }
}
