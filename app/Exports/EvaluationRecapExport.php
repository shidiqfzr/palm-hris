<?php

namespace App\Exports;

use App\Exports\Concerns\BuildsConfidentialWorkbook;
use App\Models\EmployeeAssessment;
use App\Models\Position;
use App\Models\User;
use App\Services\EvaluationRecapService;
use App\Support\SpreadsheetCell;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Ekspor Buku Kerja Rekapitulasi Penilaian, Matriks Talenta 9-Box, Talent Bench Strength, dan Kepatuhan Asesmen Karpim.
 * Mendukung ekspor fokus per sub-tampilan aktif (`matriks`, `bench`, `asesmen`) maupun lengkap (`all`).
 * Mematuhi UU PDP No. 27/2022 (dokumen rahasia) dan OWASP CWE-1236 (SpreadsheetCell).
 */
class EvaluationRecapExport
{
    use BuildsConfidentialWorkbook;

    private const BORDER_THIN_HEX = 'CBD5E1';

    private const LABEL_BG_HEX = 'F1F5F9';

    private const ZEBRA_BG_HEX = 'F8FAFC';

    private const MUTED_TEXT_HEX = '64748B';

    private const PASS_FILL_HEX = 'DCFCE7';

    private const PASS_TEXT_HEX = '166534';

    private const WARN_FILL_HEX = 'FEF3C7';

    private const WARN_TEXT_HEX = '92400E';

    private const FAIL_FILL_HEX = 'FEE2E2';

    private const FAIL_TEXT_HEX = '991B1B';

    private const INFO_FILL_HEX = 'E0F2FE';

    private const INFO_TEXT_HEX = '075985';

    private const NEUTRAL_FILL_HEX = 'F1F5F9';

    private const NEUTRAL_TEXT_HEX = '475569';

    public function __construct(
        private readonly EvaluationRecapService $recapService,
        private readonly int $year,
        private readonly ?User $user = null,
        private readonly ?string $bidang = null,
        private readonly ?string $rmLevel = null,
        private readonly string $view = 'all',
        private readonly ?string $category = null,
        private readonly ?string $assessStatus = null,
    ) {}

    public function download(): StreamedResponse
    {
        $view = in_array($this->view, ['matriks', 'bench', 'asesmen', 'all'], true) ? $this->view : 'all';

        [$title, $subject, $filePrefix] = match ($view) {
            'matriks' => [
                "Laporan Matriks Talenta 9-Box & Sebaran {$this->year}",
                'Matriks Talenta 9-Box dan Sebaran Bidang Fungsional / RM Band',
                "Laporan_Matriks_9Box_{$this->year}",
            ],
            'bench' => [
                "Laporan Talent Bench Strength RM-1 {$this->year}",
                'Ringkasan Talent Bench Strength Formasi RM-1 dan Daftar Cadangan Talenta',
                "Laporan_Talent_Bench_Strength_{$this->year}",
            ],
            'asesmen' => [
                "Laporan Kepatuhan Asesmen Kompetensi Karpim {$this->year}",
                'Matriks Kepatuhan Masa Berlaku Asesmen Kompetensi Karyawan Pimpinan',
                "Laporan_Kepatuhan_Asesmen_Karpim_{$this->year}",
            ],
            default => [
                "Laporan Rekapitulasi Penilaian & Matriks Talenta 9-Box {$this->year}",
                'Matriks Talenta 9-Box, Sebaran Bidang/RM Band, Kepatuhan Asesmen, dan Talent Bench Strength',
                "Laporan_Rekap_Penilaian_9Box_{$this->year}",
            ],
        };

        $spreadsheet = $this->createConfidentialSpreadsheet($title, $subject, $this->user);

        if ($view === 'matriks') {
            $overview = $this->recapService->talentOverview($this->year, $this->bidang, $this->rmLevel);

            $sheet1 = $spreadsheet->getActiveSheet();
            $sheet1->setTitle('Matriks 9-Box');
            $this->buildMatrixSheet($sheet1, $overview);

            $sheet2 = $spreadsheet->createSheet();
            $sheet2->setTitle('Sebaran Bidang & RM Band');
            $this->buildDistributionSheet($sheet2, $overview);
        } elseif ($view === 'bench') {
            $benchStrength = $this->recapService->talentBenchStrength($this->year, $this->bidang, $this->rmLevel, $this->category);

            $sheet1 = $spreadsheet->getActiveSheet();
            $sheet1->setTitle('Ringkasan Bench Strength');
            $this->buildBenchSummarySheet($sheet1, $benchStrength);

            $sheet2 = $spreadsheet->createSheet();
            $sheet2->setTitle('Daftar Cadangan Talenta');
            $this->buildBenchRosterSheet($sheet2, $benchStrength);
        } elseif ($view === 'asesmen') {
            $compliance = $this->recapService->assessmentComplianceSummary($this->rmLevel, $this->bidang, $this->assessStatus);

            $sheet1 = $spreadsheet->getActiveSheet();
            $sheet1->setTitle('Kepatuhan Asesmen Karpim');
            $this->buildComplianceSheet($sheet1, $compliance);
        } else {
            $overview = $this->recapService->talentOverview($this->year, $this->bidang, $this->rmLevel);
            $compliance = $this->recapService->assessmentComplianceSummary($this->rmLevel, $this->bidang, $this->assessStatus);
            $benchStrength = $this->recapService->talentBenchStrength($this->year, $this->bidang, $this->rmLevel, $this->category);

            $sheet1 = $spreadsheet->getActiveSheet();
            $sheet1->setTitle('Matriks 9-Box');
            $this->buildMatrixSheet($sheet1, $overview);

            $sheet2 = $spreadsheet->createSheet();
            $sheet2->setTitle('Sebaran Bidang & RM Band');
            $this->buildDistributionSheet($sheet2, $overview);

            $sheet3 = $spreadsheet->createSheet();
            $sheet3->setTitle('Kepatuhan Asesmen Karpim');
            $this->buildComplianceSheet($sheet3, $compliance);

            $sheet4 = $spreadsheet->createSheet();
            $sheet4->setTitle('Ringkasan Bench Strength');
            $this->buildBenchSummarySheet($sheet4, $benchStrength);

            $sheet5 = $spreadsheet->createSheet();
            $sheet5->setTitle('Daftar Cadangan Talenta');
            $this->buildBenchRosterSheet($sheet5, $benchStrength);
        }

        $fileName = "{$filePrefix}_".now()->format('Ymd_His').'.xlsx';

        return $this->streamWorkbook($spreadsheet, $fileName);
    }

