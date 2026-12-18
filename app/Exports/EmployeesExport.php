<?php

namespace App\Exports;

use App\Exports\Concerns\BuildsConfidentialWorkbook;
use App\Models\Employee;
use App\Models\User;
use App\Services\Import\EmployeeImportColumns;
use App\Services\JobVacancyService;
use App\Services\ManPowerPlanningService;
use App\Support\SpreadsheetCell;
use Illuminate\Database\Eloquent\Builder;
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
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

class EmployeesExport extends DefaultValueBinder implements FromQuery, WithColumnFormatting, WithCustomChunkSize, WithCustomValueBinder, WithEvents, WithHeadings, WithMapping, WithProperties, WithTitle
{
    use BuildsConfidentialWorkbook;

    /** Columns the optional `sort` filter may order by (the directory's sortable columns). */
    private const SORTABLE = ['nama', 'jabatan', 'level', 'rm_level', 'golongan'];

    protected array $filters;

    protected ?User $user;

    public function __construct(array $filters = [], ?User $user = null)
    {
        $this->filters = $filters;
        $this->user = $user;
    }

    public function chunkSize(): int
    {
        return 500;
    }

    public function bindValue(Cell $cell, mixed $value): bool
    {
        $nikCol = EmployeeImportColumns::letter('nik', EmployeeImportColumns::LAYOUT_TABULAR);

        if ($this->bindTextColumns($cell, $value, [$nikCol])) {
            return true;
        }

        return parent::bindValue($cell, $value);
    }

    public function title(): string
    {
        return 'Data Karyawan';
    }

    /**
     * Properti dokumen metadata Excel sesuai regulasi UU PDP No. 27/2022
     * dan tata kelola keamanan informasi BUMN.
     */
    public function properties(): array
    {
        return $this->confidentialPropertiesArray(
            title: 'Master Data Karyawan PTPN IV Regional V',
            subject: 'Data Karyawan & Formasi',
            user: $this->user,
            description: 'Dokumen Sangat Rahasia Data Karyawan diekspor sesuai UU PDP No. 27/2022',
            keywords: 'ptpn4, hris, karyawan, formasi, confidential',
        );
    }

