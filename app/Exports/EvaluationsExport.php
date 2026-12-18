<?php

namespace App\Exports;

use App\Exports\Concerns\FormatsConfidentialReport;
use App\Models\Employee;
use App\Models\Evaluation;
use App\Models\Position;
use App\Models\User;
use App\Services\EvaluationRecapService;
use App\Services\TalentMatrixService;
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
 * Ekspor Excel Daftar Evaluasi Kinerja Tahunan & 9-Box (UU PDP No. 27/2022 & OWASP CWE-1236).
 */
class EvaluationsExport extends DefaultValueBinder implements FromQuery, WithColumnFormatting, WithCustomChunkSize, WithCustomValueBinder, WithEvents, WithHeadings, WithMapping, WithProperties, WithTitle
{
    use FormatsConfidentialReport;

    public function bindValue(Cell $cell, mixed $value): bool
    {
        if ($this->bindTextColumns($cell, $value, ['B'])) {
            return true;
        }

        return parent::bindValue($cell, $value);
    }

    /** @var array<int, ?int> */
    private array $cliSourceByTargetYear = [];

    /** @var array<int, array<string, float>> */
    private array $cliScoresByYear = [];

    private ?EvaluationRecapService $recapService = null;

    private ?TalentMatrixService $talentMatrix = null;

    public function __construct(
        private readonly Builder $query,
        private readonly ?User $user = null,
        private readonly ?int $targetBoxYear = null,
        private readonly bool $useCalculatedNineBox = false,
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
            'JABATAN (PERIODE)',
            'UNIT KERJA (PERIODE)',
            'RM BAND (PERIODE)',
            'TAHUN',
            'SISTEM KINERJA',
            'SKOR KINERJA',
            'PERFORMANCE RATING',
            'SKOR CLI',
            'KATEGORI 9-BOX',
            'BIDANG FUNGSIONAL',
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

        $displayCli = $this->resolveEffectiveCli($evaluation);
        $perf = $evaluation->skor_smkbk_9box !== null ? (float) $evaluation->skor_smkbk_9box : null;
        $mapped = $this->matrixService()->mapScores($perf, $displayCli);
        $computedBox = $mapped !== null ? "{$mapped['category']} (Kotak {$mapped['roman']})" : null;

        if ($this->useCalculatedNineBox) {
            $kategori = $computedBox ?? 'N/A';
        } else {
            $kategori = $evaluation->kategori_9box ?: ($computedBox ?? '');
        }

        return [
            $this->rowNumber,
            SpreadsheetCell::neutralise($evaluation->employee_nik),
            SpreadsheetCell::neutralise($evaluation->employee?->nama),
            SpreadsheetCell::neutralise($evaluation->jabatan),
            SpreadsheetCell::neutralise($evaluation->unit_kerja),
            SpreadsheetCell::neutralise($evaluation->rm_level),
            (int) $evaluation->tahun,
            SpreadsheetCell::neutralise($evaluation->sistem_kinerja),
            $evaluation->skor_smkbk_9box !== null ? (float) $evaluation->skor_smkbk_9box : '',
            SpreadsheetCell::neutralise($evaluation->performance_rating),
            $displayCli !== null ? $displayCli : '',
            SpreadsheetCell::neutralise($kategori),
            SpreadsheetCell::neutralise($evaluation->bidang_tugas),
            SpreadsheetCell::neutralise($evaluation->keterangan),
        ];
    }

    private function resolveEffectiveCli(Evaluation $evaluation): ?float
    {
        $useOwnCli = $evaluation->skor_cli_9box !== null
            && ($this->targetBoxYear === null || $this->targetBoxYear === (int) $evaluation->tahun);

        if ($useOwnCli) {
            return (float) $evaluation->skor_cli_9box;
        }

        $isKarpim = in_array((string) $evaluation->rm_level, Position::KARPIM_RM_LEVELS, true)
            || ($evaluation->rm_level === null && $evaluation->employee?->level === Employee::LEVEL_KARPIM);

        if (! $isKarpim) {
            return null;
        }

        $targetYear = $this->targetBoxYear ?? (int) $evaluation->tahun;
        if (! array_key_exists($targetYear, $this->cliSourceByTargetYear)) {
            $this->cliSourceByTargetYear[$targetYear] = $this->recapService()->resolveCliSourceYear($targetYear)['year'];
        }

        $cliYear = $this->cliSourceByTargetYear[$targetYear];
        if ($cliYear === null) {
            return null;
        }

        if (! array_key_exists($cliYear, $this->cliScoresByYear)) {
            $this->cliScoresByYear[$cliYear] = Evaluation::query()
                ->where('tahun', $cliYear)
                ->whereNotNull('skor_cli_9box')
                ->pluck('skor_cli_9box', 'employee_nik')
                ->map(fn ($v): float => (float) $v)
                ->all();
        }

        return $this->cliScoresByYear[$cliYear][$evaluation->employee_nik] ?? null;
    }

    private function recapService(): EvaluationRecapService
    {
        return $this->recapService ??= app(EvaluationRecapService::class);
    }

    private function matrixService(): TalentMatrixService
    {
        return $this->talentMatrix ??= app(TalentMatrixService::class);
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
