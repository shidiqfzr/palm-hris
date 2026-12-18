<?php

namespace App\Exports;

use App\Exports\Concerns\FormatsConfidentialReport;
use App\Models\Training;
use App\Models\User;
use App\Support\SpreadsheetCell;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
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

class TrainingsExport extends DefaultValueBinder implements FromQuery, WithColumnFormatting, WithCustomChunkSize, WithCustomValueBinder, WithEvents, WithHeadings, WithMapping, WithProperties, WithTitle
{
    use FormatsConfidentialReport;

    /** @var array<string, mixed> */
    protected array $filters;

    /**
     * @param  array<string, mixed>  $filters
     */
    public function __construct(
        array $filters = [],
        protected ?Builder $query = null,
        protected ?User $user = null,
    ) {
        $this->filters = $filters;
    }

    public function title(): string
    {
        return 'Daftar Pelatihan';
    }

    public function bindValue(Cell $cell, mixed $value): bool
    {
        if ($this->bindTextColumns($cell, $value, ['W'])) {
            return true;
        }

        return parent::bindValue($cell, $value);
    }

    public function properties(): array
    {
        return $this->confidentialProperties(
            title: 'Daftar Program Pelatihan dan Pengembangan SDM',
            description: 'Ekspor data program pelatihan, jadwal, durasi Man Hours, alokasi biaya, dan investasi SDM PTPN IV Regional V.',
            subject: 'Manajemen Pelatihan & Pengembangan SDM',
            keywords: 'PTPN IV, Regional V, Pelatihan, Diklat, Man Hours, JPL, LPP',
            user: $this->user,
        );
    }

    public function query(): Builder
    {
        if ($this->query !== null) {
            return clone $this->query;
        }

        $query = Training::query()
            ->select('trainings.*')
            ->selectSub(
                DB::table('employee_training')
                    ->whereColumn('employee_training.training_id', 'trainings.id')
                    ->selectRaw('count(*)'),
                'employees_count'
            );

        if (! empty($this->filters['start_date'])) {
            $query->whereDate('tanggal_mulai', '>=', $this->filters['start_date']);
        }

        if (! empty($this->filters['end_date'])) {
            $query->whereDate('tanggal_mulai', '<=', $this->filters['end_date']);
        }

        return $query;
    }

    public function collection(): Collection
    {
        return $this->query()->get();
    }

    public function map($training): array
    {
        $this->rowNumber++;
        $effectiveDays = $training->effective_days ?? 0;
        $individualJpl = $training->individual_jpl ?? 0;

        return [
            $this->rowNumber,
            SpreadsheetCell::neutralise($training->judul),
            SpreadsheetCell::neutralise($training->jenis),
            SpreadsheetCell::neutralise($training->metode),
            SpreadsheetCell::neutralise($training->kategori_pembelajaran ?: '-'),
            SpreadsheetCell::neutralise($training->bidang_pelatihan),
            SpreadsheetCell::neutralise($training->lokasi_pelatihan ?: '-'),
            SpreadsheetCell::neutralise($training->penyelenggara),
            SpreadsheetCell::neutralise($training->pembebanan ?: '-'),
            SpreadsheetCell::neutralise($training->kategori_program ?: '-'),
            SpreadsheetCell::neutralise($training->klasifikasi_sertifikasi ?: '-'),
            SpreadsheetCell::neutralise($training->rkap_sumber ?: '-'),
            $training->tanggal_mulai ? Carbon::parse($training->tanggal_mulai)->format('Y-m-d') : '-',
            $training->tanggal_akhir ? Carbon::parse($training->tanggal_akhir)->format('Y-m-d') : '-',
            $effectiveDays,
            (int) $training->jam_belajar_per_hari,
            $individualJpl,
            (int) ($training->employees_count ?? 0),
            (int) ($training->jumlah_man_hours ?? 0),
            (int) ($training->biaya_tiket_peserta ?? 0),
            (int) ($training->biaya_pelatihan ?? 0),
            (int) $training->total_investasi,
            SpreadsheetCell::neutralise($training->nomor_surat ?: '-'),
            $training->tanggal_surat ? Carbon::parse($training->tanggal_surat)->format('Y-m-d') : '-',
            SpreadsheetCell::neutralise($training->keterangan ?: '-'),
        ];
    }

    /** @return array<string, string> */
    public function columnFormats(): array
    {
        return [
            'M' => NumberFormat::FORMAT_DATE_YYYYMMDD,
            'N' => NumberFormat::FORMAT_DATE_YYYYMMDD,
            'T' => '#,##0',
            'U' => '#,##0',
            'V' => '#,##0',
            'W' => NumberFormat::FORMAT_TEXT,
            'X' => NumberFormat::FORMAT_DATE_YYYYMMDD,
        ];
    }

    public function headings(): array
    {
        return [
            'NO',
            'JUDUL PELATIHAN',
            'JENIS KOMPETENSI',
            'METODE',
            'MODEL PEMBELAJARAN (70-20-10)',
            'BIDANG PELATIHAN',
            'LOKASI PELATIHAN',
            'PENYELENGGARA',
            'PEMBEBANAN',
            'KATEGORI PROGRAM',
            'KLASIFIKASI SERTIFIKASI',
            'POS RKAP',
            'TANGGAL MULAI',
            'TANGGAL AKHIR',
            'HARI EFEKTIF',
            'JAM BELAJAR / HARI',
            'JPL / PESERTA',
            'JUMLAH PESERTA',
            'JUMLAH MAN HOURS',
            'BIAYA TIKET PESERTA (RP)',
            'BIAYA PELATIHAN (RP)',
            'TOTAL INVESTASI (RP)',
            'NOMOR SURAT',
            'TANGGAL SURAT',
            'KETERANGAN',
        ];
    }

    public function registerEvents(): array
    {
        return $this->confidentialSheetEvents(
            lastColumn: 'Y',
            lastAutoSizeColumn: 'X',
            wrapColumns: ['B', 'L', 'Y'],
            user: $this->user,
        );
    }
}
