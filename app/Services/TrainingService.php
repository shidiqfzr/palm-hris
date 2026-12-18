<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\MasterAuditLog;
use App\Models\Training;
use Carbon\CarbonInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class TrainingService
{
    public function __construct(
        private ?EvaluationPositionResolver $positionResolver = null,
    ) {
        $this->positionResolver ??= app(EvaluationPositionResolver::class);
    }

    /**
     * Menghitung ulang total Man Hours pelatihan berdasarkan hari belajar efektif & jam belajar
     * (menghormati penyesuaian per peserta bila diisi, atau memakai bawaan program).
     */
    public function recalculateManHours(Training $training): void
    {
        $pivots = DB::table('employee_training')
            ->where('training_id', $training->id)
            ->get(['jumlah_hari', 'jam_belajar_per_hari']);

        $defaultDays = $training->effective_days ?? 0;
        $defaultHours = (int) ($training->jam_belajar_per_hari ?? 0);

        $totalManHours = 0;

        foreach ($pivots as $pivot) {
            $days = $pivot->jumlah_hari !== null
                ? (int) $pivot->jumlah_hari
                : $defaultDays;
            $hours = $pivot->jam_belajar_per_hari !== null
                ? (int) $pivot->jam_belajar_per_hari
                : $defaultHours;

            $totalManHours += max(0, $days) * max(0, $hours);
        }

        $training->jumlah_man_hours = $totalManHours;
        $training->save();
    }

    /**
     * Menyelaraskan total biaya tiket & pelatihan program dari rincian peserta apabila ada peserta
     * yang mencatat biaya individual. Bila tidak ada catatan biaya peserta, biaya program dipertahankan.
     */
    public function syncCostsFromParticipantsIfTracked(
        Training $training,
        bool $resetTicketIfNoneTracked = false,
        bool $resetCostIfNoneTracked = false,
    ): void {
        $rows = DB::table('employee_training')
            ->where('training_id', $training->id)
            ->get(['biaya_tiket', 'biaya_pelatihan']);

        $hasTicketTracked = $rows->contains(fn ($row) => $row->biaya_tiket !== null);
        $hasCostTracked = $rows->contains(fn ($row) => $row->biaya_pelatihan !== null);

        $dirty = false;
        if ($hasTicketTracked) {
            $training->biaya_tiket_peserta = (int) $rows->sum(fn ($row) => (int) ($row->biaya_tiket ?? 0));
            $dirty = true;
        } elseif ($resetTicketIfNoneTracked && (int) ($training->biaya_tiket_peserta ?? 0) !== 0) {
            $training->biaya_tiket_peserta = 0;
            $dirty = true;
        }

        if ($hasCostTracked) {
            $training->biaya_pelatihan = (int) $rows->sum(fn ($row) => (int) ($row->biaya_pelatihan ?? 0));
            $dirty = true;
        } elseif ($resetCostIfNoneTracked && (int) ($training->biaya_pelatihan ?? 0) !== 0) {
            $training->biaya_pelatihan = 0;
            $dirty = true;
        }

        if ($dirty) {
            $training->save();
        }
    }

    /**
     * Menyimpan pelatihan baru beserta Man Hours awal dan jejak audit dalam satu transaksi.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Training
    {
        $data = $this->normalizeTrainingAttributes($data);

        return DB::transaction(function () use ($data): Training {
            $training = Training::create($data);
            $this->recalculateManHours($training);

            $this->audit('training.created', $training, null, $this->snapshot($training, array_keys($data)));

            return $training;
        });
    }

    /**
     * Memperbarui pelatihan, menghitung ulang Man Hours, dan mencatat perubahan dalam satu transaksi.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Training $training, array $data): Training
    {
        $data = $this->normalizeTrainingAttributes($data);

        return DB::transaction(function () use ($training, $data): Training {
            $training->fill($data);
            $columns = array_keys($training->getDirty());
            $old = $this->snapshot($training, $columns, original: true);
            $training->save();
            $this->recalculateManHours($training);

            if ($columns !== []) {
                $this->audit('training.updated', $training, $old, $this->snapshot($training, $columns));
            }

            return $training;
        });
    }

    /**
     * Menghapus pelatihan (beserta keikutsertaan peserta & sertifikat tak terpakai) dan mencatat penghapusan.
     */
    public function delete(Training $training, string $reason): void
    {
        $certPaths = DB::table('employee_training')
            ->where('training_id', $training->id)
            ->whereNotNull('sertifikat')
            ->where('sertifikat', '!=', '')
            ->distinct()
            ->pluck('sertifikat')
            ->all();

        DB::transaction(function () use ($training, $reason): void {
            $this->audit('training.deleted', $training, null, ['jumlah' => $training->employees()->count()], $reason);

            $training->delete();
        });

        foreach ($certPaths as $path) {
            $this->deleteCertificateIfUnreferenced((string) $path);
        }
    }

    /**
     * Menambahkan satu atau lebih peserta ke pelatihan beserta snapshot posisi historis, sertifikat privat,
     * perhitungan ulang Man Hours, dan pencatatan audit tanpa PII.
     *
     * @param  list<string>  $employeeNiks
     * @param  array<string, mixed>  $meta
     */
    public function attachParticipants(Training $training, array $employeeNiks, ?UploadedFile $sertifikat = null, array $meta = []): int
    {
        $uniqueNiks = array_values(array_unique(array_filter(array_map('strval', $employeeNiks))));
        if ($uniqueNiks === []) {
            return 0;
        }

        $sertifikatPath = $sertifikat?->store('sertifikat', 'local');
        $histories = $this->positionResolver->preloadHistoriesForNiks($uniqueNiks);
        $employees = Employee::query()->whereIn('nik', $uniqueNiks)->get()->keyBy('nik');

        return DB::transaction(function () use ($training, $uniqueNiks, $sertifikatPath, $meta, $histories, $employees): int {
            $added = 0;

            foreach ($uniqueNiks as $nik) {
                $emp = $employees->get($nik);
                $snapshot = $this->resolveParticipantSnapshot($nik, $training->tanggal_mulai, $histories, $emp);

                $pivotData = array_filter([
                    'sertifikat' => $sertifikatPath,
                    'jabatan' => $snapshot['jabatan'],
                    'unit_kerja' => $snapshot['unit_kerja'],
                    'rm_level' => $snapshot['rm_level'],
                    'biaya_tiket' => $meta['biaya_tiket'] ?? null,
                    'biaya_pelatihan' => $meta['biaya_pelatihan'] ?? null,
                    'jumlah_hari' => $meta['jumlah_hari'] ?? null,
                    'jam_belajar_per_hari' => $meta['jam_belajar_per_hari'] ?? null,
                    'nomor_sertifikat' => $meta['nomor_sertifikat'] ?? null,
                    'tanggal_sertifikat' => $meta['tanggal_sertifikat'] ?? null,
                    'berlaku_hingga' => $meta['berlaku_hingga'] ?? null,
                ], static fn ($value) => $value !== null && $value !== '');

                $alreadyExists = $training->employees()->where('employee_nik', $nik)->exists();
                $training->employees()->syncWithoutDetaching([$nik => $pivotData]);
                if (! $alreadyExists) {
                    $added++;
                }
            }

            $training->unsetRelation('employees');
            $this->recalculateManHours($training);
            $this->syncCostsFromParticipantsIfTracked($training);

            $this->audit(
                'training.participant_added',
                $training,
                null,
                [
                    'peserta_ditambahkan' => $added,
                    'jumlah_peserta' => $training->employees()->count(),
                ],
            );

            return $added;
        });
    }

    /**
     * Memperbarui sertifikat (disimpan pada disk privat) dan atribut biaya/durasi satu peserta.
     *
     * @param  array<string, mixed>  $meta
     */
    public function updateParticipant(Training $training, Employee $employee, array $meta, ?UploadedFile $sertifikat = null): void
    {
        $existingPivot = $training->employees()->where('employee_nik', $employee->nik)->firstOrFail()->pivot;
        $oldPath = $existingPivot->sertifikat;
        $newPath = $sertifikat?->store('sertifikat', 'local');

        DB::transaction(function () use ($training, $employee, $meta, $newPath, $existingPivot): void {
            $updates = [];
            foreach (['biaya_tiket', 'biaya_pelatihan', 'jumlah_hari', 'jam_belajar_per_hari', 'nomor_sertifikat', 'tanggal_sertifikat', 'berlaku_hingga'] as $field) {
                if (array_key_exists($field, $meta)) {
                    $updates[$field] = $meta[$field] === '' ? null : $meta[$field];
                }
            }

            if ($newPath !== null) {
                $updates['sertifikat'] = $newPath;
            }

            if ($updates !== []) {
                $training->employees()->updateExistingPivot($employee->nik, $updates);
            }

            $training->unsetRelation('employees');
            $this->recalculateManHours($training);
            $resetTicket = $existingPivot->biaya_tiket !== null
                && array_key_exists('biaya_tiket', $updates)
                && $updates['biaya_tiket'] === null;
            $resetCost = $existingPivot->biaya_pelatihan !== null
                && array_key_exists('biaya_pelatihan', $updates)
                && $updates['biaya_pelatihan'] === null;
            $this->syncCostsFromParticipantsIfTracked($training, $resetTicket, $resetCost);

            $changedFields = [];
            foreach ($updates as $field => $val) {
                if ($existingPivot->{$field} != $val) {
                    $changedFields[] = $field;
                }
            }

            if ($changedFields !== []) {
                $this->audit(
                    'training.participant_updated',
                    $training,
                    null,
                    ['kolom_diubah' => implode(', ', $changedFields)],
                );
            }
        });

        if ($newPath !== null && filled($oldPath) && $oldPath !== $newPath) {
            $this->deleteCertificateIfUnreferenced((string) $oldPath);
        }
    }

    /**
     * Melepas kepesertaan satu karyawan dari pelatihan, menghitung ulang Man Hours & biaya, dan mencatat audit.
     */
    public function detachParticipant(Training $training, string $employeeNik, string $reason): void
    {
        $existing = $training->employees()->where('employee_nik', $employeeNik)->first();
        $oldCert = $existing?->pivot?->sertifikat;

        DB::transaction(function () use ($training, $employeeNik, $reason, $existing): void {
            $training->employees()->detach($employeeNik);
            $training->unsetRelation('employees');
            $this->recalculateManHours($training);
            $this->syncCostsFromParticipantsIfTracked(
                $training,
                resetTicketIfNoneTracked: $existing?->pivot?->biaya_tiket !== null,
                resetCostIfNoneTracked: $existing?->pivot?->biaya_pelatihan !== null,
            );

            $this->audit(
                'training.participant_removed',
                $training,
                null,
                ['jumlah_peserta' => $training->employees()->count()],
                $reason,
            );
        });

        if (filled($oldCert)) {
            $this->deleteCertificateIfUnreferenced((string) $oldCert);
        }
    }

    /**
     * Ringkasan pembelajaran individual karyawan (jumlah pelatihan, akumulasi JPL pribadi, sertifikat, dan kepatuhan PLDP Karpim).
     *
     * @return array{
     *     total_trainings: int,
     *     total_man_hours: int,
     *     year_man_hours: int,
     *     certificates_count: int,
     *     certificate_rate: ?int,
     *     pldp_compliance: ?array{
     *         required_tier: string,
     *         label: string,
     *         completed_year: ?int,
     *         is_compliant: bool,
     *         is_askep: bool,
     *         askep_completed_year: ?int
     *     }
     * }
     */
    public function employeeLearningSummary(Employee $employee, ?string $rmLevel = null): array
    {
        $trainings = $employee->trainings()->get([
            'trainings.id',
            'trainings.judul',
            'trainings.klasifikasi_sertifikasi',
            'trainings.rkap_sumber',
            'tanggal_mulai',
            'tanggal_akhir',
            'trainings.jumlah_hari',
            'trainings.jam_belajar_per_hari',
        ]);

        $totalManHours = 0;
        $yearManHours = 0;
        $certificatesCount = 0;
        $currentYear = now()->year;
        $completedYears = [
            'PLDP 1' => null,
            'PLDP 2' => null,
            'PLDP 3' => null,
            'Sertifikasi Askep' => null,
        ];

        foreach ($trainings as $training) {
            $days = $training->pivot?->jumlah_hari !== null
                ? (int) $training->pivot->jumlah_hari
                : ($training->effective_days ?? 0);
            $hours = $training->pivot?->jam_belajar_per_hari !== null
                ? (int) $training->pivot->jam_belajar_per_hari
                : (int) ($training->jam_belajar_per_hari ?? 0);

            $jpl = max(0, $days) * max(0, $hours);
            $totalManHours += $jpl;

            if ($training->tanggal_mulai && (int) $training->tanggal_mulai->year === $currentYear) {
                $yearManHours += $jpl;
            }

            if (filled($training->pivot?->sertifikat)) {
                $certificatesCount++;
            }

            $class = $training->klasifikasi_sertifikasi
                ?: Training::detectKlasifikasiFromTitle($training->judul, $training->rkap_sumber);
            if ($class !== null && array_key_exists($class, $completedYears) && $completedYears[$class] === null) {
                $completedYears[$class] = $training->tanggal_mulai ? (int) $training->tanggal_mulai->year : $currentYear;
            }
        }

        $totalTrainings = $trainings->count();
        $resolvedRm = $rmLevel ?? ($employee->level === Employee::LEVEL_KARPIM ? $employee->rm_level : null);
        $requiredTier = match ($resolvedRm) {
            'RM-1' => 'PLDP 1',
            'RM-2' => 'PLDP 2',
            'RM-3' => 'PLDP 3',
            default => null,
        };

        $pldpCompliance = null;
        if ($requiredTier !== null) {
            $tierLabels = [
                'PLDP 1' => 'PLDP I',
                'PLDP 2' => 'PLDP II',
                'PLDP 3' => 'PLDP III',
            ];
            $isAskep = str_contains(mb_strtolower((string) $employee->jabatan), 'asisten kepala');
            $completedYear = $completedYears[$requiredTier];
            $askepYear = $completedYears['Sertifikasi Askep'];

            $pldpCompliance = [
                'required_tier' => $requiredTier,
                'label' => $tierLabels[$requiredTier],
                'completed_year' => $completedYear,
                'is_compliant' => $completedYear !== null && (! $isAskep || $askepYear !== null),
                'is_askep' => $isAskep,
                'askep_completed_year' => $askepYear,
            ];
        }

        return [
            'total_trainings' => $totalTrainings,
            'total_man_hours' => $totalManHours,
            'year_man_hours' => $yearManHours,
            'certificates_count' => $certificatesCount,
            'certificate_rate' => $totalTrainings > 0 ? (int) round(($certificatesCount / $totalTrainings) * 100) : null,
            'pldp_compliance' => $pldpCompliance,
        ];
    }

    /**
     * Menentukan snapshot posisi historis peserta pada tanggal mulai pelatihan.
     *
     * @return array{jabatan: ?string, unit_kerja: ?string, rm_level: ?string}
     */
    public function resolveParticipantSnapshot(
        string $nik,
        CarbonInterface|string|null $tanggalMulai,
        mixed $preloadedHistories = null,
        ?Employee $fallbackEmployee = null,
    ): array {
        $histories = $preloadedHistories;
        if ($preloadedHistories instanceof Collection
            && ($preloadedHistories->has($nik) || $preloadedHistories->first() instanceof Collection)) {
            $histories = $preloadedHistories->get($nik) ?? collect();
        }

        $resolved = $this->positionResolver->resolveForAssessmentDate($nik, $tanggalMulai, $histories);

        if ($resolved['jabatan'] !== null || $fallbackEmployee === null) {
            return $resolved;
        }

        return [
            'jabatan' => filled($fallbackEmployee->jabatan) ? (string) $fallbackEmployee->jabatan : null,
            'unit_kerja' => filled($fallbackEmployee->unit_kerja) ? (string) $fallbackEmployee->unit_kerja : null,
            'rm_level' => filled($fallbackEmployee->rm_level) ? (string) $fallbackEmployee->rm_level : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalizeTrainingAttributes(array $data): array
    {
        // Kolom keterangan disimpan sebagai string kosong bila null agar kompatibel dengan schema awal.
        $data['keterangan'] ??= '';

        if (! filled($data['klasifikasi_sertifikasi'] ?? null)) {
            $detected = Training::detectKlasifikasiFromTitle($data['judul'] ?? null, $data['rkap_sumber'] ?? null);
            if ($detected !== null) {
                $data['klasifikasi_sertifikasi'] = $detected;
            }
        }

        return $data;
    }

    private function deleteCertificateIfUnreferenced(string $path): void
    {
        $stillUsed = DB::table('employee_training')->where('sertifikat', $path)->exists();
        if ($stillUsed) {
            return;
        }

        if (Storage::disk('local')->exists($path)) {
            Storage::disk('local')->delete($path);
        }

        if (Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }
    }

    /**
     * @param  list<string>  $columns
     * @return array<string, mixed>
     */
    private function snapshot(Training $training, array $columns, bool $original = false): array
    {
        $snapshot = [];

        foreach (array_diff($columns, ['jumlah_man_hours']) as $column) {
            $value = $original ? $training->getOriginal($column) : $training->getAttribute($column);
            $snapshot[$column] = $value instanceof CarbonInterface ? $value->format('Y-m-d') : $value;
        }

        return $snapshot;
    }

    /**
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     */
    private function audit(string $action, Training $training, ?array $old, ?array $new, ?string $reason = null): void
    {
        MasterAuditLog::record(auth()->user(), $action, 'training', $training->id, 'Pelatihan '.$training->judul, $old, $new, $reason);
    }
}
