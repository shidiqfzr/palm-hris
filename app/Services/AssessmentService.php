<?php

namespace App\Services;

use App\Models\EmployeeAssessment;
use App\Models\MasterAuditLog;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class AssessmentService
{
    public function __construct(
        private ?EvaluationPositionResolver $positionResolver = null,
    ) {
        $this->positionResolver ??= app(EvaluationPositionResolver::class);
    }

    /**
     * Menyimpan riwayat asesmen baru beserta snapshot jabatan dari Riwayat Karir pada tanggal pelaksanaan.
     * Jika tanggal pelaksanaan terisi dan expired_at kosong, masa berlaku otomatis diisi +3 tahun.
     *
     * @param  array<string, mixed>  $data
     */
    public function processStore(array $data): EmployeeAssessment
    {
        unset($data['jabatan'], $data['unit_kerja'], $data['rm_level']);
        $data = $this->withDefaultExpiry($data);

        $nik = (string) ($data['employee_nik'] ?? '');
        $snapshot = $nik !== ''
            ? $this->positionResolver->resolveForAssessmentDate($nik, $data['tanggal_pelaksanaan'] ?? null)
            : ['jabatan' => null, 'unit_kerja' => null, 'rm_level' => null];

        $data = array_merge($data, $snapshot);

        return DB::transaction(function () use ($data): EmployeeAssessment {
            $assessment = EmployeeAssessment::create($data);

            $this->audit('assessment.created', $assessment, null, ['kolom_diubah' => $this->filledLabels($assessment)]);

            return $assessment;
        });
    }

    /**
     * Memperbarui riwayat asesmen. Snapshot jabatan dipertahankan dan hanya dihitung ulang bila tanggal
     * pelaksanaan berubah.
     * Skor dan hasil asesmen bersifat rahasia (UU PDP): jejak audit hanya memuat nama kolom yang berubah.
     *
     * @param  array<string, mixed>  $data
     */
    public function processUpdate(EmployeeAssessment $assessment, array $data): bool
    {
        unset($data['jabatan'], $data['unit_kerja'], $data['rm_level']);
        $data = $this->withDefaultExpiry($data);

        if (array_key_exists('tanggal_pelaksanaan', $data)) {
            $oldDate = $assessment->tanggal_pelaksanaan?->toDateString();
            $newDate = ! empty($data['tanggal_pelaksanaan'])
                ? Carbon::parse((string) $data['tanggal_pelaksanaan'])->toDateString()
                : null;

            if ($newDate !== $oldDate) {
                $snapshot = $this->positionResolver->resolveForAssessmentDate(
                    (string) $assessment->employee_nik,
                    $newDate,
                );
                $data = array_merge($data, $snapshot);
            }
        }

        return DB::transaction(function () use ($assessment, $data): bool {
            $assessment->fill($data);
            $changed = $this->changedLabels($assessment);
            $saved = $assessment->save();

            if ($changed !== []) {
                $this->audit('assessment.updated', $assessment, null, ['kolom_diubah' => $changed]);
            }

            return $saved;
        });
    }

    /**
     * Menghapus riwayat asesmen beserta jejak audit dalam satu transaksi.
     */
    public function processDestroy(EmployeeAssessment $assessment, string $reason): void
    {
        DB::transaction(function () use ($assessment, $reason): void {
            $this->audit('assessment.deleted', $assessment, null, null, $reason);

            $assessment->delete();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function withDefaultExpiry(array $data): array
    {
        $tanggal = $data['tanggal_pelaksanaan'] ?? null;
        $expired = $data['expired_at'] ?? null;

        if (! empty($tanggal) && empty($expired)) {
            $data['expired_at'] = Carbon::parse($tanggal)
                ->addYears(EmployeeAssessment::DEFAULT_VALIDITY_YEARS)
                ->toDateString();
        }

        return $data;
    }

    /**
     * @return list<string>
     */
    private function changedLabels(EmployeeAssessment $assessment): array
    {
        return $this->labelsFor(array_keys($assessment->getDirty()));
    }

    /**
     * @return list<string>
     */
    private function filledLabels(EmployeeAssessment $assessment): array
    {
        $filled = array_keys(array_filter(
            $assessment->getAttributes(),
            fn (mixed $value, string $key): bool => $value !== null && $value !== '' && ! in_array($key, ['id', 'employee_nik', 'created_at', 'updated_at'], true),
            ARRAY_FILTER_USE_BOTH,
        ));

        return $this->labelsFor($filled);
    }

    /**
     * @param  list<string>  $columns
     * @return list<string>
     */
    private function labelsFor(array $columns): array
    {
        return array_values(array_map(
            fn (string $column): string => MasterAuditLog::FIELD_LABELS[$column] ?? $column,
            array_values(array_diff($columns, ['updated_at'])),
        ));
    }

    /**
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     */
    private function audit(string $action, EmployeeAssessment $assessment, ?array $old, ?array $new, ?string $reason = null): void
    {
        $assessment->loadMissing('employee:nik,nama');

        MasterAuditLog::record(
            auth()->user(),
            $action,
            'assessment',
            $assessment->id,
            'Asesmen '.$assessment->employee_nik.' - '.($assessment->employee?->nama ?? '-'),
            $old,
            $new,
            $reason,
        );
    }
}
