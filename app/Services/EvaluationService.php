<?php

namespace App\Services;

use App\Models\Evaluation;
use App\Models\MasterAuditLog;
use Illuminate\Support\Facades\DB;

class EvaluationService
{
    public function __construct(
        private ?EvaluationPositionResolver $positionResolver = null,
    ) {
        $this->positionResolver ??= app(EvaluationPositionResolver::class);
    }

    /**
     * Memproses dan menyimpan data Evaluation tahunan baru.
     * Jabatan, unit kerja, RM Band, dan Bidang Tugas diturunkan otomatis dari Riwayat Karir pada
     * tahun evaluasi tersebut (DOMAIN.md §2.3 & §9.5a).
     * Penyimpanan dan jejak audit ditulis dalam satu transaksi (UU PDP: hanya nama kolom, tanpa skor).
     *
     * @param  array<string, mixed>  $data
     */
    public function processStore(array $data): Evaluation
    {
        unset($data['jabatan'], $data['unit_kerja'], $data['rm_level'], $data['bidang_tugas']);

        $nik = (string) ($data['employee_nik'] ?? '');
        $tahun = (int) ($data['tahun'] ?? 0);

        $snapshot = $nik !== '' && $tahun > 0
            ? $this->positionResolver->resolveForEvaluationYear($nik, $tahun)
            : ['jabatan' => null, 'unit_kerja' => null, 'rm_level' => null, 'bidang_tugas' => null];

        $data = array_merge($data, $snapshot);

        return DB::transaction(function () use ($data): Evaluation {
            $evaluation = Evaluation::create($data);

            $this->audit('evaluation.created', $evaluation, null, ['kolom_diubah' => $this->filledLabels($evaluation)]);

            return $evaluation;
        });
    }

    /**
     * Memproses dan memperbarui data Evaluation tahunan.
     * Snapshot jabatan/unit/RM/bidang dipertahankan sebagai rekaman historis periode evaluasi,
     * dan hanya dihitung ulang bila tahun evaluasi berubah.
     * Skor kinerja dan 9-box bersifat rahasia (UU PDP): jejak audit hanya memuat nama kolom yang berubah.
     *
     * @param  array<string, mixed>  $data
     */
    public function processUpdate(Evaluation $evaluation, array $data): bool
    {
        unset($data['jabatan'], $data['unit_kerja'], $data['rm_level'], $data['bidang_tugas']);

        if (isset($data['tahun']) && (int) $data['tahun'] !== (int) $evaluation->tahun) {
            $snapshot = $this->positionResolver->resolveForEvaluationYear(
                (string) $evaluation->employee_nik,
                (int) $data['tahun'],
            );
            $data = array_merge($data, $snapshot);
        }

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