    /**
     * Membangun query data karyawan dengan dukungan filter pencarian dinamis,
     * eager loading tugas rangkap (concurrentJobs), dan efisiensi memori (chunked query streaming).
     */
    public function query(): Builder
    {
        $query = Employee::with(['concurrentJobs']);

        if (! empty($this->filters['niks'])) {
            $niks = is_array($this->filters['niks']) ? $this->filters['niks'] : explode(',', (string) $this->filters['niks']);
            $query->whereIn('nik', $niks);
        }

        if (! empty($this->filters['search'])) {
            $query->search($this->filters['search']);
        }

        if (! empty($this->filters['jabatan'])) {
            $query->where('jabatan', $this->filters['jabatan']);
        }

        if (! empty($this->filters['bidang'])) {
            $query->whereIn('nik', app(ManPowerPlanningService::class)->employeeNiksByBidang((string) $this->filters['bidang']));
        }

        if (! empty($this->filters['level'])) {
            $query->where('level', $this->filters['level']);
        }

        // Ekspor bawaan hanya karyawan aktif; status_kepegawaian (pensiun, menjelang pensiun) mengikuti filter daftar.
        $query->statusKepegawaian((string) ($this->filters['status_kepegawaian'] ?? ''));

        if (! empty($this->filters['rm_level'])) {
            $query->where('rm_level', $this->filters['rm_level']);
        }

        if (! empty($this->filters['unit_kerja'])) {
            $query->where('unit_kerja', $this->filters['unit_kerja']);
        }

        if (! empty($this->filters['golongan'])) {
            $query->where('golongan', $this->filters['golongan']);
        }

        if (! empty($this->filters['status_penugasan'])) {
            $status = $this->filters['status_penugasan'];
            if ($status === 'sementara') {
                $query->where(fn (Builder $q) => $q->whereHas('concurrentJobs')
                    ->orWhereIn(DB::raw("lower(trim(coalesce(status_penugasan, '')))"), JobVacancyService::ACTING_STATUSES));
            } elseif ($status === 'definitif') {
                $query->whereDoesntHave('concurrentJobs')
                    ->where(fn (Builder $q) => $q->whereNull('status_penugasan')
                        ->orWhereNotIn(DB::raw('lower(trim(status_penugasan))'), JobVacancyService::ACTING_STATUSES));
            } else {
                $query->where(fn (Builder $q) => $q->whereHas('concurrentJobs', function ($sub) use ($status) {
                    $sub->where('status_penugasan', $status);
                })->orWhere('status_penugasan', $status));
            }
        }

        if (! empty($this->filters['status_khusus'])) {
            $khusus = $this->filters['status_khusus'];
            if ($khusus === 'sanksi') {
                $query->diperbantukan();
            } elseif ($khusus === 'overflow') {
                $query->overflow();
            } elseif ($khusus === 'ckp') {
                $query->ckp();
            } elseif ($khusus === 'rangkap') {
                $query->whereHas('concurrentJobs');
            }
        }

        if (! empty($this->filters['tahun_masuk'])) {
            $query->whereYear('tmt_bekerja', $this->filters['tahun_masuk']);
        }

        if (! empty($this->filters['bulan_masuk'])) {
            $query->whereMonth('tmt_bekerja', $this->filters['bulan_masuk']);
        }

        // Optional table sort (Daftar Karyawan export); whitelisted, defaults to nama ascending.
        $sort = in_array($this->filters['sort'] ?? null, self::SORTABLE, true) ? $this->filters['sort'] : 'nama';
        $direction = ($this->filters['direction'] ?? 'asc') === 'desc' ? 'desc' : 'asc';

        $query->orderBy($sort, $direction);

        if ($sort !== 'nama') {
            $query->orderBy('nama', 'asc');
        }

        return $query;
    }

    /**
     * Header 25 Kolom Terstandarisasi (Memuat kolom tugas rangkap / penugasan sementara).
     */
    public function headings(): array
    {
        // Urutan kolom dari daftar kolom bersama; map() di bawah wajib menulis nilai dengan urutan yang sama.
        return EmployeeImportColumns::headings(EmployeeImportColumns::LAYOUT_TABULAR);
    }

    /**
     * Transformasi setiap record Employee ke baris Excel dengan format presisi.
     */
    public function map($employee): array
    {
        $formatDate = static function ($date): string {
            if (empty($date)) {
                return '';
            }

            return substr((string) $date, 0, 10);
        };

        // Format rincian tugas rangkap aktif (Plt / Pjs / Diperbantukan)
        $tugasRangkapList = [];
        if ($employee->relationLoaded('concurrentJobs') && $employee->concurrentJobs->isNotEmpty()) {
            foreach ($employee->concurrentJobs as $cj) {
                $status = $cj->status_penugasan ?: Employee::STATUS_PLT;
                $details = [];
                if (! empty($cj->nomor_sk)) {
                    $details[] = 'SK: '.$cj->nomor_sk;
                }
                if (! empty($cj->tmt_awal)) {
                    $details[] = 'TMT: '.$formatDate($cj->tmt_awal);
                }
                $extra = ! empty($details) ? ' ('.implode(', ', $details).')' : '';
                $tugasRangkapList[] = "[{$status}] {$cj->jabatan} — {$cj->unit_kerja}{$extra}";
            }
        }
        $tugasRangkapText = ! empty($tugasRangkapList) ? implode("\n", $tugasRangkapList) : '';

        $clean = static fn (mixed $val): string => SpreadsheetCell::neutralise($val);

        return [
            $clean($employee->nik),
            $clean($employee->nama),
            $clean(Employee::GENDERS[$employee->jenis_kelamin] ?? $employee->jenis_kelamin),
            $clean($employee->tempat_lahir),
            $formatDate($employee->tanggal_lahir),
            $clean($employee->agama),
            $clean($employee->susunan_keluarga),

            $clean($employee->status_karyawan ?? 'Tetap (PKWTT)'),
            $clean($employee->jabatan),
            $clean($employee->level),
            $clean($employee->unit_kerja),
            $clean($employee->golongan),
            $clean($employee->rm_level),
            $clean($employee->status_penugasan ?? 'Definitif'),
            $clean($tugasRangkapText),

            $formatDate($employee->tmt_bekerja),
            $formatDate($employee->tanggal_diangkat_staf),
            $formatDate($employee->tanggal_dalam_jabatan),
            $formatDate($employee->tmt_unit_kerja),
            $clean($employee->jalur_masuk ?? 'Reguler'),
            $employee->job_grade !== null ? (int) $employee->job_grade : '',
            $employee->person_grade !== null ? (int) $employee->person_grade : '',

            $clean($employee->pendidikan_terakhir),
            $clean($employee->sekolah),
            $clean($employee->jurusan),
            $formatDate($employee->tanggal_pensiun),
        ];
    }

