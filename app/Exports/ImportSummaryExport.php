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
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

class ImportSummaryExport implements Export, WithMultipleSheets, WithProperties
{
    use BuildsConfidentialWorkbook;

    public function __construct(
        protected array $reportData,
        protected ?User $user = null,
    ) {}

    /** @return array<string, string> */
    public function properties(): array
    {
        return $this->confidentialPropertiesArray(
            title: 'Berita Acara & Rekapitulasi Impor Data Karyawan',
            subject: 'Laporan Rekapitulasi Impor Karyawan',
            user: $this->user,
            description: 'Dokumen Sangat Rahasia Rekapitulasi Impor Data Karyawan diekspor sesuai UU PDP No. 27/2022',
            keywords: 'ptpn4, hris, karyawan, impor, berita acara, confidential',
        );
    }

    public function sheets(): array
    {
        $user = $this->user;

        return [
            new class($this->reportData, $user) implements FromArray, ShouldAutoSize, WithEvents, WithTitle
            {
                use BuildsConfidentialWorkbook;

                public function __construct(
                    protected array $data,
                    protected ?User $user,
                ) {}

                public function title(): string
                {
                    return 'Ringkasan & Metadata';
                }

                public function array(): array
                {
                    $summary = $this->data['summary'] ?? [];
                    $total = $summary['total_processed'] ?? 0;
                    $created = $summary['created'] ?? 0;
                    $updated = $summary['updated'] ?? 0;
                    $unchanged = $summary['unchanged'] ?? 0;
                    $skipped = $summary['skipped'] ?? 0;

                    return [
                        ['DOKUMEN BERITA ACARA & REKAPITULASI IMPOR DATA KARYAWAN'],
                        ['Sistem Informasi Manajemen Talenta & Formasi Karyawan - PTPN IV Regional V'],
                        ['PARAMETER SISTEM', 'NILAI / KETERANGAN'],
                        ['Waktu Eksekusi (WIB)', SpreadsheetCell::neutralise((string) ($this->data['timestamp'] ?? now()->toIso8601String()))],
                        ['Pengelola SDM Pelaksana', SpreadsheetCell::neutralise((string) ($this->data['user_name'] ?? 'Pengelola SDM'))],
                        ['Email Pengelola SDM', SpreadsheetCell::neutralise((string) ($this->data['user_email'] ?? '-'))],
                        ['Alamat IP Pelaksana', SpreadsheetCell::neutralise((string) ($this->data['ip_address'] ?? '127.0.0.1'))],
                        ['Nama Berkas Excel Asal', SpreadsheetCell::neutralise((string) ($this->data['file_name'] ?? '-'))],
                        ['Ukuran Berkas Asal', isset($this->data['file_size']) ? number_format($this->data['file_size'] / 1024, 1).' KB' : '-'],
                        ['Kebijakan Komit', 'Simpan Data Valid (Terisolasi)'],
                        [''],
                        ['RINGKASAN METRIK HASIL IMPOR', 'JUMLAH BARIS', 'PERSENTASE'],
                        ['Total Baris Diproses', $total, '100%'],
                        ['Data Karyawan Baru Ditambahkan', $created, $total > 0 ? round(($created / $total) * 100, 1).'%' : '0%'],
                        ['Data Karyawan Diperbarui (Update Atribut)', $updated, $total > 0 ? round(($updated / $total) * 100, 1).'%' : '0%'],
                        ['Data Karyawan Tetap / Identik (Unchanged)', $unchanged, $total > 0 ? round(($unchanged / $total) * 100, 1).'%' : '0%'],
                        ['Data Ditolak / Tidak Memenuhi Validasi', $skipped, $total > 0 ? round(($skipped / $total) * 100, 1).'%' : '0%'],
                        [''],
                        ['CATATAN INTEGRITAS & TATA KELOLA HR:'],
                        ['1. Data berhasil disimpan secara atomik dan utuh sesuai Pedoman Tata Kelola SDM & Peraturan Kepegawaian.'],
                        ['2. Seluruh aktivitas terekam permanen dalam log audit trail sesuai amanat UU PDP No. 27/2022.'],
                    ];
                }

                public function registerEvents(): array
                {
                    return [
                        AfterSheet::class => function (AfterSheet $event): void {
                            $sheet = $event->sheet->getDelegate();

                            $sheet->mergeCells('A1:C1');
                            $sheet->mergeCells('A2:C2');
                            $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14)->getColor()->setARGB('FF'.self::REPORT_HEADER_BG);
                            $sheet->getStyle('A2')->getFont()->setItalic(true)->setSize(10)->getColor()->setARGB('FF475569');

                            $this->stylePrimaryHeaderRow($sheet, 'A3:B3', false, self::REPORT_HEADER_BG, 24);
                            $this->stylePrimaryHeaderRow($sheet, 'A12:C12', false, self::REPORT_HEADER_BG, 24);

                            $sheet->getStyle('A3:B10')->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setARGB('FF'.self::REPORT_BORDER_COLOR);
                            $sheet->getStyle('A12:C17')->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setARGB('FF'.self::REPORT_BORDER_COLOR);

                            $sheet->getStyle('B12:C17')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

                            $sheet->getStyle('A19')->getFont()->setBold(true)->setSize(10)->getColor()->setARGB('FF334155');
                            $sheet->getStyle('A20:A21')->getFont()->setSize(9)->getColor()->setARGB('FF64748B');

                            $this->applyConfidentialFooter($sheet, $this->user, null);
                        },
                    ];
                }
            },

            new class($this->reportData, $user) extends DefaultValueBinder implements FromArray, ShouldAutoSize, WithColumnFormatting, WithCustomValueBinder, WithEvents, WithHeadings, WithTitle
            {
                use BuildsConfidentialWorkbook;

                public function __construct(
                    protected array $data,
                    protected ?User $user,
                ) {}

                public function bindValue(Cell $cell, mixed $value): bool
                {
                    if ($this->bindTextColumns($cell, $value, ['C'])) {
                        return true;
                    }

                    return parent::bindValue($cell, $value);
                }

                public function title(): string
                {
                    return 'Daftar Data Diproses';
                }

                public function headings(): array
                {
                    return [
                        'NO',
                        'STATUS AKSI',
                        'NIK',
                        'NAMA LENGKAP',
                        'JABATAN',
                        'UNIT KERJA',
                        'STRATA',
                        'GOLONGAN',
                        'RM BAND',
                        'STATUS KARYAWAN',
                    ];
                }

                /** @return array<string, string> */
                public function columnFormats(): array
                {
                    return ['C' => NumberFormat::FORMAT_TEXT];
                }

                public function array(): array
                {
                    $rows = $this->data['rows'] ?? [];
                    $export = [];
                    $no = 1;

                    foreach ($rows as $row) {
                        $action = $row['action'] ?? ($row['status'] ?? 'BARU');
                        $actionLabel = match ($action) {
                            'CREATE', 'BARU' => 'DATA BARU',
                            'UPDATE' => 'DIPERBARUI',
                            'UNCHANGED', 'TETAP' => 'TETAP (IDENTIK)',
                            default => $action,
                        };

                        $export[] = [
                            $no++,
                            $actionLabel,
                            SpreadsheetCell::neutralise((string) ($row['nik'] ?? '')),
                            FailedEmployeesExport::sanitizeCellValue($row['nama'] ?? ''),
                            FailedEmployeesExport::sanitizeCellValue($row['jabatan'] ?? ''),
                            FailedEmployeesExport::sanitizeCellValue($row['unit_kerja'] ?? ''),
                            FailedEmployeesExport::sanitizeCellValue($row['level'] ?? ''),
                            FailedEmployeesExport::sanitizeCellValue($row['golongan'] ?? '-'),
                            FailedEmployeesExport::sanitizeCellValue($row['rm_level'] ?? '-'),
                            FailedEmployeesExport::sanitizeCellValue($row['status_karyawan'] ?? '-'),
                        ];
                    }

                    return $export;
                }

                public function registerEvents(): array
                {
                    return [
                        AfterSheet::class => function (AfterSheet $event): void {
                            $sheet = $event->sheet->getDelegate();
                            $lastRow = max(1, count($this->data['rows'] ?? []) + 1);

                            $this->stylePrimaryHeaderRow($sheet, 'A1:J1', true, self::REPORT_HEADER_BG, 32);
                            $sheet->setAutoFilter("A1:J{$lastRow}");

                            if ($lastRow > 1) {
                                $sheet->getStyle("A1:J{$lastRow}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setARGB('FF'.self::REPORT_BORDER_COLOR);
                                $sheet->getStyle("A2:A{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                                $sheet->getStyle("B2:B{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                                $sheet->getStyle("C2:C{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                            }

                            $this->autoSizeColumnsWithFilterBuffer($sheet, $this->columnRange('A', 'J'));

                            $sheet->freezePane('A2', 'A2');
                            $this->applyConfidentialFooter($sheet, $this->user, 1);
                        },
                    ];
                }
            },
        ];
    }
}
