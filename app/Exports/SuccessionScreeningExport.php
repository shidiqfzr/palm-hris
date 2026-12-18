<?php

namespace App\Exports;

use App\Exports\Concerns\BuildsConfidentialWorkbook;
use App\Models\Position;
use App\Models\User;
use App\Services\Succession\SuccessionPolicy;
use App\Services\TalentMatrixService;
use App\Support\SpreadsheetCell;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Color;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Ekspor Buku Kerja Seleksi Daftar Suksesor BOD-1 / RM-1 (2 Lembar Kerja).
 * Mematuhi UU PDP No. 27/2022 (dokumen rahasia) dan OWASP CWE-1236 (SpreadsheetCell::neutralise).
 */
class SuccessionScreeningExport
{
    use BuildsConfidentialWorkbook;

    private const BORDER_THIN_HEX = 'CBD5E1';

    private const LABEL_BG_HEX = 'F1F5F9';

    private const ZEBRA_BG_HEX = 'F8FAFC';

    private const MUTED_TEXT_HEX = '64748B';

    private const PASS_FILL_HEX = 'DCFCE7';

    private const PASS_TEXT_HEX = '166534';

    private const GAP_FILL_HEX = 'FEF3C7';

    private const GAP_TEXT_HEX = '92400E';

    private const FAIL_FILL_HEX = 'FEE2E2';

    private const FAIL_TEXT_HEX = '991B1B';

    private const CLI_HIGH_TEXT_HEX = '15803D';

    private const CLI_MID_TEXT_HEX = 'B45309';

    private const CLI_LOW_TEXT_HEX = 'B91C1C';

    private ?TalentMatrixService $talentMatrix = null;

    /**
     * @param  array<string, mixed>  $result
     */
    public function __construct(
        private readonly array $result,
        private readonly ?User $user = null,
    ) {}

    public function download(): StreamedResponse
    {
        $cutoffDate = (string) $this->result['cutoff_date'];

        $spreadsheet = $this->createConfidentialSpreadsheet(
            "Daftar Kandidat Suksesor per {$cutoffDate}",
            'Seleksi Suksesor BOD-1 / RM-1 Berdasarkan 8 Kriteria Wajib dan Prioritas Experience',
            $this->user,
        );

        $sheet1 = $spreadsheet->getActiveSheet();
        $sheet1->setTitle('Ringkasan & Kriteria');
        $this->buildSummarySheet($sheet1);

        $sheet2 = $spreadsheet->createSheet();
        $sheet2->setTitle('Daftar Kandidat Suksesor');
        $this->buildCandidatesSheet($sheet2);

        $fileName = "Daftar_Kandidat_Suksesor_{$cutoffDate}_".now()->format('Ymd_His').'.xlsx';

        return $this->streamWorkbook($spreadsheet, $fileName);
    }

