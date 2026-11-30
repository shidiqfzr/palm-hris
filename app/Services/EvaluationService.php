<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\Evaluation;
use App\Models\MasterAuditLog;
use Illuminate\Support\Facades\DB;

class EvaluationService
{
    public function __construct(
        private ?ManPowerPlanningService $planning = null,
    ) {
        $this->planning ??= app(ManPowerPlanningService::class);
    }

    /**
     * Memproses dan menyimpan data Evaluation tahunan baru.
     * Bidang Tugas diturunkan otomatis dari Master Formasi jabatan karyawan (DOMAIN.md §3.6 & §4.3).
     * Penyimpanan dan jejak audit ditulis dalam satu transaksi (UU PDP: hanya nama kolom, tanpa skor).
     *
     * @param  array<string, mixed>  $data
     */
    public function processStore(array $data): Evaluation
    {
        $employee = ! empty($data['employee_nik'])
            ? Employee::query()->where('nik', $data['employee_nik'])->first()
            : null;

        $data['bidang_tugas'] = $employee
            ? $this->planning->determineBidang($employee)
            : null;

        return DB::transaction(function () use ($data): Evaluation {
            $evaluation = Evaluation::create($data);

            $this->audit('evaluation.created', $evaluation, null, ['kolom_diubah' => $this->filledLabels($evaluation)]);

            return $evaluation;
        });
    }

    /**
     * Memproses dan memperbarui data Evaluation tahunan.
     * Bidang Tugas dipertahankan sebagai snapshot historis pada periode evaluasi tersebut.
     * Skor kinerja dan 9-box bersifat rahasia (UU PDP): jejak audit hanya memuat nama kolom yang berubah.
     *
     * @param  array<string, mixed>  $data
     */
    public function processUpdate(Evaluation $evaluation, array $data): bool
    {
        unset($data['bidang_tugas']);

        return DB::transaction(function () use ($evaluation, $data): bool {
            $evaluation->fill($data);
            $changed = $this->changedLabels($evaluation);
            $saved = $evaluation->save();

            if ($changed !== []) {
                $this->audit('evaluation.updated', $evaluation, null, ['kolom_diubah' => $changed]);
            }

            return $saved;
        });
    }

    /**
     * Menghapus penilaian dan mencatat penghapusan pada riwayat perubahan dalam satu transaksi.
     */
    public function processDestroy(Evaluation $evaluation, string $reason): void
    {
        DB::transaction(function () use ($evaluation, $reason): void {
            $this->audit('evaluation.deleted', $evaluation, null, null, $reason);

            $evaluation->delete();
        });
    }

    /**
     * @return list<string>
     */
    private function changedLabels(Evaluation $evaluation): array
    {
        return $this->labelsFor(array_keys($evaluation->getDirty()));
    }

    /**
     * @return list<string>
     */
    private function filledLabels(Evaluation $evaluation): array
    {
        $filled = array_keys(array_filter(
            $evaluation->getAttributes(),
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
    private function audit(string $action, Evaluation $evaluation, ?array $old, ?array $new, ?string $reason = null): void
    {
        $evaluation->loadMissing('employee:nik,nama');

        MasterAuditLog::record(
            auth()->user(),
            $action,
            'evaluation',
            $evaluation->id,
            'Evaluasi '.$evaluation->tahun.' · '.$evaluation->employee_nik.' - '.($evaluation->employee?->nama ?? '-'),
            $old,
            $new,
            $reason,
        );
    }
}
