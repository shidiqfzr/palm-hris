<?php

namespace App\Exports;

use App\Exports\Concerns\BuildsConfidentialWorkbook;
use App\Models\Training;
use App\Models\User;
use App\Services\ManPowerPlanningService;
use App\Services\TrainingRecapService;
use App\Support\SpreadsheetCell;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Ekspor Buku Kerja Laporan Program Pelatihan & Pengembangan SDM 3 Lembar:
 * 1. Rekap Bulanan & Alokasi Biaya (Jan-Des, JPL/Org, LPP vs Non-LPP, RSPO/ISPO)
 * 2. Rincian Peserta Diklat (Format 30 Kolom Diklat Holding)
 * 3. Kepatuhan PLDP & Sertifikasi Karpim (RM-1, RM-2, RM-3)
 */
class TrainingRecapExport
{
    use BuildsConfidentialWorkbook;

    public function __construct(
        private readonly TrainingRecapService $recapService,
        private readonly int $year,
        private readonly ?User $user = null,
    ) {}

    public function download(): StreamedResponse
    {
        if (PHP_SAPI !== 'cli') {
            @set_time_limit(180);
        }

        $spreadsheet = $this->createConfidentialSpreadsheet(
            "Laporan Program Pelatihan & Pengembangan SDM {$this->year}",
            'Rekapitulasi Diklat, Alokasi Biaya & Kepatuhan PLDP',
            $this->user,
        );

        $overview = $this->recapService->annualOverview($this->year);
        $pldp = $this->recapService->pldpComplianceSummary();

        // Sheet 1: Rekap Bulanan & Alokasi Biaya
        $sheet1 = $spreadsheet->getActiveSheet();
        $sheet1->setTitle('Rekap Bulanan & Alokasi Biaya');
        $this->buildMonthlySheet($sheet1, $overview);

        // Sheet 2: Rincian Peserta Diklat (30 Kolom Holding)
        $sheet2 = $spreadsheet->createSheet();
        $sheet2->setTitle('Rincian Peserta Diklat');
        $this->buildParticipantSheet($sheet2);

        // Sheet 3: Kepatuhan PLDP & Sertifikasi
        $sheet3 = $spreadsheet->createSheet();
        $sheet3->setTitle('Kepatuhan PLDP & Sertifikasi');
        $this->buildPldpSheet($sheet3, $pldp);

        $fileName = "Laporan_Program_Pelatihan_SDM_{$this->year}_".now()->format('Ymd_His').'.xlsx';

        return $this->streamWorkbook($spreadsheet, $fileName);
    }

