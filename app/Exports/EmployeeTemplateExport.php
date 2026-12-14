<?php

namespace App\Exports;

use App\Exports\Concerns\BuildsImportTemplate;
use App\Exports\Sheets\EmployeeTemplateDataSheet;
use App\Exports\Sheets\EmployeeTemplateFormasiSheet;
use App\Exports\Sheets\EmployeeTemplateReferenceSheet;
use App\Models\User;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithProperties;

class EmployeeTemplateExport implements Export, WithMultipleSheets, WithProperties
{
    use BuildsImportTemplate;

    public function __construct(private readonly ?User $user = null) {}

    /**
     * @return array<string, string>
     */
    public function properties(): array
    {
        return $this->templatePropertiesArray(
            'Template Impor Data Karyawan',
            'Template Baku Impor Data Induk & Penempatan Karyawan PTPN IV Regional V',
            $this->user,
        );
    }

    /**
     * Mengembalikan multi-sheet workbook:
     * 1. Sheet 'Data Karyawan' dengan in-cell dropdown data validations (Jabatan mengikuti Unit Kerja).
     * 2. Sheet 'Formasi per Unit' memuat katalog Formasi Jabatan (strata, RM Band, bidang, kuota, sisa).
     * 3. Sheet 'Referensi Master Data' memuat Unit Kerja, Golongan, dan kamus kategori.
     */
    public function sheets(): array
    {
        return [
            new EmployeeTemplateDataSheet,
            new EmployeeTemplateFormasiSheet,
            new EmployeeTemplateReferenceSheet,
        ];
    }
}