    /**
     * @param  array<string, mixed>  $overview
     */
    private function buildMatrixSheet(Worksheet $sheet, array $overview): void
    {
        $kpi = $overview['kpi'];
        $basis = $overview['basis'];
        $filterCaption = $this->formatFilterCaption();

        $perfBasis = 'Kinerja '.$basis['perf_source_year'].($basis['perf_is_carry_forward'] ? ' (nilai terakhir)' : '');
        $cliBasis = $basis['cli_source_year'] === null
            ? 'CLI Belum Tersedia'
            : 'CLI '.$basis['cli_source_year'].($basis['cli_is_carry_forward'] ? ' (nilai terakhir berlaku)' : '');

        $this->styleBanner(
            $sheet,
            'E',
            "REKAPITULASI PENILAIAN KINERJA & MATRIKS TALENTA 9-BOX TAHUN {$this->year}",
            "DOKUMEN SANGAT RAHASIA — PT PERKEBUNAN NUSANTARA IV REGIONAL V | Dasar: {$perfBasis} × {$cliBasis}{$filterCaption}",
        );

        $sheet->getRowDimension(3)->setRowHeight(8);

        $avgPerf = $kpi['avg_performance'] !== null ? number_format((float) $kpi['avg_performance'], 2, ',', '.') : '-';
        $avgCli = $kpi['avg_cli'] !== null ? number_format((float) $kpi['avg_cli'], 2, ',', '.') : '-';

        $sheet->setCellValue('A4', 'Total Evaluasi Karpim');
        $sheet->setCellValue('B4', "{$kpi['total_evaluated']} ({$kpi['coverage_rate']}%)");
        $sheet->setCellValue('C4', 'Talent Pool 9-Box (Kotak I–IV)');
        $sheet->mergeCells('C4:D4');
        $sheet->setCellValue('E4', "{$kpi['talent_pool_count']} ({$kpi['talent_pool_rate']}%)");

        $sheet->setCellValue('A5', 'Rata-rata Kinerja / CLI');
        $sheet->setCellValue('B5', "{$avgPerf} / {$avgCli}");
        $sheet->setCellValue('C5', 'Solid / Perlu Pembinaan');
        $sheet->mergeCells('C5:D5');
        $sheet->setCellValue('E5', "{$kpi['solid_count']} / {$kpi['pembinaan_count']}");

        $this->styleKpiGrid($sheet, 'A4:E5', ['A4', 'C4', 'A5', 'C5'], ['B4', 'E4', 'B5', 'E5']);
        $sheet->getRowDimension(6)->setRowHeight(10);

        $this->styleSectionTitle($sheet, 7, 'E', 'DISTRIBUSI 9 KUADRAN MATRIKS 9-BOX HOLDING (ROMAWI I–IX)');

        $sheet->fromArray(['KUADRAN', 'KATEGORI 9-BOX', 'ARTI KATEGORI', 'JUMLAH KARYAWAN', 'PERSENTASE (%)'], null, 'A8', true);
        $this->stylePrimaryHeaderRow($sheet, 'A8:E8', false, self::REPORT_HEADER_BG, 24);

        $r = 9;
        $firstDataRow = $r;
        foreach ($overview['by_box'] as $row) {
            $sheet->fromArray([
                $row['roman'],
                SpreadsheetCell::neutralise($row['category']),
                SpreadsheetCell::neutralise($row['meaning']),
                (int) $row['count'],
                (float) $row['percentage'],
            ], null, 'A'.$r, true);

            $boxTone = match ($row['roman']) {
                'I' => 'pass',
                'II', 'III', 'IV' => 'info',
                'V', 'VI' => 'warn',
                'IX' => 'fail',
                default => 'neutral',
            };
            $this->applySemanticPill($sheet, 'A'.$r, $boxTone);
            $r++;
        }

        if (($kpi['na_count'] ?? 0) > 0) {
            $sheet->fromArray([
                'N/A',
                'Belum Terpetakan (N/A)',
                'Skor Kinerja atau Skor CLI tidak tersedia',
                (int) $kpi['na_count'],
                0.0,
            ], null, 'A'.$r, true);
            $this->applySemanticPill($sheet, 'A'.$r, 'warn');
            $r++;
        }

        $lastBoxRow = $r - 1;
        $this->styleDataTable($sheet, $firstDataRow, $lastBoxRow, 'E', ['B', 'C'], ['A'], ['D', 'E']);
        $sheet->getStyle("D{$firstDataRow}:D{$lastBoxRow}")->getNumberFormat()->setFormatCode('#,##0');
        $sheet->getStyle("E{$firstDataRow}:E{$lastBoxRow}")->getNumberFormat()->setFormatCode('0.0');

        $sheet->getRowDimension($r)->setRowHeight(12);
        $r++;

        $this->styleSectionTitle($sheet, $r, 'E', 'DISTRIBUSI PERFORMANCE RATING');
        $r++;
        $sheet->fromArray(['PERFORMANCE RATING', 'JUMLAH KARYAWAN', 'PERSENTASE (%)'], null, 'A'.$r, true);
        $this->stylePrimaryHeaderRow($sheet, "A{$r}:C{$r}", false, self::REPORT_HEADER_BG, 24);
        $r++;

        $ratingStart = $r;
        foreach ($overview['by_rating'] as $ratingRow) {
            $sheet->fromArray([
                SpreadsheetCell::neutralise($ratingRow['rating']),
                (int) $ratingRow['count'],
                (float) $ratingRow['percentage'],
            ], null, 'A'.$r, true);
            $r++;
        }
        $ratingEnd = $r - 1;
        if ($ratingEnd >= $ratingStart) {
            $this->styleDataTable($sheet, $ratingStart, $ratingEnd, 'C', ['A'], [], ['B', 'C']);
            $sheet->getStyle("B{$ratingStart}:B{$ratingEnd}")->getNumberFormat()->setFormatCode('#,##0');
            $sheet->getStyle("C{$ratingStart}:C{$ratingEnd}")->getNumberFormat()->setFormatCode('0.0');
        }

        $this->setColumnWidths($sheet, [
            'A' => 24,
            'B' => 24,
            'C' => 38,
            'D' => 22,
            'E' => 18,
        ]);

        $this->applyConfidentialFooter($sheet, $this->user, 8);
    }

