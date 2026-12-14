<?php

namespace App\Services;

use App\Models\Evaluation;
use App\Models\MasterAuditLog;
use App\Services\Concerns\AuditsConfidentialFields;
use Illuminate\Support\Facades\DB;

class EvaluationService
{
    use AuditsConfidentialFields;

    public function __construct(
        private ?EvaluationPositionResolver $positionResolver = null,
        private ?TalentMatrixService $talentMatrix = null,
    ) {
        $this->positionResolver ??= app(EvaluationPositionResolver::class);
        $this->talentMatrix ??= app(TalentMatrixService::class);
    }

    /**
     * Memproses dan menyimpan data Evaluation tahunan baru.
     * Jabatan, unit kerja, RM Band, dan Bidang Tugas diturunkan otomatis dari Riwayat Karir pada
     * tahun evaluasi tersebut (DOMAIN.md §2.3 & §9.5a).
     * Skor CLI (bila komponen dikirim) dan Kategori 9-Box dihitung otomatis via TalentMatrixService (N/A bila salah satu skor kosong).
     * Penyimpanan dan jejak audit ditulis dalam satu transaksi (UU PDP: hanya nama kolom, tanpa skor).
     *
     * @param  array<string, mixed>  $data
     */
    public function processStore(array $data): Evaluation
    {
        unset($data['jabatan'], $data['unit_kerja'], $data['rm_level'], $data['bidang_tugas']);
        $data = $this->applyMatrixCalculations($data);

        $nik = (string) ($data['employee_nik'] ?? '');
        $tahun = (int) ($data['tahun'] ?? 0);

        $snapshot = $nik !== '' && $tahun > 0
            ? $this->positionResolver->resolveForEvaluationYear($nik, $tahun)
            : ['jabatan' => null, 'unit_kerja' => null, 'rm_level' => null, 'bidang_tugas' => null];

        $data = array_merge($data, $snapshot);

        return DB::transaction(function () use ($data): Evaluation {
            $evaluation = Evaluation::create($data);

            $this->audit('evaluation.created', $evaluation, null, ['kolom_diubah' => $this->filledFieldLabels($evaluation)]);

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
        $data = $this->applyMatrixCalculations($data, $evaluation);

        if (isset($data['tahun']) && (int) $data['tahun'] !== (int) $evaluation->tahun) {
            $snapshot = $this->positionResolver->resolveForEvaluationYear(
                (string) $evaluation->employee_nik,
                (int) $data['tahun'],
            );
            $data = array_merge($data, $snapshot);
        }

        return DB::transaction(function () use ($evaluation, $data): bool {
            $evaluation->fill($data);
            $changed = $this->changedFieldLabels($evaluation);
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

    /**
     * Hitung skor CLI dari sub-komponen (bila lengkap) dan turunkan kategori 9-Box secara otoritatif
     * sesuai aturan Holding (N/A bila skor kinerja atau skor CLI kosong).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function applyMatrixCalculations(array $data, ?Evaluation $existing = null): array
    {
        $hasSubComponents = isset($data['cli_inti'], $data['cli_kepemimpinan'], $data['cli_manajerial'], $data['cli_spesifik'])
            && $data['cli_inti'] !== ''
            && $data['cli_kepemimpinan'] !== ''
            && $data['cli_manajerial'] !== ''
            && $data['cli_spesifik'] !== '';

        if ($hasSubComponents) {
            $calculated = $this->talentMatrix->calculateCli(
                (float) $data['cli_inti'],
                (float) $data['cli_kepemimpinan'],
                (float) $data['cli_manajerial'],
                (float) $data['cli_spesifik'],
            );
            $data['skor_cli_9box'] = $calculated['cli'];
        }

        unset($data['cli_inti'], $data['cli_kepemimpinan'], $data['cli_manajerial'], $data['cli_spesifik']);

        $perfRaw = array_key_exists('skor_smkbk_9box', $data)
            ? $data['skor_smkbk_9box']
            : $existing?->skor_smkbk_9box;
        $cliRaw = array_key_exists('skor_cli_9box', $data)
            ? $data['skor_cli_9box']
            : $existing?->skor_cli_9box;

        $perf = $perfRaw !== null && $perfRaw !== '' ? (float) $perfRaw : null;
        $cli = $cliRaw !== null && $cliRaw !== '' ? (float) $cliRaw : null;

        $data['kategori_9box'] = $this->talentMatrix->resolveCategory($perf, $cli);

        return $data;
    }
}