    private function buildSummarySheet(Worksheet $sheet): void
    {
        $kpi = $this->result['kpi'];
        $cutoffDate = (string) $this->result['cutoff_date'];
        $evalYears = implode(', ', $this->result['evaluation_years']);
        $nineBoxYears = implode(', ', $this->result['nine_box_years']);
        $targetBidang = $this->result['target_bidang']
            ? (Position::BIDANG_LIST[$this->result['target_bidang']] ?? $this->result['target_bidang'])
            : 'Semua Bidang (Tanpa Prioritas Khusus)';
        $qualifiedRate = number_format((float) $kpi['qualified_rate'], 1, ',', '.');

        $sheet->setCellValue('A1', "LAPORAN SELEKSI DAFTAR SUKSESOR PER {$cutoffDate}");
        $sheet->mergeCells('A1:D1');
        $sheet->getRowDimension(1)->setRowHeight(24);
        $sheet->getStyle('A1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 13, 'color' => ['rgb' => '0F172A']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);

        $sheet->setCellValue('A2', 'DOKUMEN SANGAT RAHASIA — PT PERKEBUNAN NUSANTARA IV REGIONAL V (UU PDP NO. 27/2022)');
        $sheet->mergeCells('A2:D2');
        $sheet->getRowDimension(2)->setRowHeight(18);
        $sheet->getStyle('A2')->applyFromArray([
            'font' => ['bold' => true, 'size' => 9.5, 'color' => ['rgb' => self::MUTED_TEXT_HEX]],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);

        $sheet->getRowDimension(3)->setRowHeight(10);

        $sheet->setCellValue('A4', 'PARAMETER / INDIKATOR');
        $sheet->mergeCells('A4:B4');
        $sheet->setCellValue('C4', 'NILAI / RINGKASAN');
        $sheet->mergeCells('C4:D4');
        $this->stylePrimaryHeaderRow($sheet, 'A4:D4', false, self::REPORT_HEADER_BG, 26);

        $summaryRows = [
            ['Tanggal Penetapan Daftar Suksesor', $cutoffDate],
            ['Periode Penilaian Kinerja (3 Tahun)', $evalYears],
            ['Periode Posisi 9-Box (3 Tahun)', $nineBoxYears],
            ['Mode Evaluasi Asesmen', (string) ($this->result['assessment_mode_label'] ?? SuccessionPolicy::ASSESSMENT_MODE_LABELS[SuccessionPolicy::ASSESSMENT_MODE_STRICT_2Y])],
            ['Bidang Target (Prioritas Experience)', SpreadsheetCell::neutralise($targetBidang)],
            ['Total Kandidat Disaring (RM-1 & RM-2)', (int) $kpi['total_candidates']],
            ['Memenuhi Semua Kriteria (8/8)', "{$kpi['qualified_count']} ({$qualifiedRate}% — Lateral: {$kpi['lateral_qualified']} · Vertical: {$kpi['vertical_qualified']})"],
            ['Data Belum Lengkap', (int) $kpi['data_gap_count']],
            ['Belum Memenuhi', (int) $kpi['not_qualified_count']],
        ];

        $rowNum = 5;
        foreach ($summaryRows as [$label, $value]) {
            $sheet->setCellValue("A{$rowNum}", $label);
            $sheet->mergeCells("A{$rowNum}:B{$rowNum}");
            $sheet->setCellValue("C{$rowNum}", $value);
            $sheet->mergeCells("C{$rowNum}:D{$rowNum}");
            $sheet->getRowDimension($rowNum)->setRowHeight(22);
            $rowNum++;
        }

        $sheet->getStyle('A5:D13')->applyFromArray([
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => self::BORDER_THIN_HEX]]],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
        ]);
        $sheet->getStyle('A5:B13')->applyFromArray([
            'font' => ['bold' => true, 'size' => 10, 'color' => ['rgb' => '334155']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::LABEL_BG_HEX]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getStyle('C5:D13')->applyFromArray([
            'font' => ['bold' => true, 'size' => 10, 'color' => ['rgb' => '0F172A']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);

        $sheet->getRowDimension(14)->setRowHeight(12);

        $sheet->setCellValue('A15', 'PARAMETER KRITERIA SELEKSI SUKSESOR');
        $sheet->mergeCells('A15:D15');
        $sheet->getRowDimension(15)->setRowHeight(22);
        $sheet->getStyle('A15')->applyFromArray([
            'font' => ['bold' => true, 'size' => 11, 'color' => ['rgb' => '0F172A']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);

        $sheet->fromArray(['NO', 'KRITERIA', 'SIFAT', 'KETENTUAN'], null, 'A16');
        $this->stylePrimaryHeaderRow($sheet, 'A16:D16', false, self::REPORT_HEADER_BG, 26);

        $r = 17;
        $no = 1;
        foreach (SuccessionPolicy::MANDATORY_CRITERIA_META as $meta) {
            $sheet->fromArray([
                $no++,
                SpreadsheetCell::neutralise($meta['label']),
                'Wajib',
                SpreadsheetCell::neutralise($meta['rule']),
            ], null, 'A'.$r);
            $r++;
        }

        $sheet->fromArray([
            $no,
            'Experience (Bidang Fungsional)',
            'Prioritas (Diutamakan)',
            'Diutamakan memiliki riwayat atau pengalaman sesuai bidang tugas target.',
        ], null, 'A'.$r);

        $lastCriteriaRow = $r;
        $sheet->getStyle("A17:D{$lastCriteriaRow}")->applyFromArray([
            'font' => ['size' => 10, 'color' => ['rgb' => '0F172A']],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => self::BORDER_THIN_HEX]]],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
        ]);

        foreach (range(17, $lastCriteriaRow) as $rowIdx) {
            $sheet->getRowDimension($rowIdx)->setRowHeight(28);
            if ($rowIdx % 2 === 0) {
                $sheet->getStyle("A{$rowIdx}:D{$rowIdx}")->getFill()
                    ->setFillType(Fill::FILL_SOLID)
                    ->getStartColor()
                    ->setRGB(self::ZEBRA_BG_HEX);
            }
        }

        $sheet->getStyle("A17:A{$lastCriteriaRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("C17:C{$lastCriteriaRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("B17:B{$lastCriteriaRow}")->getFont()->setBold(true);

        $sheet->getColumnDimension('A')->setWidth(8);
        $sheet->getColumnDimension('B')->setWidth(34);
        $sheet->getColumnDimension('C')->setWidth(24);
        $sheet->getColumnDimension('D')->setWidth(72);

        $this->applyConfidentialFooter($sheet, $this->user, 16);
    }

    private function buildCandidatesSheet(Worksheet $sheet): void
    {
        $cutoffDate = (string) $this->result['cutoff_date'];
        $evalYearsLabel = implode('–', [$this->result['evaluation_years'][0], $this->result['evaluation_years'][array_key_last($this->result['evaluation_years'])]]);
        $nineBoxLabel = implode('–', [$this->result['nine_box_years'][0], $this->result['nine_box_years'][array_key_last($this->result['nine_box_years'])]]);

        $headers = [
            'NO',
            'PERINGKAT',
            'NIK',
            'NAMA KARYAWAN',
            'JABATAN SAAT INI',
            'UNIT KERJA',
            'RM BAND',
            'JALUR PERGERAKAN',
            'BIDANG SAAT INI',
            'STATUS KELAYAKAN',
            'SKOR WAJIB',
            'SKOR KESIAPAN (%)',
            'PRIORITAS EXPERIENCE',
            '1. LEVEL JABATAN',
            '2. PENGALAMAN LEVEL',
            '3. PENDIDIKAN',
            '4. SISA MASA DINAS',
            '5. KINERJA (3 PERIODE)',
            'SKOR CLI (3 TAHUN)',
            '6. POSISI 9-BOX (3 TAHUN)',
            '7. HASIL ASESMEN (2 TAHUN)',
            '8. DISIPLIN',
        ];

        $sheet->fromArray($headers, null, 'A1');
        $this->stylePrimaryHeaderRow($sheet, 'A1:V1', false, self::REPORT_HEADER_BG, 28);
        // Jangan pakai freezePane pada sheet daftar 22 kolom agar Excel 365 selalu merender ulang teks tajuk saat digulir horizontal.

        $criteriaColumnMap = [
            'N' => 'level_jabatan_asal',
            'O' => 'pengalaman_level',
            'P' => 'pendidikan',
            'Q' => 'sisa_masa_dinas',
            'R' => 'kinerja',
            'T' => 'posisi_9box',
            'U' => 'hasil_asesmen',
            'V' => 'disiplin',
        ];

        $r = 2;
        $no = 1;
        $semanticStyles = [];
        foreach ($this->result['candidates'] as $candidate) {
            $c = $candidate['criteria'];
            $exp = $candidate['experience'];
            $journeyText = collect($exp['journey_summary'] ?? [])
                ->map(fn (array $item): string => $item['bidang'].' ('.$item['duration_label'].')')
                ->implode(', ');
            $expLabel = $this->result['target_bidang']
                ? (($exp['matched'] ? 'Sesuai Bidang' : 'Lintas Bidang').' - '.$journeyText)
                : $journeyText;

            $educationCell = $this->formatEducationCell($c['pendidikan']);
            $performanceCell = $this->formatPerformanceCell($c['kinerja']);
            $cli = $this->buildCliRichText($c['posisi_9box']);
            $nineBoxCell = $this->formatActualCriterionCell($c['posisi_9box']);
            $assessmentCell = $this->formatAssessmentCell($c['hasil_asesmen']);

            $rowValues = [
                $no++,
                $candidate['rank'] ?? '-',
                SpreadsheetCell::neutralise((string) $candidate['nik']),
                SpreadsheetCell::neutralise((string) $candidate['nama']),
                SpreadsheetCell::neutralise((string) $candidate['jabatan']),
                SpreadsheetCell::neutralise((string) $candidate['unit_kerja']),
                SpreadsheetCell::neutralise((string) $candidate['rm_level']),
                SpreadsheetCell::neutralise((string) $candidate['movement_label']),
                SpreadsheetCell::neutralise((string) $candidate['bidang']),
                SpreadsheetCell::neutralise((string) $candidate['overall_label']),
                "{$candidate['passed_count']}/{$candidate['total_mandatory']}",
                (float) ($candidate['readiness_score'] ?? 0.0),
                SpreadsheetCell::neutralise($expLabel),
                SpreadsheetCell::neutralise($this->formatCriterionCell($c['level_jabatan_asal'])),
                SpreadsheetCell::neutralise($this->formatCriterionCell($c['pengalaman_level'])),
                SpreadsheetCell::neutralise($educationCell),
                SpreadsheetCell::neutralise($this->formatCriterionCell($c['sisa_masa_dinas'])),
                SpreadsheetCell::neutralise($performanceCell),
                '',
                SpreadsheetCell::neutralise($nineBoxCell),
                SpreadsheetCell::neutralise($assessmentCell),
                SpreadsheetCell::neutralise($this->formatCriterionCell($c['disiplin'])),
            ];

            $sheet->fromArray($rowValues, null, 'A'.$r);
            $this->writeTextCell($sheet, 'C'.$r, SpreadsheetCell::neutralise((string) $candidate['nik']));
            $sheet->setCellValue('S'.$r, $cli['value']);

            $detailCells = [$educationCell, $performanceCell, $cli['plain'], $nineBoxCell, $assessmentCell];
            $needsFourLineRow = collect($detailCells)->contains(
                fn (string $cell): bool => substr_count($cell, "\n") >= 3
            );
            $needsTallestRow = collect($detailCells)->contains(
                fn (string $cell): bool => substr_count($cell, "\n") >= 2 || mb_strlen($cell) > 68
            ) || mb_strlen((string) $candidate['jabatan']) > 38
                || mb_strlen((string) $candidate['unit_kerja']) > 36;
            $hasMultiLine = collect($detailCells)->contains(
                fn (string $cell): bool => str_contains($cell, "\n")
            );
            $rowHeight = match (true) {
                $needsFourLineRow => 58,
                $needsTallestRow => 48,
                $hasMultiLine => 38,
                default => 28,
            };
            $sheet->getRowDimension($r)->setRowHeight($rowHeight);

            $overallKey = match ($candidate['overall_status']) {
                SuccessionPolicy::OVERALL_QUALIFIED => SuccessionPolicy::STATUS_PASS,
                SuccessionPolicy::OVERALL_DATA_GAP => SuccessionPolicy::STATUS_DATA_GAP,
                default => SuccessionPolicy::STATUS_FAIL,
            };
            $semanticStyles[] = ["J{$r}", $overallKey, true];

            foreach ($criteriaColumnMap as $colLetter => $criterionKey) {
                $semanticStyles[] = ["{$colLetter}{$r}", (string) $c[$criterionKey]['status'], false];
            }

            $r++;
        }

        $lastRow = max(1, $r - 1);

        if ($lastRow >= 2) {
            $sheet->getStyle("A2:V{$lastRow}")->applyFromArray([
                'font' => ['size' => 9.5, 'color' => ['rgb' => '0F172A']],
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => self::BORDER_THIN_HEX]]],
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            ]);

            foreach (range(2, $lastRow) as $rowIdx) {
                if ($rowIdx % 2 === 1) {
                    $sheet->getStyle("A{$rowIdx}:V{$rowIdx}")->getFill()
                        ->setFillType(Fill::FILL_SOLID)
                        ->getStartColor()
                        ->setRGB(self::ZEBRA_BG_HEX);
                }
            }

            foreach (['A', 'B', 'C', 'G', 'I', 'K'] as $centerCol) {
                $sheet->getStyle("{$centerCol}2:{$centerCol}{$lastRow}")
                    ->getAlignment()
                    ->setHorizontal(Alignment::HORIZONTAL_CENTER);
            }

            $sheet->getStyle("B2:B{$lastRow}")->getFont()->setBold(true);
            $sheet->getStyle("D2:D{$lastRow}")->getFont()->setBold(true);
            $sheet->getStyle("J2:J{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("L2:L{$lastRow}")->applyFromArray([
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_RIGHT],
                'numberFormat' => ['formatCode' => '0.0"%"'],
            ]);

            foreach ($semanticStyles as [$coord, $statusKey, $isBold]) {
                $this->applySemanticStatusStyle($sheet, $coord, $statusKey, $isBold);
            }
        }