    /**
     * @param  array<string, mixed>  $overview
     */
    private function buildDistributionSheet(Worksheet $sheet, array $overview): void
    {
        $filterCaption = $this->formatFilterCaption();
        $this->styleBanner(
            $sheet,
            'G',
            "SEBARAN PENILAIAN PER BIDANG FUNGSIONAL & RM BAND ({$this->year})",
            "DOKUMEN SANGAT RAHASIA — PT PERKEBUNAN NUSANTARA IV REGIONAL V{$filterCaption}",
        );

        $sheet->getRowDimension(3)->setRowHeight(8);
        $this->styleSectionTitle($sheet, 4, 'G', 'DISTRIBUSI PENILAIAN PER BIDANG FUNGSIONAL');

        $sheet->fromArray(['BIDANG FUNGSIONAL', 'TOTAL EVALUASI', 'HIGH POT. & PROMOTABLE', 'SOLID CONTRIBUTOR', 'PERLU PEMBINAAN', 'RATA-RATA KINERJA', 'RATA-RATA CLI'], null, 'A5', true);
        $this->stylePrimaryHeaderRow($sheet, 'A5:G5', false, self::REPORT_HEADER_BG, 24);

        $r = 6;
        $bidangStart = $r;
        foreach ($overview['by_bidang'] as $row) {
            $sheet->fromArray([
                SpreadsheetCell::neutralise($row['label']),
                (int) $row['total'],
                (int) $row['talent_pool'],
                (int) $row['solid'],
                (int) $row['pembinaan'],
                $row['avg_performance'] !== null ? (float) $row['avg_performance'] : '-',
                $row['avg_cli'] !== null ? (float) $row['avg_cli'] : '-',
            ], null, 'A'.$r, true);
            $r++;
        }
        $bidangEnd = $r - 1;
        if ($bidangEnd >= $bidangStart) {
            $this->styleDataTable($sheet, $bidangStart, $bidangEnd, 'G', ['A'], [], ['B', 'C', 'D', 'E', 'F', 'G']);
            $sheet->getStyle("B{$bidangStart}:E{$bidangEnd}")->getNumberFormat()->setFormatCode('#,##0');
            $sheet->getStyle("F{$bidangStart}:G{$bidangEnd}")->getNumberFormat()->setFormatCode('0.00');
        }

        $sheet->getRowDimension($r)->setRowHeight(12);
        $r++;

        $this->styleSectionTitle($sheet, $r, 'G', 'DISTRIBUSI PENILAIAN PER RM BAND KARPIM');
        $r++;
        $rmHeaderRow = $r;
        $sheet->fromArray(['RM BAND', 'TOTAL EVALUASI', 'HIGH POT. & PROMOTABLE', 'SOLID CONTRIBUTOR', 'PERLU PEMBINAAN', 'RATA-RATA KINERJA', 'RATA-RATA CLI'], null, 'A'.$r, true);
        $this->stylePrimaryHeaderRow($sheet, "A{$r}:G{$r}", false, self::REPORT_HEADER_BG, 24);
        $r++;

        $rmStart = $r;
        foreach ($overview['by_rm_band'] as $row) {
            $sheet->fromArray([
                SpreadsheetCell::neutralise($row['rm_level']),
                (int) $row['total'],
                (int) $row['talent_pool'],
                (int) $row['solid'],
                (int) $row['pembinaan'],
                $row['avg_performance'] !== null ? (float) $row['avg_performance'] : '-',
                $row['avg_cli'] !== null ? (float) $row['avg_cli'] : '-',
            ], null, 'A'.$r, true);
            $r++;
        }
        $rmEnd = $r - 1;
        if ($rmEnd >= $rmStart) {
            $this->styleDataTable($sheet, $rmStart, $rmEnd, 'G', ['A'], [], ['B', 'C', 'D', 'E', 'F', 'G']);
            $sheet->getStyle("B{$rmStart}:E{$rmEnd}")->getNumberFormat()->setFormatCode('#,##0');
            $sheet->getStyle("F{$rmStart}:G{$rmEnd}")->getNumberFormat()->setFormatCode('0.00');
        }

        $this->setColumnWidths($sheet, [
            'A' => 30,
            'B' => 16,
            'C' => 24,
            'D' => 19,
            'E' => 17,
            'F' => 19,
            'G' => 16,
        ]);

        $this->applyConfidentialFooter($sheet, $this->user, $rmHeaderRow > 0 ? 5 : 3);
    }

