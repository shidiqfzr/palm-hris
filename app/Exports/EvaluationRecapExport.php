<?php

namespace App\Exports;

use App\Exports\Concerns\BuildsConfidentialWorkbook;
use App\Models\Position;
use App\Models\User;
use App\Services\EvaluationRecapService;
use App\Support\SpreadsheetCell;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Ekspor Buku Kerja Rekapitulasi Penilaian & Matriks Talenta 9-Box (3 Lembar Kerja).
 * Mematuhi UU PDP No. 27/2022 (dokumen rahasia) dan OWASP CWE-1236 (SpreadsheetCell).
 */
class EvaluationRecapExport
{
    use BuildsConfidentialWorkbook;

    public function __construct(
        private readonly EvaluationRecapService $recapService,
        private readonly int $year,
        private readonly ?User $user = null,
        private readonly ?string $bidang = null,
        private readonly ?string $rmLevel = null,
    ) {}

    public function download(): StreamedResponse
    {
        $spreadsheet = $this->createConfidentialSpreadsheet(
            "Laporan Rekapitulasi Penilaian & Matriks Talenta 9-Box {$this->year}",
            'Matriks Talenta 9-Box, Sebaran Bidang/RM Band & Kepatuhan Asesmen Karpim',
            $this->user,
        );

        $overview = $this->recapService->talentOverview($this->year, $this->bidang, $this->rmLevel);
        $compliance = $this->recapService->assessmentComplianceSummary($this->rmLevel, $this->bidang);

        // Sheet 1: Matriks 9-Box
        $sheet1 = $spreadsheet->getActiveSheet();
        $sheet1->setTitle('Matriks 9-Box');
        $this->buildMatrixSheet($sheet1, $overview);

        // Sheet 2: Sebaran Bidang & RM Band
        $sheet2 = $spreadsheet->createSheet();
        $sheet2->setTitle('Sebaran Bidang & RM Band');
        $this->buildDistributionSheet($sheet2, $overview);

        // Sheet 3: Kepatuhan Asesmen Karpim
        $sheet3 = $spreadsheet->createSheet();
        $sheet3->setTitle('Kepatuhan Asesmen Karpim');
        $this->buildComplianceSheet($sheet3, $compliance);

        $fileName = "Laporan_Rekap_Penilaian_9Box_{$this->year}_".now()->format('Ymd_His').'.xlsx';

        return $this->streamWorkbook($spreadsheet, $fileName);
    }

