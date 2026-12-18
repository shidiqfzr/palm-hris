<?php

namespace App\Exports;

use App\Exports\Concerns\BuildsConfidentialWorkbook;
use App\Models\User;
use App\Support\SpreadsheetCell;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithProperties;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;

/**
 * Berkas unduhan baris gagal: lembar pertama tetap berbentuk templat impor (dapat diunggah ulang),
 * lembar kedua memuat nama pengakses dan waktu unduh karena berkas berisi data pribadi (DESIGN.md §11).
 * Impor hanya membaca lembar pertama.
 */
class FailedEmployeesWorkbook implements Export, WithMultipleSheets, WithProperties
{
    use BuildsConfidentialWorkbook;

    public function __construct(
        protected array $failedRows,
        protected string $accessorName,
        protected string $accessedAt,
        protected ?User $user = null,
    ) {}

    /** @return array<string, string> */
    public function properties(): array
    {
        return $this->confidentialPropertiesArray(
            title: 'Baris Gagal Validasi Impor Data Karyawan',
            subject: 'Daftar Baris Gagal Impor Karyawan',
            user: $this->user,
            description: 'Dokumen Sangat Rahasia Baris Gagal Impor Karyawan diekspor sesuai UU PDP No. 27/2022',
            keywords: 'ptpn4, hris, karyawan, impor gagal, confidential',
        );
    }

    public function sheets(): array
    {
        $info = [
            ['Dokumen Sangat Rahasia: berisi data pribadi karyawan (UU No. 27/2022). Dilarang disebarluaskan.'],
            ['Diunduh oleh', SpreadsheetCell::neutralise($this->accessorName)],
            ['Waktu unduh', SpreadsheetCell::neutralise($this->accessedAt)],
            ['Jumlah baris gagal', count($this->failedRows)],
        ];
        $user = $this->user;

        return [
            new FailedEmployeesExport($this->failedRows, $user),
            new class($info, $user) implements FromArray, ShouldAutoSize, WithEvents, WithTitle
            {
                use BuildsConfidentialWorkbook;

                public function __construct(
                    private array $rows,
                    private ?User $user,
                ) {}

                public function array(): array
                {
                    return $this->rows;
                }

                public function title(): string
                {
                    return 'Informasi Unduhan';
                }

                /** @return array<class-string, callable> */
                public function registerEvents(): array
                {
                    return [
                        AfterSheet::class => function (AfterSheet $event): void {
                            $sheet = $event->sheet->getDelegate();
                            $sheet->getStyle('A1')->getFont()->setBold(true)->getColor()->setRGB(self::REPORT_ERROR_HEADER_BG);
                            $this->applyConfidentialFooter($sheet, $this->user, null);
                        },
                    ];
                }
            },
        ];
    }
}
