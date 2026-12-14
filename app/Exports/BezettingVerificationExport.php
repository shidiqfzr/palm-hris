<?php

namespace App\Exports;

use App\Exports\Concerns\BuildsConfidentialWorkbook;
use App\Models\User;
use App\Support\SpreadsheetCell;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithProperties;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

/**
 * Daftar verifikasi SDM untuk satu proses Rekonstruksi Riwayat dari Bezetting (SECURITY.md §4.4): riwayat per karyawan,
 * perpindahan yang belum tercatat, celah bulan, yang keluar dari daftar, serta (selama proses terbuka) karyawan yang
 * dikecualikan dan baris berkas yang tidak terbaca.
 * Memuat NIK utuh untuk pemeriksaan terhadap dokumen asli; setiap unduhan dicatat oleh pemanggil.
 *
 * @param  array<string, list<list<string>>>  $sheets  judul lembar -> baris (tanpa judul kolom)
 */
class BezettingVerificationExport implements Export, WithMultipleSheets, WithProperties
{
    use BuildsConfidentialWorkbook;

    /** Sheet order and headings; only the sheets the caller passes are written (a saved run has no exclusions left to read). */
    public const HEADINGS = [
        'Riwayat yang ditulis' => ['NIK', 'Nama', 'Jabatan', 'Unit Kerja', 'Status Penugasan', 'Mulai', 'Asal Tanggal Mulai', 'Selesai', 'Alasan Tanggal Selesai', 'Jenis Perubahan', 'Sumber', 'Teks Berkas'],
        'Perubahan perlu diperiksa' => ['NIK', 'Nama', 'Bulan pada Bezetting', 'Dari', 'Ke', 'Catatan', 'Yang Perlu Dilakukan'],
        'Celah bulan' => ['NIK', 'Nama', 'Bulan pada Bezetting', 'Yang Perlu Dilakukan'],
        'Keluar dari daftar' => ['NIK', 'Nama', 'Terakhir Terlihat', 'Yang Perlu Dilakukan'],
        'Dikecualikan' => ['NIK', 'Nama', 'Alasan', 'Periode', 'Yang Perlu Dilakukan'],
        'Baris tidak terbaca' => ['Periode', 'Baris pada Berkas', 'Kendala'],
    ];

    /** @param array<string, list<list<string>>> $sheets */
    public function __construct(
        private array $sheets,
        private readonly ?User $user = null,
    ) {}

    /** @return array<string, string> */
    public function properties(): array
    {
        return $this->confidentialPropertiesArray(
            title: 'Daftar Verifikasi Rekonstruksi Bezetting Bulanan',
            subject: 'Verifikasi Riwayat Karir & Penempatan Bezetting',
            user: $this->user,
            description: 'Dokumen Sangat Rahasia Daftar Verifikasi Bezetting (NIK utuh) diekspor sesuai UU PDP No. 27/2022',
            keywords: 'ptpn4, hris, bezetting, verifikasi, confidential',
        );
    }

    public function sheets(): array
    {
        $result = [];
        foreach (self::HEADINGS as $title => $headings) {
            if (! array_key_exists($title, $this->sheets)) {
                continue;
            }
            $rows = array_map(fn (array $row) => array_map([SpreadsheetCell::class, 'neutralise'], $row), $this->sheets[$title] ?? []);
            $hasNikFirst = ($headings[0] ?? null) === 'NIK';
            $user = $this->user;

            $result[] = new class($title, $headings, $rows, $hasNikFirst, $user) extends DefaultValueBinder implements FromArray, ShouldAutoSize, WithColumnFormatting, WithCustomValueBinder, WithEvents, WithHeadings, WithTitle
            {
                use BuildsConfidentialWorkbook;

                /**
                 * @param  list<string>  $headings
                 * @param  list<list<string>>  $rows
                 */
                public function __construct(
                    private string $title,
                    private array $headings,
                    private array $rows,
                    private bool $hasNikFirst,
                    private ?User $user,
                ) {}

                public function bindValue(Cell $cell, mixed $value): bool
                {
                    if ($this->hasNikFirst && $this->bindTextColumns($cell, $value, ['A'])) {
                        return true;
                    }

                    return parent::bindValue($cell, $value);
                }

                public function array(): array
                {
                    return $this->rows;
                }

                public function headings(): array
                {
                    return $this->headings;
                }

                public function title(): string
                {
                    return $this->title;
                }

                /** @return array<string, string> */
                public function columnFormats(): array
                {
                    return $this->hasNikFirst ? ['A' => NumberFormat::FORMAT_TEXT] : [];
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
            };
        }

        return $result;
    }
}
