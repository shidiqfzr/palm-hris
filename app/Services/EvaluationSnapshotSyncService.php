<?php

namespace App\Services;

use App\Models\EmployeeAssessment;
use App\Models\Evaluation;
use App\Models\MasterAuditLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Synchronizes historical organizational position snapshots on `evaluations` and `employee_assessments`
 * from Riwayat Karir (`job_histories`) in an atomic, UU PDP-compliant transaction.
 */
class EvaluationSnapshotSyncService
{
    public function __construct(
        private ?EvaluationPositionResolver $resolver = null,
    ) {
        $this->resolver ??= app(EvaluationPositionResolver::class);
    }

    /**
     * @param  array<int, string>|null  $nikScope
     * @return array{evaluations_scanned: int, evaluations_updated: int, assessments_scanned: int, assessments_updated: int}
     */
    public function sync(bool $onlyMissing = false, bool $dryRun = false, ?User $actor = null, ?array $nikScope = null): array
    {
        $scopedNiks = $nikScope !== null
            ? array_values(array_unique(array_filter(array_map('strval', $nikScope), fn (string $nik): bool => $nik !== '')))
            : null;

        if ($scopedNiks === []) {
            return [
                'evaluations_scanned' => 0,
                'evaluations_updated' => 0,
                'assessments_scanned' => 0,
                'assessments_updated' => 0,
            ];
        }

        $evaluations = Evaluation::query()
            ->when($scopedNiks !== null, fn ($q) => $q->whereIn('employee_nik', $scopedNiks))
            ->when($onlyMissing, fn ($q) => $q->whereNull('jabatan'))
            ->orderBy('id')
            ->get();

        $assessments = EmployeeAssessment::query()
            ->when($scopedNiks !== null, fn ($q) => $q->whereIn('employee_nik', $scopedNiks))
            ->when($onlyMissing, fn ($q) => $q->whereNull('jabatan'))
            ->orderBy('id')
            ->get();

        $niks = $evaluations->pluck('employee_nik')
            ->merge($assessments->pluck('employee_nik'))
            ->unique()
            ->values()
            ->all();

        $historiesByNik = $this->resolver->preloadHistoriesForNiks($niks);

        $evalChanges = [];
        foreach ($evaluations as $evaluation) {
            $resolved = $this->resolver->resolveForEvaluationYear(
                (string) $evaluation->employee_nik,
                (int) $evaluation->tahun,
                $historiesByNik->get((string) $evaluation->employee_nik) ?? collect(),
            );

            if (
                $evaluation->jabatan !== $resolved['jabatan']
                || $evaluation->unit_kerja !== $resolved['unit_kerja']
                || $evaluation->rm_level !== $resolved['rm_level']
                || $evaluation->bidang_tugas !== $resolved['bidang_tugas']
            ) {
                $evalChanges[] = ['model' => $evaluation, 'values' => $resolved];
            }
        }

        $assessChanges = [];
        foreach ($assessments as $assessment) {
            $resolved = $this->resolver->resolveForAssessmentDate(
                (string) $assessment->employee_nik,
                $assessment->tanggal_pelaksanaan,
                $historiesByNik->get((string) $assessment->employee_nik) ?? collect(),
            );

            if (
                $assessment->jabatan !== $resolved['jabatan']
                || $assessment->unit_kerja !== $resolved['unit_kerja']
                || $assessment->rm_level !== $resolved['rm_level']
            ) {
                $assessChanges[] = ['model' => $assessment, 'values' => $resolved];
            }
        }

        $evalUpdated = count($evalChanges);
        $assessUpdated = count($assessChanges);
        $totalUpdated = $evalUpdated + $assessUpdated;

        if (! $dryRun && $totalUpdated > 0) {
            DB::transaction(function () use ($evalChanges, $assessChanges, $evalUpdated, $assessUpdated, $totalUpdated, $onlyMissing, $actor): void {
                foreach ($evalChanges as $change) {
                    $change['model']->forceFill($change['values'])->save();
                }

                foreach ($assessChanges as $change) {
                    $change['model']->forceFill($change['values'])->save();
                }

                // UU PDP: catat jumlah baris agregat dan mode saja, tanpa NIK, nama, atau skor.
                MasterAuditLog::record(
                    $actor,
                    'evaluation.snapshots_synced',
                    'evaluation',
                    null,
                    'Sinkronisasi Snapshot Jabatan Penilaian & Asesmen',
                    null,
                    [
                        'jumlah_baris' => $totalUpdated,
                        'evaluasi_diperbarui' => $evalUpdated,
                        'asesmen_diperbarui' => $assessUpdated,
                        'mode' => $onlyMissing ? 'hanya_kosong' : 'penuh',
                    ],
                );
            });
        }

        return [
            'evaluations_scanned' => $evaluations->count(),
            'evaluations_updated' => $evalUpdated,
            'assessments_scanned' => $assessments->count(),
            'assessments_updated' => $assessUpdated,
        ];
    }
}
