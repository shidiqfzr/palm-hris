<?php

namespace App\Exports;

use App\Exports\Concerns\FormatsConfidentialReport;
use App\Models\Evaluation;
use App\Models\User;
use App\Support\SpreadsheetCell;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithCustomChunkSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithProperties;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

/**
 * Ekspor Excel Daftar Evaluasi Kinerja Tahunan & 9-Box (UU PDP No. 27/2022 & OWASP CWE-1236).
 */
class EvaluationsExport implements FromQuery, WithColumnFormatting, WithCustomChunkSize, WithEvents, WithHeadings, WithMapping, WithProperties, WithTitle
{
    use FormatsConfidentialReport;

    public function __construct(
        private readonly Builder $query,
        private readonly ?User $user = null,
    ) {}

    public function query(): Builder
    {
        return $this->query;
    }

    public function title(): string
    {
        return 'Evaluasi Tahunan';
    }

    /** @return list<string> */
    public function headings(): array
    {
        return [
            'NO',
            'NIK',
            'NAMA KARYAWAN',
            'JABATAN',
            'UNIT KERJA',
            'RM BAND',
            'TAHUN',
            'SISTEM KINERJA',
            'SKOR KINERJA',
            'PERFORMANCE RATING',
            'SKOR CLI',
            'KATEGORI 9-BOX',
            'BIDANG TUGAS',
            'KETERANGAN',
        ];
    }

    /**
     * @param  Evaluation  $evaluation
     * @return list<int|float|string>
     */
    public function map($evaluation): array
    {
        $this->rowNumber++;

        return [
            $this->rowNumber,
            SpreadsheetCell::neutralise($evaluation->employee_nik),
            SpreadsheetCell::neutralise($evaluation->employee?->nama),
            SpreadsheetCell::neutralise($evaluation->employee?->jabatan),
            SpreadsheetCell::neutralise($evaluation->employee?->unit_kerja),
            SpreadsheetCell::neutralise($evaluation->employee?->rm_level),
            (int) $evaluation->tahun,
            SpreadsheetCell::neutralise($evaluation->sistem_kinerja),
            $evaluation->skor_smkbk_9box !== null ? (float) $evaluation->skor_smkbk_9box : '',
            SpreadsheetCell::neutralise($evaluation->performance_rating),
            $evaluation->skor_cli_9box !== null ? (float) $evaluation->skor_cli_9box : '',
            SpreadsheetCell::neutralise($evaluation->kategori_9box),
            SpreadsheetCell::neutralise($evaluation->bidang_tugas),
            SpreadsheetCell::neutralise($evaluation->keterangan),
        ];
    }

    /** @return array<string, string> */
    public function columnFormats(): array
    {
        return [
            'B' => NumberFormat::FORMAT_TEXT,
            'I' => '0.00',
            'K' => '0.00',
        ];
    }

    /** @return array<string, string> */
    public function properties(): array
    {
        return $this->confidentialProperties(
            title: 'Laporan Evaluasi Kinerja & 9-Box Karyawan PTPN IV Regional V',
            description: 'Dokumen Sangat Rahasia Evaluasi Kinerja & Potensi Karyawan — UU PDP No. 27/2022',
            subject: 'Evaluasi Kinerja Tahunan (SMK-BK/APMS) & Matriks Talenta 9-Box',
            keywords: 'ptpn4, hris, penilaian, evaluasi, 9-box, confidential',
            user: $this->user,
        );
    }

    /** @return array<class-string, callable> */
    public function registerEvents(): array
    {
        return $this->confidentialSheetEvents(
            lastColumn: 'N',
            lastAutoSizeColumn: 'M',
            wrapColumns: ['N'],
            user: $this->user,
        );
    }
}
