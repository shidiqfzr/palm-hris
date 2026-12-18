<?php

namespace App\Exports;

use App\Exports\Concerns\FormatsConfidentialReport;
use App\Models\EmployeeAssessment;
use App\Models\User;
use App\Support\SpreadsheetCell;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithCustomChunkSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithProperties;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

/**
 * Ekspor Excel Daftar Riwayat Asesmen Kompetensi (UU PDP No. 27/2022 & OWASP CWE-1236).
 */
class AssessmentsExport extends DefaultValueBinder implements FromQuery, WithColumnFormatting, WithCustomChunkSize, WithCustomValueBinder, WithEvents, WithHeadings, WithMapping, WithProperties, WithTitle
{
    use FormatsConfidentialReport;

    public function bindValue(Cell $cell, mixed $value): bool
    {
        if ($this->bindTextColumns($cell, $value, ['B'])) {
            return true;
        }

        return parent::bindValue($cell, $value);
    }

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
        return 'Riwayat Asesmen';
    }

    /** @return list<string> */
    public function headings(): array
    {
        return [
            'NO',
            'NIK',
            'NAMA KARYAWAN',
            'JABATAN (SAAT ASESMEN)',
            'UNIT KERJA (SAAT ASESMEN)',
            'RM BAND (SAAT ASESMEN)',
            'TANGGAL ASESMEN',
            'TANGGAL KEDALUWARSA',
            'STATUS MASA BERLAKU',
            'SKOR ASESMEN',
            'KATEGORI HASIL',
            'LEMBAGA ASESMEN',
            'KETERANGAN / KOMPETENSI',
            'CATATAN',
        ];
    }

    /**
     * @param  EmployeeAssessment  $assessment
     * @return list<int|float|string>
     */
    public function map($assessment): array
    {
        $this->rowNumber++;

        $statusLabel = $assessment->validityBadge()['label'];

        return [
            $this->rowNumber,
            SpreadsheetCell::neutralise($assessment->employee_nik),
            SpreadsheetCell::neutralise($assessment->employee?->nama),
            SpreadsheetCell::neutralise($assessment->jabatan),
            SpreadsheetCell::neutralise($assessment->unit_kerja),
            SpreadsheetCell::neutralise($assessment->rm_level),
            $assessment->tanggal_pelaksanaan?->format('Y-m-d') ?? '',
            $assessment->expired_at?->format('Y-m-d') ?? '',
            SpreadsheetCell::neutralise($statusLabel),
            $assessment->skor !== null ? (float) $assessment->skor : '',
            SpreadsheetCell::neutralise($assessment->kategori_hasil),
            SpreadsheetCell::neutralise($assessment->lembaga_asesmen),
            SpreadsheetCell::neutralise($assessment->keterangan_kompetensi),
            SpreadsheetCell::neutralise($assessment->keterangan),
        ];
    }

    /** @return array<string, string> */
    public function columnFormats(): array
    {
        return [
            'B' => NumberFormat::FORMAT_TEXT,
            'G' => NumberFormat::FORMAT_DATE_YYYYMMDD,
            'H' => NumberFormat::FORMAT_DATE_YYYYMMDD,
            'J' => '0.00',
        ];
    }

    /** @return array<string, string> */
    public function properties(): array
    {
        return $this->confidentialProperties(
            title: 'Laporan Riwayat Asesmen Kompetensi Karyawan PTPN IV Regional V',
            description: 'Dokumen Sangat Rahasia Hasil Asesmen Kompetensi Karyawan — UU PDP No. 27/2022',
            subject: 'Riwayat Asesmen Kompetensi & Masa Berlaku',
            keywords: 'ptpn4, hris, penilaian, asesmen, kompetensi, confidential',
            user: $this->user,
        );
    }

    /** @return array<class-string, callable> */
    public function registerEvents(): array
    {
        return $this->confidentialSheetEvents(
            lastColumn: 'N',
            lastAutoSizeColumn: 'L',
            wrapColumns: ['M', 'N'],
            user: $this->user,
        );
    }
}