    /**
     * @param  array<string, mixed>  $compliance
     */
    private function buildComplianceSheet(Worksheet $sheet, array $compliance): void
    {
        $sum = $compliance['summary'];
        $filterCaption = $this->formatFilterCaption();

        $this->styleBanner(
            $sheet,
            'L',
            'MATRIKS KEPATUHAN ASESMEN KOMPETENSI KARYAWAN PIMPINAN (SIKLUS 3 TAHUN)',
            "DOKUMEN SANGAT RAHASIA — PT PERKEBUNAN NUSANTARA IV REGIONAL V{$filterCaption}",
        );

        $sheet->setCellValue('A3', "Total Karpim Aktif: {$sum['total_karpim']}");
        $sheet->mergeCells('A3:B3');
        $sheet->setCellValue('C3', "Masih Berlaku: {$sum['active']} ({$sum['compliant_rate']}% patuh)");
        $sheet->mergeCells('C3:D3');
        $sheet->setCellValue('E3', "Segera Kedaluwarsa: {$sum['expiring_soon']}");
        $sheet->mergeCells('E3:F3');
        $sheet->setCellValue('G3', "Kedaluwarsa: {$sum['expired']}");
        $sheet->mergeCells('G3:I3');
        $sheet->setCellValue('J3', "Belum Asesmen: {$sum['never']}");
        $sheet->mergeCells('J3:L3');
        $sheet->getRowDimension(3)->setRowHeight(21);
        $sheet->getStyle('A3:L3')->applyFromArray([
            'font' => ['bold' => true, 'size' => 9.5, 'color' => ['rgb' => '1E293B']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::LABEL_BG_HEX]],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => self::BORDER_THIN_HEX]]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);

        $sheet->getRowDimension(4)->setRowHeight(8);

        $headers = [
            'NO',
            'NIK',
            'NAMA KARYAWAN',
            'JABATAN',
            'UNIT KERJA',
            'RM BAND',
            'BIDANG',
            'TANGGAL ASESMEN',
            'BERLAKU HINGGA',
            'STATUS MASA BERLAKU',
            'SKOR',
            'KATEGORI HASIL',
        ];
        $sheet->fromArray($headers, null, 'A5', true);
        $this->stylePrimaryHeaderRow($sheet, 'A5:L5', true, self::REPORT_HEADER_BG, 26);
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
                $row['skor'] !== null ? (float) $row['skor'] : '-',
                SpreadsheetCell::neutralise((string) ($row['kategori_hasil'] ?? '-')),
            ], null, 'A'.$r, true);
            $this->writeTextCell($sheet, 'B'.$r, SpreadsheetCell::neutralise((string) $row['nik']));

            $statusTone = match ($row['status'] ?? null) {
                EmployeeAssessment::STATUS_ACTIVE => 'pass',
                EmployeeAssessment::STATUS_EXPIRING_SOON => 'warn',
                EmployeeAssessment::STATUS_EXPIRED => 'fail',
                default => 'neutral',
            };
            $this->applySemanticPill($sheet, 'J'.$r, $statusTone);

            $kategoriTone = match (EmployeeAssessment::kategoriLevel($row['kategori_hasil'] ?? null)) {
                1 => 'pass',
                2 => 'warn',
                3 => 'fail',
                default => null,
            };
            if ($kategoriTone !== null) {
                $this->applySemanticPill($sheet, 'L'.$r, $kategoriTone, Alignment::HORIZONTAL_LEFT);
            }

            $r++;
        }

        $lastRow = $r - 1;
        if ($lastRow >= 6) {
            $this->styleDataTable($sheet, 6, $lastRow, 'L', ['C', 'D', 'E', 'L'], ['A', 'B', 'F', 'G', 'H', 'I', 'J'], ['K']);
            $sheet->getStyle("K6:K{$lastRow}")->getNumberFormat()->setFormatCode('0.00');
            $sheet->setAutoFilter("A5:L{$lastRow}");
        }

        $this->setColumnWidths($sheet, [
            'A' => 6,
            'B' => 12,
            'C' => 28,
            'D' => 32,
            'E' => 30,
            'F' => 10,
            'G' => 10,
            'H' => 17,
            'I' => 17,
            'J' => 22,
            'K' => 10,
            'L' => 28,
        ]);

        $this->applyConfidentialFooter($sheet, $this->user, 5);
    }

    /**
     * @param  array<string, mixed>  $bench
     */
    private function buildBenchSummarySheet(Worksheet $sheet, array $bench): void
    {
        $sum = $bench['summary'];
        $basis = $bench['basis'];
        $regional = $bench['regional_total'];
        $perfBasis = 'Kinerja '.$basis['perf_source_year'].($basis['perf_is_carry_forward'] ? ' (nilai terakhir)' : '');
        $cliBasis = $basis['cli_source_year'] === null
            ? 'CLI Belum Tersedia'
            : 'CLI '.$basis['cli_source_year'].($basis['cli_is_carry_forward'] ? ' (nilai terakhir berlaku)' : '');
        $filterCaption = $this->formatFilterCaption();

        $this->styleBanner(
            $sheet,
            'J',
            "RINGKASAN TALENT BENCH STRENGTH FORMASI RM-1 TAHUN {$this->year}",
            "DOKUMEN SANGAT RAHASIA — PT PERKEBUNAN NUSANTARA IV REGIONAL V | Dasar: {$perfBasis} × {$cliBasis}{$filterCaption}",
        );

        $sheet->getRowDimension(3)->setRowHeight(8);

        $ratioText = $sum['ratio'] !== null ? number_format((float) $sum['ratio'], 2, ',', '.').'x' : '-';
        $pctText = $sum['percentage'] !== null ? number_format((float) $sum['percentage'], 1, ',', '.').'%' : '-';
        $yoyText = ($sum['has_prev_year'] && $sum['ratio_delta'] !== null)
            ? (($sum['ratio_delta'] >= 0 ? '+' : '').number_format((float) $sum['ratio_delta'], 2, ',', '.').'x vs '.$sum['prev_year'])
            : 'Tidak tersedia';

        $sheet->fromArray([
            [
                'Formasi RM-1 Aktif',
                (int) $sum['active_rm1_positions'],
                'Total Cadangan Talenta',
                (int) $sum['bench_count'],
                'Rasio Bench Strength',
                $ratioText,
                'Persentase Kecukupan',
                $pctText,
                'Status Kecukupan',
                SpreadsheetCell::neutralise((string) $sum['status_label']),
            ],
            [
                'High Potential (Kotak I)',
                (int) $sum['high_potential_count'],
                'Promotable (Kotak II–IV)',
                (int) $sum['promotable_count'],
                'Lateral (RM-1) / Vertikal (RM-2)',
                "{$sum['rm1_count']} / {$sum['rm2_count']}",
                'Status N/A / Pensiun ≤ 6 Bln',
                "{$sum['na_count']} / {$sum['menjelang_pensiun_count']}",
                'Perbandingan YoY',
                $yoyText,
            ],
        ], null, 'A4', true);

        $this->styleKpiGrid(
            $sheet,
            'A4:J5',
            ['A4', 'C4', 'E4', 'G4', 'I4', 'A5', 'C5', 'E5', 'G5', 'I5'],
            ['B4', 'D4', 'F4', 'H4', 'J4', 'B5', 'D5', 'F5', 'H5', 'J5'],
        );
        $this->applySemanticPill($sheet, 'J4', $this->benchStatusTone((string) $sum['status']));

        $sheet->getRowDimension(6)->setRowHeight(10);
        $this->styleSectionTitle($sheet, 7, 'J', 'REKAPITULASI TALENT BENCH STRENGTH PER BIDANG FUNGSIONAL');

        $sheet->fromArray([
            'BIDANG FUNGSIONAL',
            'FORMASI RM-1',
            'HIGH POTENTIAL',
            'PROMOTABLE',
            'RM-1 (LATERAL)',
            'RM-2 (VERTIKAL)',
            'TOTAL TALENTA',
            'RASIO (X)',
            'PERSENTASE (%)',
            'STATUS',
        ], null, 'A8', true);
        $this->stylePrimaryHeaderRow($sheet, 'A8:J8', true, self::REPORT_HEADER_BG, 26);

        $r = 9;
        $startRow = $r;
        foreach ($bench['by_bidang'] as $bRow) {
            $sheet->fromArray([
                SpreadsheetCell::neutralise((string) $bRow['label']),
                (int) $bRow['active_rm1_positions'],
                (int) $bRow['high_potential'],
                (int) $bRow['promotable'],
                (int) $bRow['rm1_count'],
                (int) $bRow['rm2_count'],
                (int) $bRow['bench_count'],
                $bRow['ratio'] !== null ? (float) $bRow['ratio'] : '-',
                $bRow['percentage'] !== null ? (float) $bRow['percentage'] : '-',
                SpreadsheetCell::neutralise((string) $bRow['status_label']),
            ], null, 'A'.$r, true);

            $this->applySemanticPill($sheet, 'J'.$r, $this->benchStatusTone((string) $bRow['status']));
            $r++;
        }

        $endDataRow = $r - 1;
        $this->styleDataTable($sheet, $startRow, $endDataRow, 'J', ['A'], ['J'], ['B', 'C', 'D', 'E', 'F', 'G', 'H', 'I']);

        $totalRow = $r;
        $sheet->fromArray([
            'Total Regional V',
            (int) $regional['active_rm1_positions'],
            (int) $regional['high_potential'],
            (int) $regional['promotable'],
            (int) $regional['rm1_count'],
            (int) $regional['rm2_count'],
            (int) $regional['bench_count'],
            $regional['ratio'] !== null ? (float) $regional['ratio'] : '-',
            $regional['percentage'] !== null ? (float) $regional['percentage'] : '-',
            SpreadsheetCell::neutralise((string) $regional['status_label']),
        ], null, 'A'.$totalRow, true);

        $sheet->getRowDimension($totalRow)->setRowHeight(22);
        $sheet->getStyle("A{$totalRow}:J{$totalRow}")->applyFromArray([
            'font' => ['bold' => true, 'size' => 10, 'color' => ['rgb' => '0F172A']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::LABEL_BG_HEX]],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => self::BORDER_THIN_HEX]]],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getStyle("B{$totalRow}:I{$totalRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $this->applySemanticPill($sheet, "J{$totalRow}", $this->benchStatusTone((string) $regional['status']));

        $sheet->getStyle("B{$startRow}:G{$totalRow}")->getNumberFormat()->setFormatCode('#,##0');
        $sheet->getStyle("H{$startRow}:H{$totalRow}")->getNumberFormat()->setFormatCode('0.00');
        $sheet->getStyle("I{$startRow}:I{$totalRow}")->getNumberFormat()->setFormatCode('0.0');

        $this->setColumnWidths($sheet, [
            'A' => 30,
            'B' => 15,
            'C' => 16,
            'D' => 14,
            'E' => 16,
            'F' => 16,
            'G' => 15,
            'H' => 12,
            'I' => 16,
            'J' => 18,
        ]);

        $this->applyConfidentialFooter($sheet, $this->user, 8);
    }

    /**
     * @param  array<string, mixed>  $bench
     */
    private function buildBenchRosterSheet(Worksheet $sheet, array $bench): void
    {
        $sum = $bench['summary'];
        $basis = $bench['basis'];
        $perfBasis = 'Kinerja '.$basis['perf_source_year'].($basis['perf_is_carry_forward'] ? ' (nilai terakhir)' : '');
        $cliBasis = $basis['cli_source_year'] === null
            ? 'CLI Belum Tersedia'
            : 'CLI '.$basis['cli_source_year'].($basis['cli_is_carry_forward'] ? ' (nilai terakhir berlaku)' : '');
        $filterCaption = $this->formatFilterCaption();

        $this->styleBanner(
            $sheet,
            'N',
            "DAFTAR CADANGAN TALENTA RM-1 & RM-2 (HIGH POTENTIAL & PROMOTABLE) TAHUN {$this->year}",
            "DOKUMEN SANGAT RAHASIA — PT PERKEBUNAN NUSANTARA IV REGIONAL V | Dasar: {$perfBasis} × {$cliBasis}{$filterCaption}",
        );

        $ratioText = $sum['ratio'] !== null ? number_format((float) $sum['ratio'], 2, ',', '.').'x' : '-';
        $sheet->setCellValue('A3', 'Total Cadangan: '.count($bench['rows']));
        $sheet->mergeCells('A3:C3');
        $sheet->setCellValue('D3', "Formasi RM-1 Aktif: {$sum['active_rm1_positions']} ({$ratioText})");
        $sheet->mergeCells('D3:F3');
        $sheet->setCellValue('G3', "High Potential (I): {$sum['high_potential_count']}");
        $sheet->mergeCells('G3:I3');
        $sheet->setCellValue('J3', "Promotable (II–IV): {$sum['promotable_count']}");
        $sheet->mergeCells('J3:L3');
        $sheet->setCellValue('M3', "Menjelang Pensiun: {$sum['menjelang_pensiun_count']}");
        $sheet->mergeCells('M3:N3');
        $sheet->getRowDimension(3)->setRowHeight(21);
        $sheet->getStyle('A3:N3')->applyFromArray([
            'font' => ['bold' => true, 'size' => 9.5, 'color' => ['rgb' => '1E293B']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::LABEL_BG_HEX]],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => self::BORDER_THIN_HEX]]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);

        $sheet->getRowDimension(4)->setRowHeight(8);

        $sheet->fromArray([
            'NO',
            'NIK',
            'NAMA KARYAWAN',
            'JABATAN',
            'UNIT KERJA',
            'RM BAND',
            'JALUR PERGERAKAN',
            'BIDANG',
            'KUADRAN',
            'KATEGORI 9-BOX',
            'SKOR KINERJA',
            'SKOR CLI',
            'TANGGAL PENSIUN',
            'CATATAN PENSIUN',
        ], null, 'A5', true);
        $this->stylePrimaryHeaderRow($sheet, 'A5:N5', true, self::REPORT_HEADER_BG, 26);
        $sheet->freezePane('A6');

        $r = 6;
        $no = 1;
        foreach ($bench['rows'] as $row) {
            $sheet->fromArray([
                $no++,
                SpreadsheetCell::neutralise((string) $row['nik']),
                SpreadsheetCell::neutralise((string) $row['nama']),
                SpreadsheetCell::neutralise((string) $row['jabatan']),
                SpreadsheetCell::neutralise((string) $row['unit_kerja']),
                SpreadsheetCell::neutralise((string) $row['rm_level']),
                SpreadsheetCell::neutralise((string) $row['movement_label']),
                SpreadsheetCell::neutralise((string) $row['bidang']),
                SpreadsheetCell::neutralise((string) $row['roman']),
                SpreadsheetCell::neutralise((string) $row['category']),
                $row['skor_kinerja'] !== null ? (float) $row['skor_kinerja'] : '-',
                $row['skor_cli'] !== null ? (float) $row['skor_cli'] : '-',
                SpreadsheetCell::neutralise((string) $row['tanggal_pensiun']),
                $row['is_menjelang_pensiun'] ? 'Menjelang Pensiun (≤ 6 bln)' : '-',
            ], null, 'A'.$r, true);
            $this->writeTextCell($sheet, 'B'.$r, SpreadsheetCell::neutralise((string) $row['nik']));

            $this->applySemanticPill($sheet, 'J'.$r, $row['category'] === 'High Potential' ? 'pass' : 'info');
            if ($row['is_menjelang_pensiun']) {
                $this->applySemanticPill($sheet, 'N'.$r, 'warn');
            }

            $r++;
        }

        $lastRow = $r - 1;
        if ($lastRow >= 6) {
            $this->styleDataTable(
                $sheet,
                6,
                $lastRow,
                'N',
                ['C', 'D', 'E', 'G'],
                ['A', 'B', 'F', 'H', 'I', 'J', 'M', 'N'],
                ['K', 'L'],
            );
            $sheet->getStyle("K6:L{$lastRow}")->getNumberFormat()->setFormatCode('0.00');
            $sheet->setAutoFilter("A5:N{$lastRow}");
        }

        $this->setColumnWidths($sheet, [
            'A' => 6,
            'B' => 12,
            'C' => 28,
            'D' => 32,
            'E' => 30,
            'F' => 10,
            'G' => 17,
            'H' => 9,
            'I' => 10,
            'J' => 17,
            'K' => 13,
            'L' => 11,
            'M' => 16,
            'N' => 24,
        ]);

        $this->applyConfidentialFooter($sheet, $this->user, 5);
    }

    private function formatFilterCaption(): string
    {
        $parts = [];
        if ($this->bidang !== null && $this->bidang !== '') {
            $parts[] = 'Bidang: '.(Position::BIDANG_LIST[$this->bidang] ?? $this->bidang);
        }
        if ($this->rmLevel !== null && $this->rmLevel !== '') {
            $parts[] = 'RM Band: '.$this->rmLevel;
        }
        if ($this->category !== null && $this->category !== '') {
            $parts[] = 'Kategori 9-Box: '.$this->category;
        }
        if ($this->assessStatus !== null && $this->assessStatus !== '') {
            $parts[] = 'Status Asesmen: '.$this->assessStatus;
        }

        return $parts !== [] ? ' | Filter: '.implode(', ', $parts) : '';
    }

    private function styleBanner(Worksheet $sheet, string $lastCol, string $title, string $subtitle): void
    {
        $sheet->setCellValue('A1', SpreadsheetCell::neutralise($title));
        $sheet->mergeCells("A1:{$lastCol}1");
        $sheet->getRowDimension(1)->setRowHeight(24);
        $sheet->getStyle('A1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 13, 'color' => ['rgb' => '0F172A']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);

        $sheet->setCellValue('A2', SpreadsheetCell::neutralise($subtitle));
        $sheet->mergeCells("A2:{$lastCol}2");
        $sheet->getRowDimension(2)->setRowHeight(18);
        $sheet->getStyle('A2')->applyFromArray([
            'font' => ['bold' => true, 'size' => 9.5, 'color' => ['rgb' => self::MUTED_TEXT_HEX]],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);
    }

    private function styleSectionTitle(Worksheet $sheet, int $row, string $lastCol, string $title): void
    {
        $sheet->setCellValue("A{$row}", SpreadsheetCell::neutralise($title));
        $sheet->mergeCells("A{$row}:{$lastCol}{$row}");
        $sheet->getRowDimension($row)->setRowHeight(20);
        $sheet->getStyle("A{$row}")->applyFromArray([
            'font' => ['bold' => true, 'size' => 10.5, 'color' => ['rgb' => '0F172A']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);
    }

    /**
     * @param  list<string>  $labelCells
     * @param  list<string>  $valueCells
     */
    private function styleKpiGrid(Worksheet $sheet, string $range, array $labelCells, array $valueCells): void
    {
        $sheet->getStyle($range)->applyFromArray([
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => self::BORDER_THIN_HEX]]],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);

        if (preg_match('/^[A-Z]+(\d+):[A-Z]+(\d+)$/', $range, $m) === 1) {
            for ($r = (int) $m[1]; $r <= (int) $m[2]; $r++) {
                $sheet->getRowDimension($r)->setRowHeight(20);
            }
        }

        foreach ($labelCells as $cell) {
            $sheet->getStyle($cell)->applyFromArray([
                'font' => ['bold' => true, 'size' => 9.5, 'color' => ['rgb' => '334155']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::LABEL_BG_HEX]],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
            ]);
        }

        foreach ($valueCells as $cell) {
            $sheet->getStyle($cell)->applyFromArray([
                'font' => ['bold' => true, 'size' => 10, 'color' => ['rgb' => '0F172A']],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_RIGHT, 'vertical' => Alignment::VERTICAL_CENTER],
            ]);
        }
    }

    /**
     * @param  list<string>  $leftCols
     * @param  list<string>  $centerCols
     * @param  list<string>  $rightCols
     */
    private function styleDataTable(
        Worksheet $sheet,
        int $startRow,
        int $endRow,
        string $lastCol,
        array $leftCols = [],
        array $centerCols = [],
        array $rightCols = [],
    ): void {
        if ($endRow < $startRow) {
            return;
        }

        $sheet->getStyle("A{$startRow}:{$lastCol}{$endRow}")->applyFromArray([
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => self::BORDER_THIN_HEX]]],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);

        for ($r = $startRow; $r <= $endRow; $r++) {
            $sheet->getRowDimension($r)->setRowHeight(19);
            if (($r - $startRow) % 2 === 1) {
                for ($col = 'A'; $col !== $this->nextColumn($lastCol); $col++) {
                    $fillType = $sheet->getStyle($col.$r)->getFill()->getFillType();
                    if ($fillType === Fill::FILL_NONE) {
                        $sheet->getStyle($col.$r)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(self::ZEBRA_BG_HEX);
                    }
                }
            }
        }

        foreach ($leftCols as $col) {
            $sheet->getStyle("{$col}{$startRow}:{$col}{$endRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
        }
        foreach ($centerCols as $col) {
            $sheet->getStyle("{$col}{$startRow}:{$col}{$endRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }
        foreach ($rightCols as $col) {
            $sheet->getStyle("{$col}{$startRow}:{$col}{$endRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        }
    }

    private function applySemanticPill(
        Worksheet $sheet,
        string $cell,
        string $tone,
        string $horizontal = Alignment::HORIZONTAL_CENTER,
    ): void {
        [$fillHex, $textHex] = match ($tone) {
            'pass' => [self::PASS_FILL_HEX, self::PASS_TEXT_HEX],
            'warn' => [self::WARN_FILL_HEX, self::WARN_TEXT_HEX],
            'fail' => [self::FAIL_FILL_HEX, self::FAIL_TEXT_HEX],
            'info' => [self::INFO_FILL_HEX, self::INFO_TEXT_HEX],
            default => [self::NEUTRAL_FILL_HEX, self::NEUTRAL_TEXT_HEX],
        };

        $sheet->getStyle($cell)->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => $textHex]],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $fillHex]],
            'alignment' => ['horizontal' => $horizontal, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
    }

    private function benchStatusTone(string $status): string
    {
        return match ($status) {
            EvaluationRecapService::BENCH_STATUS_HEALTHY => 'pass',
            EvaluationRecapService::BENCH_STATUS_MODERATE => 'warn',
            EvaluationRecapService::BENCH_STATUS_CRITICAL => 'fail',
            default => 'neutral',
        };
    }

    /**
     * @param  array<string, float|int>  $widths
     */
    private function setColumnWidths(Worksheet $sheet, array $widths): void
    {
        foreach ($widths as $col => $width) {
            $sheet->getColumnDimension($col)->setWidth($width);
        }
    }

    private function nextColumn(string $col): string
    {
        $clone = $col;

        return ++$clone;
    }
}