        $sheet->setAutoFilter("A1:V{$lastRow}");

        $widths = [
            'A' => 9,
            'B' => 15,
            'C' => 14,
            'D' => 30,
            'E' => 34,
            'F' => 32,
            'G' => 13,
            'H' => 20,
            'I' => 17,
            'J' => 25,
            'K' => 14,
            'L' => 20,
            'M' => 32,
            'N' => 30,
            'O' => 34,
            'P' => 40,
            'Q' => 32,
            'R' => 34,
            'S' => 28,
            'T' => 32,
            'U' => 44,
            'V' => 30,
        ];
        foreach ($widths as $col => $width) {
            $sheet->getColumnDimension($col)->setAutoSize(false)->setWidth($width);
        }

        $this->applyConfidentialFooter(
            $sheet,
            $this->user,
            1,
            "DAFTAR KANDIDAT SUKSESOR BOD-1 / RM-1 PER {$cutoffDate} · Kinerja: {$evalYearsLabel} · 9-Box: {$nineBoxLabel}"
        );
    }

    private function applySemanticStatusStyle(Worksheet $sheet, string $coordinate, string $status, bool $bold): void
    {
        [$fillHex, $textHex] = match ($status) {
            SuccessionPolicy::STATUS_PASS => [self::PASS_FILL_HEX, self::PASS_TEXT_HEX],
            SuccessionPolicy::STATUS_DATA_GAP => [self::GAP_FILL_HEX, self::GAP_TEXT_HEX],
            default => [self::FAIL_FILL_HEX, self::FAIL_TEXT_HEX],
        };

        $sheet->getStyle($coordinate)->applyFromArray([
            'font' => ['bold' => $bold, 'size' => 9.5, 'color' => ['rgb' => $textHex]],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $fillHex]],
        ]);
    }

    /**
     * @param  array<string, mixed>  $criterion
     */
    private function formatCriterionCell(array $criterion): string
    {
        $prefix = $this->formatCriterionPrefix((string) $criterion['status']);

        return "{$prefix} {$criterion['summary']}";
    }

    /**
     * @param  array<string, mixed>  $criterion
     */
    private function formatEducationCell(array $criterion): string
    {
        $prefix = $this->formatCriterionPrefix((string) $criterion['status']);
        $summary = (string) ($criterion['summary'] ?? '-');
        $detailParts = array_values(array_filter([
            trim((string) ($criterion['details']['sekolah'] ?? '')),
            trim((string) ($criterion['details']['jurusan'] ?? '')),
        ]));

        return $detailParts !== []
            ? "{$prefix} {$summary}\n".implode(' — ', $detailParts)
            : "{$prefix} {$summary}";
    }

    /**
     * @param  array<string, mixed>  $criterion
     */
    private function formatPerformanceCell(array $criterion): string
    {
        $records = $criterion['details']['records'] ?? [];
        if (! is_array($records) || $records === []) {
            return $this->formatActualCriterionCell($criterion);
        }

        $prefix = $this->formatCriterionPrefix((string) $criterion['status']);
        $lines = array_map(function (array $record): string {
            $hasScore = is_numeric($record['skor'] ?? null);
            $rating = trim((string) ($record['rating'] ?? ''));

            $value = match (true) {
                $hasScore && $rating !== '' => number_format((float) $record['skor'], 2, ',', '.')." ({$rating})",
                $hasScore => number_format((float) $record['skor'], 2, ',', '.'),
                $rating !== '' => $rating,
                default => '–',
            };

            return "{$record['tahun']}: {$value}";
        }, $records);

        return "{$prefix}\n".implode("\n", $lines);
    }

    /**
     * @param  array<string, mixed>  $criterion
     */
    private function formatActualCriterionCell(array $criterion): string
    {
        $prefix = $this->formatCriterionPrefix((string) $criterion['status']);
        $actual = trim((string) ($criterion['actual'] ?? ''));

        if ($actual === '') {
            return "{$prefix} {$criterion['summary']}";
        }

        $stackedLines = str_replace(', ', "\n", $actual);

        return "{$prefix}\n{$stackedLines}";
    }

    /**
     * @param  array<string, mixed>  $nineBoxCriterion
     * @return array{value: RichText|string, plain: string}
     */
    private function buildCliRichText(array $nineBoxCriterion): array
    {
        $records = $nineBoxCriterion['details']['records'] ?? [];
        if (! is_array($records) || $records === []) {
            return ['value' => '-', 'plain' => '-'];
        }

        $richText = new RichText;
        $plainLines = [];

        foreach ($records as $index => $record) {
            $prefixNewline = $index > 0 ? "\n" : '';

            if (is_numeric($record['skor_cli'] ?? null)) {
                $score = (float) $record['skor_cli'];
                [$label, $colorHex] = match ($this->talentMatrix()->classifyBand($score)) {
                    TalentMatrixService::BAND_LOW => ['LOW', self::CLI_LOW_TEXT_HEX],
                    TalentMatrixService::BAND_MID => ['MIDDLE', self::CLI_MID_TEXT_HEX],
                    default => ['HIGH', self::CLI_HIGH_TEXT_HEX],
                };
                $line = "{$record['tahun']}: ".number_format($score, 2, ',', '.')." ({$label})";
                $run = $richText->createTextRun($prefixNewline.$line);
                $run->getFont()
                    ->setBold(true)
                    ->setSize(9.5)
                    ->setColor(new Color('FF'.$colorHex));
            } else {
                $line = "{$record['tahun']}: –";
                $run = $richText->createTextRun($prefixNewline.$line);
                $run->getFont()
                    ->setSize(9.5)
                    ->setColor(new Color('FF'.self::MUTED_TEXT_HEX));
            }

            $plainLines[] = $line;
        }

        return [
            'value' => $richText,
            'plain' => implode("\n", $plainLines),
        ];
    }

    private function talentMatrix(): TalentMatrixService
    {
        return $this->talentMatrix ??= app(TalentMatrixService::class);
    }

    /**
     * @param  array<string, mixed>  $criterion
     */
    private function formatAssessmentCell(array $criterion): string
    {
        $prefix = $this->formatCriterionPrefix((string) $criterion['status']);
        $actual = trim((string) ($criterion['actual'] ?? ''));
        $lembaga = trim((string) ($criterion['details']['lembaga_asesmen'] ?? ''));

        if ($actual === '') {
            return "{$prefix} {$criterion['summary']}";
        }

        return $lembaga !== '' ? "{$prefix}\n{$actual}\n{$lembaga}" : "{$prefix}\n{$actual}";
    }

    private function formatCriterionPrefix(string $status): string
    {
        return match ($status) {
            SuccessionPolicy::STATUS_PASS => '[MEMENUHI]',
            SuccessionPolicy::STATUS_FAIL => '[TIDAK MEMENUHI]',
            default => '[DATA BELUM LENGKAP]',
        };
    }
}