    /**
     * Format sel eksplisit untuk mencegah kehilangan leading-zero pada NIK
     * dan memastikan konsistensi format tanggal ISO.
     */
    public function columnFormats(): array
    {
        $layout = EmployeeImportColumns::LAYOUT_TABULAR;
        $formats = [EmployeeImportColumns::letter('nik', $layout) => NumberFormat::FORMAT_TEXT];
        foreach (EmployeeImportColumns::fieldsOfType(EmployeeImportColumns::TYPE_DATE, $layout) as $field) {
            $formats[EmployeeImportColumns::letter($field, $layout)] = NumberFormat::FORMAT_DATE_YYYYMMDD;
        }

        return $formats;
    }

    /**
     * Tata letak dan styling spreadsheet enterprise PTPN IV Regional V.
     */
    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();

                $lastCol = EmployeeImportColumns::lastLetter(EmployeeImportColumns::LAYOUT_TABULAR);
                $highestRow = max(1, $sheet->getHighestRow());
                $tugasRangkapCol = EmployeeImportColumns::letter('tugas_rangkap_penugasan_sementara', EmployeeImportColumns::LAYOUT_TABULAR);

                // 1. Styling Header Seragam (#2F8250) untuk seluruh 25 Kolom (A s.d. Y)
                $this->stylePrimaryHeaderRow($sheet, "A1:{$lastCol}1", true, self::REPORT_HEADER_BG, 32);

                // 2. Wrap text aktif untuk sel data kolom Tugas Rangkap agar multi-tugas tampil bertingkat rapi
                if ($highestRow >= 2) {
                    $sheet->getStyle("{$tugasRangkapCol}2:{$tugasRangkapCol}{$highestRow}")->getAlignment()->setWrapText(true);
                }

                // 3. Aktifkan fitur AutoFilter bawaan Excel pada rentang tabel (A1:Y{N}) sebelum kalkulasi lebar kolom
                $sheet->setAutoFilter("A1:{$lastCol}{$highestRow}");

                // 4. Auto-sizing seluruh kolom A s.d. Y dengan ruang ekstra untuk tombol dropdown AutoFilter
                $this->autoSizeColumnsWithFilterBuffer(
                    $sheet,
                    EmployeeImportColumns::letters(EmployeeImportColumns::LAYOUT_TABULAR),
                    4.0,
                    [$tugasRangkapCol => 45.0],
                );

                // 5. Freeze Pane A2 dengan viewport & sel aktif pada baris data (A2) agar header tidak terpotong saat scroll horizontal
                $sheet->freezePane('A2', 'A2');

                // 6. Pengaturan Halaman Cetak A4 Landscape & Print Footer Keamanan (UU PDP No. 27/2022)
                $this->applyConfidentialFooter($sheet, $this->user, 1);
            },
        ];
    }
}