    /**
     * @param  array<string, mixed>  $overview
     */
    private function buildMatrixSheet(Worksheet $sheet, array $overview): void
    {
        $kpi = $overview['kpi'];
        $basis = $overview['basis'];
        $filterParts = [];
        if ($this->bidang !== null && $this->bidang !== '') {
            $filterParts[] = 'Bidang: '.(Position::BIDANG_LIST[$this->bidang] ?? $this->bidang);
        }
        if ($this->rmLevel !== null && $this->rmLevel !== '') {
            $filterParts[] = 'RM Band: '.$this->rmLevel;
        }
        $filterCaption = $filterParts !== [] ? ' | Filter: '.implode(', ', $filterParts) : '';

        $perfBasis = 'Kinerja '.$basis['perf_source_year'].($basis['perf_is_carry_forward'] ? ' (nilai terakhir)' : '');
        $cliBasis = $basis['cli_source_year'] === null
            ? 'CLI Belum Tersedia'
            : 'CLI '.$basis['cli_source_year'].($basis['cli_is_carry_forward'] ? ' (nilai terakhir berlaku)' : '');

        $sheet->setCellValue('A1', "REKAPITULASI PENILAIAN KINERJA & MATRIKS TALENTA 9-BOX TAHUN {$this->year}{$filterCaption}");
        $sheet->setCellValue('A2', "DOKUMEN SANGAT RAHASIA — PT PERKEBUNAN NUSANTARA IV REGIONAL V | Dasar: {$perfBasis} x {$cliBasis}");
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $sheet->getStyle('A2')->getFont()->setBold(true)->setSize(10);

        $sheet->fromArray([
            ['Total Evaluasi Karpim', $kpi['total_evaluated'], 'Cakupan Karpim Aktif (%)', $kpi['coverage_rate'], 'Talent Pool 9-Box', $kpi['talent_pool_count'], 'Persentase Talent Pool (%)', $kpi['talent_pool_rate']],
            ['Solid Contributor', $kpi['solid_count'], 'Perlu Pembinaan', $kpi['pembinaan_count'], 'Rata-rata Skor Kinerja', $kpi['avg_performance'] ?? '-', 'Rata-rata Skor CLI', $kpi['avg_cli'] ?? '-'],
        ], null, 'A4');

        $sheet->setCellValue('A7', 'DISTRIBUSI 9 KUADRAN MATRIKS 9-BOX HOLDING (ROMAWI I–IX)');
        $sheet->getStyle('A7')->getFont()->setBold(true)->setSize(11);
        $sheet->fromArray(['KUADRAN', 'KATEGORI 9-BOX', 'ARTI KATEGORI', 'JUMLAH KARYAWAN', 'PERSENTASE (%)'], null, 'A8');
        $this->stylePrimaryHeaderRow($sheet, 'A8:E8', false);

        $r = 9;
        foreach ($overview['by_box'] as $row) {
            $sheet->fromArray([
                $row['roman'],
                SpreadsheetCell::neutralise($row['category']),
                SpreadsheetCell::neutralise($row['meaning']),
                $row['count'],
                $row['percentage'],
            ], null, 'A'.$r);
            $r++;
        }

        if (($kpi['na_count'] ?? 0) > 0) {
            $sheet->fromArray([
                'N/A',
                'Belum Terpetakan (N/A)',
                'Skor Kinerja atau Skor CLI tidak tersedia',
                $kpi['na_count'],
                0,
            ], null, 'A'.$r);
            $r++;
        }

        $r++;
        $sheet->setCellValue('A'.$r, 'DISTRIBUSI PERFORMANCE RATING');
        $sheet->getStyle('A'.$r)->getFont()->setBold(true)->setSize(11);
        $r++;
        $sheet->fromArray(['PERFORMANCE RATING', 'JUMLAH', 'PERSENTASE (%)'], null, 'A'.$r);
        $this->stylePrimaryHeaderRow($sheet, "A{$r}:C{$r}", false);
        $r++;
        foreach ($overview['by_rating'] as $ratingRow) {
            $sheet->fromArray([
                SpreadsheetCell::neutralise($ratingRow['rating']),
                $ratingRow['count'],
                $ratingRow['percentage'],
            ], null, 'A'.$r);
            $r++;
        }

        foreach (range('A', 'H') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $this->applyConfidentialFooter($sheet, $this->user, 8);
    }

    /**
     * @param  array<string, mixed>  $overview
     */
    private function buildDistributionSheet(Worksheet $sheet, array $overview): void
    {
        $sheet->setCellValue('A1', "SEBARAN PENILAIAN PER BIDANG FUNGSIONAL & RM BAND ({$this->year})");
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(12);

        $sheet->fromArray(['BIDANG FUNGSIONAL', 'TOTAL EVALUASI', 'HIGH POT. & PROMOTABLE', 'SOLID CONTRIBUTOR', 'PERLU PEMBINAAN', 'RATA-RATA KINERJA', 'RATA-RATA CLI'], null, 'A3');
        $this->stylePrimaryHeaderRow($sheet, 'A3:G3', false);

        $r = 4;
        foreach ($overview['by_bidang'] as $row) {
            $sheet->fromArray([
                SpreadsheetCell::neutralise($row['label']),
                $row['total'],
                $row['talent_pool'],
                $row['solid'],
                $row['pembinaan'],
                $row['avg_performance'] ?? '-',
                $row['avg_cli'] ?? '-',
            ], null, 'A'.$r);
            $r++;
        }

        $r++;
        $sheet->fromArray(['RM BAND', 'TOTAL EVALUASI', 'HIGH POT. & PROMOTABLE', 'SOLID CONTRIBUTOR', 'PERLU PEMBINAAN', 'RATA-RATA KINERJA', 'RATA-RATA CLI'], null, 'A'.$r);
        $this->stylePrimaryHeaderRow($sheet, "A{$r}:G{$r}", false);
        $r++;
        foreach ($overview['by_rm_band'] as $row) {
            $sheet->fromArray([
                SpreadsheetCell::neutralise($row['rm_level']),
                $row['total'],
                $row['talent_pool'],
                $row['solid'],
                $row['pembinaan'],
                $row['avg_performance'] ?? '-',
                $row['avg_cli'] ?? '-',
            ], null, 'A'.$r);
            $r++;
        }

        foreach (range('A', 'G') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $this->applyConfidentialFooter($sheet, $this->user, 3);
    }

    /**
     * @param  array<string, mixed>  $compliance
     */
    private function buildComplianceSheet(Worksheet $sheet, array $compliance): void
    {
        $sum = $compliance['summary'];
        $sheet->setCellValue('A1', 'MATRIKS KEPATUHAN ASESMEN KOMPETENSI KARYAWAN PIMPINAN (SIKLUS 3 TAHUN)');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(12);

        $sheet->fromArray([
            ['Total Karpim Aktif', $sum['total_karpim'], 'Masih Berlaku', $sum['active'], 'Segera Kedaluwarsa', $sum['expiring_soon'], 'Kedaluwarsa', $sum['expired'], 'Belum Asesmen', $sum['never']],
        ], null, 'A3');

        $headers = [
            'NO',
            'NIK',
            'NAMA KARYAWAN',
            'JABATAN',
            'UNIT KERJA',
            'RM BAND',
            'BIDANG FUNGSIONAL',
            'TANGGAL ASESMEN TERAKHIR',
            'BERLAKU HINGGA',
            'STATUS MASA BERLAKU',
            'SKOR ASESMEN',
            'KATEGORI HASIL',
        ];
        $sheet->fromArray($headers, null, 'A5');
        $this->stylePrimaryHeaderRow($sheet, 'A5:L5', false);
        $sheet->freezePane('A6');

        $r = 6;
        $no = 1;
        foreach ($compliance['rows'] as $row) {
            $sheet->fromArray([
                $no++,
                SpreadsheetCell::neutralise((string) $row['nik']),
                SpreadsheetCell::neutralise((string) $row['nama']),
                SpreadsheetCell::neutralise((string) $row['jabatan']),
                SpreadsheetCell::neutralise((string) $row['unit_kerja']),
                SpreadsheetCell::neutralise((string) $row['rm_level']),
                SpreadsheetCell::neutralise((string) $row['bidang']),
                SpreadsheetCell::neutralise((string) $row['tanggal_pelaksanaan']),
                SpreadsheetCell::neutralise((string) $row['expired_at']),
                SpreadsheetCell::neutralise((string) ($row['badge']['label'] ?? '-')),
                $row['skor'] !== null ? (float) $row['skor'] : '',
                SpreadsheetCell::neutralise((string) ($row['kategori_hasil'] ?? '-')),
            ], null, 'A'.$r);
            $this->writeTextCell($sheet, 'B'.$r, SpreadsheetCell::neutralise((string) $row['nik']));
            $r++;
        }

        foreach (range('A', 'L') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $this->applyConfidentialFooter($sheet, $this->user, 5);
    }
}