    /**
     * @param  array<string, mixed>  $overview
     */
    private function buildMonthlySheet(Worksheet $sheet, array $overview): void
    {
        $kpi = $overview['kpi'];
        $sheet->setCellValue('A1', "LAPORAN REALISASI PROGRAM PELATIHAN & PENGEMBANGAN SDM TAHUN {$this->year}");
        $sheet->setCellValue('A2', 'DOKUMEN SANGAT RAHASIA — PT PERKEBUNAN NUSANTARA IV REGIONAL V');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $sheet->getStyle('A2')->getFont()->setBold(true)->setSize(10);

        $sheet->fromArray([
            ['Karpim Aktif', $kpi['karpim_count'], 'Karpel Aktif', $kpi['karpel_count'], 'Total Karyawan Aktif', $kpi['active_headcount'], 'Rata-rata JPL / Org', $kpi['avg_jpl_per_employee']],
            ['Total Program', $kpi['total_programs'], 'Total Partisipasi', $kpi['total_participations'], 'Total Man Hours', $kpi['total_man_hours'], 'Total Investasi (Rp)', $kpi['total_investasi']],
        ], null, 'A4');

        $headers = [
            'BULAN',
            'JUMLAH PROGRAM',
            'JUMLAH PESERTA (ORG)',
            'MAN HOURS (JPL)',
            'JPL / KARYAWAN',
            'BIAYA PELATIHAN (RP)',
            'BIAYA TIKET (RP)',
            'TOTAL INVESTASI (RP)',
            'ALOKASI LPP (RP)',
            'ALOKASI NON-LPP (RP)',
            'SERTIFIKASI RSPO/ISPO (RP)',
        ];
        $sheet->fromArray($headers, null, 'A7');
        $this->stylePrimaryHeaderRow($sheet, 'A7:K7');

        $r = 8;
        foreach ($overview['monthly'] as $row) {
            $sheet->fromArray([
                $row['label'],
                $row['programs'],
                $row['participations'],
                $row['man_hours'],
                $row['jpl_per_employee'],
                $row['biaya_pelatihan'],
                $row['biaya_tiket'],
                $row['total_investasi'],
                $row['biaya_lpp'],
                $row['biaya_non_lpp'],
                $row['biaya_sertifikasi_rspo_ispo'],
            ], null, 'A'.$r);
            $r++;
        }

        // Baris Total
        $sheet->fromArray([
            'TOTAL TAHUN '.$this->year,
            $kpi['total_programs'],
            $kpi['total_participations'],
            $kpi['total_man_hours'],
            $kpi['avg_jpl_per_employee'],
            $kpi['biaya_pelatihan'],
            $kpi['biaya_tiket'],
            $kpi['total_investasi'],
            (int) collect($overview['monthly'])->sum('biaya_lpp'),
            (int) collect($overview['monthly'])->sum('biaya_non_lpp'),
            (int) collect($overview['monthly'])->sum('biaya_sertifikasi_rspo_ispo'),
        ], null, 'A'.$r);
        $sheet->getStyle("A{$r}:K{$r}")->getFont()->setBold(true);

        $sheet->getStyle("F8:K{$r}")->getNumberFormat()->setFormatCode('#,##0');
        foreach (range('A', 'K') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $this->applyConfidentialFooter($sheet, $this->user, 7);
    }

    private function buildParticipantSheet(Worksheet $sheet): void
    {
        $headers = [
            'NO',
            'NAMA',
            'NIK',
            'JABATAN',
            'UNIT KERJA',
            'LEVEL',
            'JUDUL PELATIHAN',
            'LOKASI PELATIHAN',
            'METODE PEMBELAJARAN',
            'KATEGORI PEMBELAJARAN',
            'PEMBEBANAN',
            'BULAN PELAKSANAAN',
            'URUTAN BULAN',
            'RKAP YANG DIGUNAKAN',
            'VENDOR PELATIHAN',
            'TANGGAL PELAKSANAAN',
            'JUMLAH HARI',
            'JAM BELAJAR PER HARI',
            'JAM PEMBELAJARAN',
            'JUMLAH ORANG',
            'JUMLAH MAN HOURS',
            'KATEGORI PROGRAM',
            'TIKET PESERTA (RP)',
            'BIAYA PELATIHAN/KEGIATAN (RP)',
            'NOMOR SURAT',
            'TANGGAL SURAT',
            'JENIS PELATIHAN',
            'BIDANG PELATIHAN',
            'METODE PELATIHAN',
            'TAHUN PELAKSANAAN',
        ];
        $sheet->fromArray($headers, null, 'A1');
        $this->stylePrimaryHeaderRow($sheet, 'A1:AD1');
        $sheet->freezePane('A2');

        $rows = DB::table('employee_training as et')
            ->join('trainings as t', 't.id', '=', 'et.training_id')
            ->join('employees as e', 'e.nik', '=', 'et.employee_nik')
            ->whereYear('t.tanggal_mulai', $this->year)
            ->orderBy('t.tanggal_mulai')
            ->orderBy('t.id')
            ->orderBy('e.nama')
            ->select([
                'e.nik',
                'e.nama',
                'e.jabatan as emp_jabatan',
                'e.unit_kerja as emp_unit_kerja',
                'e.rm_level as emp_rm_level',
                'et.jabatan as pivot_jabatan',
                'et.unit_kerja as pivot_unit_kerja',
                'et.rm_level as pivot_rm_level',
                'et.biaya_tiket',
                'et.biaya_pelatihan',
                'et.jumlah_hari as pivot_jumlah_hari',
                'et.jam_belajar_per_hari as pivot_jam_belajar',
                't.judul',
                't.lokasi_pelatihan',
                't.kategori_pembelajaran',
                't.pembebanan',
                't.rkap_sumber',
                't.penyelenggara',
                't.tanggal_mulai',
                't.tanggal_akhir',
                't.jadwal_detail',
                't.jumlah_hari as training_jumlah_hari',
                't.jam_belajar_per_hari as training_jam_belajar',
                't.kategori_program',
                't.nomor_surat',
                't.tanggal_surat',
                't.jenis',
                't.bidang_pelatihan',
                't.metode',
            ])
            ->cursor();

        $no = 0;
        $rowIdx = 2;

        foreach ($rows as $row) {
            $no++;
            $start = $row->tanggal_mulai ? Carbon::parse($row->tanggal_mulai) : null;
            $end = $row->tanggal_akhir ? Carbon::parse($row->tanggal_akhir) : null;
            $monthNum = $start ? (int) $start->month : 1;
            $monthName = ManPowerPlanningService::MONTHS[$monthNum] ?? '-';
            $dateText = $row->jadwal_detail
                ?: ($start ? $start->copy()->locale('id')->translatedFormat('d M Y') : '-')
                    .($end && $start && ! $end->isSameDay($start)
                        ? ' - '.$end->copy()->locale('id')->translatedFormat('d M Y')
                        : '');

            $effectiveDays = ($row->training_jumlah_hari !== null && (int) $row->training_jumlah_hari > 0)
                ? (int) $row->training_jumlah_hari
                : ($start && $end ? $start->diffInDays($end) + 1 : 0);
            $defaultHours = (int) ($row->training_jam_belajar ?? 0);

            $days = $row->pivot_jumlah_hari !== null ? (int) $row->pivot_jumlah_hari : $effectiveDays;
            $hours = $row->pivot_jam_belajar !== null ? (int) $row->pivot_jam_belajar : $defaultHours;
            $jpl = max(0, $days) * max(0, $hours);

            $tier = Training::deriveLearningMethodTier($row->kategori_pembelajaran);
            $metodePembelajaranLabel = $tier !== null
                ? (filled($row->jenis) ? $row->jenis : 'Kompetensi')." - Metode {$tier}"
                : '-';

            $sheet->fromArray([
                $no,
                SpreadsheetCell::neutralise((string) $row->nama),
                SpreadsheetCell::neutralise((string) $row->nik),
                SpreadsheetCell::neutralise((string) ($row->pivot_jabatan ?: $row->emp_jabatan)),
                SpreadsheetCell::neutralise((string) ($row->pivot_unit_kerja ?: $row->emp_unit_kerja)),
                SpreadsheetCell::neutralise((string) ($row->pivot_rm_level ?: ($row->emp_rm_level ?: '-'))),
                SpreadsheetCell::neutralise((string) $row->judul),
                SpreadsheetCell::neutralise((string) ($row->lokasi_pelatihan ?: '-')),
                SpreadsheetCell::neutralise($metodePembelajaranLabel),
                SpreadsheetCell::neutralise((string) ($row->kategori_pembelajaran ?: '-')),
                SpreadsheetCell::neutralise((string) ($row->pembebanan ?: '-')),
                $monthName,
                $monthNum,
                SpreadsheetCell::neutralise((string) ($row->rkap_sumber ?: '-')),
                SpreadsheetCell::neutralise((string) $row->penyelenggara),
                SpreadsheetCell::neutralise($dateText),
                $days,
                $hours,
                $jpl,
                1,
                $jpl,
                SpreadsheetCell::neutralise((string) ($row->kategori_program ?: '-')),
                (int) ($row->biaya_tiket ?? 0),
                (int) ($row->biaya_pelatihan ?? 0),
                SpreadsheetCell::neutralise((string) ($row->nomor_surat ?: '-')),
                $row->tanggal_surat ? Carbon::parse($row->tanggal_surat)->format('Y-m-d') : '-',
                SpreadsheetCell::neutralise((string) $row->jenis),
                SpreadsheetCell::neutralise((string) $row->bidang_pelatihan),
                SpreadsheetCell::neutralise((string) $row->metode),
                $this->year,
            ], null, 'A'.$rowIdx);
            $this->writeTextCell($sheet, 'C'.$rowIdx, SpreadsheetCell::neutralise((string) $row->nik));
            $rowIdx++;
        }

        foreach ([
            'A' => 6, 'B' => 28, 'C' => 14, 'D' => 28, 'E' => 26, 'F' => 10,
            'G' => 38, 'H' => 22, 'I' => 24, 'J' => 24, 'K' => 14, 'L' => 16,
            'M' => 12, 'N' => 36, 'O' => 28, 'P' => 24, 'Q' => 12, 'R' => 14,
            'S' => 14, 'T' => 12, 'U' => 16, 'V' => 28, 'W' => 18, 'X' => 22,
            'Y' => 24, 'Z' => 14, 'AA' => 18, 'AB' => 16, 'AC' => 16, 'AD' => 16,
        ] as $col => $width) {
            $sheet->getColumnDimension($col)->setWidth($width);
        }

        $this->applyConfidentialFooter($sheet, $this->user, 1);
    }

    /**
     * @param  array<string, mixed>  $pldp
     */
    private function buildPldpSheet(Worksheet $sheet, array $pldp): void
    {
        $headers = [
            'NO',
            'NIK',
            'NAMA',
            'JABATAN',
            'UNIT KERJA',
            'BIDANG',
            'RM BAND',
            'PLDP 3',
            'PLDP 2',
            'PLDP 1',
            'PEDP',
            'SERTIFIKASI ASKEP',
            'STATUS KEPATUHAN RM',
        ];
        $sheet->fromArray($headers, null, 'A1');
        $this->stylePrimaryHeaderRow($sheet, 'A1:M1');
        $sheet->freezePane('A2');

        $rowIdx = 2;
        foreach ($pldp['rows'] as $i => $row) {
            $sheet->fromArray([
                $i + 1,
                SpreadsheetCell::neutralise($row['nik']),
                SpreadsheetCell::neutralise($row['nama']),
                SpreadsheetCell::neutralise($row['jabatan']),
                SpreadsheetCell::neutralise($row['unit_kerja']),
                SpreadsheetCell::neutralise($row['bidang']),
                SpreadsheetCell::neutralise($row['rm_level']),
                $row['pldp_3_year'] ?? '-',
                $row['pldp_2_year'] ?? '-',
                $row['pldp_1_year'] ?? '-',
                $row['pedp_year'] ?? '-',
                $row['askep_year'] ?? '-',
                $row['is_compliant'] ? 'Sudah Memenuhi' : 'Belum Memenuhi',
            ], null, 'A'.$rowIdx);
            $this->writeTextCell($sheet, 'B'.$rowIdx, SpreadsheetCell::neutralise((string) $row['nik']));
            $rowIdx++;
        }

        foreach (range('A', 'M') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $this->applyConfidentialFooter($sheet, $this->user, 1);
    }
}
