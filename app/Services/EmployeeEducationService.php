<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\EmployeeEducation;
use App\Models\MasterAuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Layanan domain riwayat pendidikan formal karyawan beserta sinkronisasi proyeksi pendidikan tertinggi.
 */
class EmployeeEducationService
{
    /** Penjaga re-entransi agar sinkronisasi proyeksi ke `employees` tidak memicu observer balik. */
    public static bool $syncingProjection = false;

    /**
     * Daftar riwayat pendidikan karyawan terurut dari jenjang tertinggi, tahun lulus terbaru, lalu ID terbesar.
     *
     * @return Collection<int, EmployeeEducation>
     */
    public function listForEmployee(Employee $employee): Collection
    {
        $items = $employee->educations()->get()->all();

        usort($items, function (EmployeeEducation $a, EmployeeEducation $b): int {
            $rankDiff = EmployeeEducation::levelRank($b->jenjang) <=> EmployeeEducation::levelRank($a->jenjang);
            if ($rankDiff !== 0) {
                return $rankDiff;
            }

            $yearDiff = ($b->tahun_lulus ?? -1) <=> ($a->tahun_lulus ?? -1);
            if ($yearDiff !== 0) {
                return $yearDiff;
            }

            return $b->id <=> $a->id;
        });

        return new Collection($items);
    }

    public function highestForEmployee(Employee $employee): ?EmployeeEducation
    {
        return $this->listForEmployee($employee)->first();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Employee $employee, array $data, ?User $actor = null): EmployeeEducation
    {
        return DB::transaction(function () use ($employee, $data, $actor): EmployeeEducation {
            $payload = $this->normalizePayload($data);
            $payload['employee_nik'] = $employee->nik;

            $education = EmployeeEducation::create($payload);
            $this->syncProjection($employee);

            MasterAuditLog::record(
                $actor,
                'education.created',
                'employee_education',
                $education->id,
                $this->auditLabel($employee, $education),
                null,
                $this->auditSnapshot($education),
            );

            return $education;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(EmployeeEducation $education, array $data, ?User $actor = null): EmployeeEducation
    {
        return DB::transaction(function () use ($education, $data, $actor): EmployeeEducation {
            $oldSnapshot = $this->auditSnapshot($education);
            $payload = $this->normalizePayload($data);

            $education->update($payload);
            $employee = $education->employee()->firstOrFail();
            $this->syncProjection($employee);

            MasterAuditLog::record(
                $actor,
                'education.updated',
                'employee_education',
                $education->id,
                $this->auditLabel($employee, $education),
                $oldSnapshot,
                $this->auditSnapshot($education->fresh()),
            );

            return $education->fresh();
        });
    }

    public function delete(EmployeeEducation $education, ?User $actor = null): void
    {
        DB::transaction(function () use ($education, $actor): void {
            $oldSnapshot = $this->auditSnapshot($education);
            $educationId = $education->id;
            $employee = $education->employee()->firstOrFail();
            $label = $this->auditLabel($employee, $education);

            $education->delete();
            $this->syncProjection($employee);

            MasterAuditLog::record(
                $actor,
                'education.deleted',
                'employee_education',
                $educationId,
                $label,
                $oldSnapshot,
                null,
            );
        });
    }

    /**
     * Sinkronkan kolom proyeksi `pendidikan_terakhir`, `sekolah`, dan `jurusan` pada `employees`
     * dari riwayat pendidikan tertinggi saat ini.
     */
    public function syncProjection(Employee $employee): void
    {
        $highest = $this->highestForEmployee($employee);

        $employee->forceFill([
            'pendidikan_terakhir' => $highest?->jenjang,
            'sekolah' => $highest?->institusi,
            'jurusan' => $highest?->jurusan,
        ]);

        try {
            self::$syncingProjection = true;
            $employee->saveQuietly();
        } finally {
            self::$syncingProjection = false;
        }
    }

    /**
     * Upsert non-destruktif dari kolom datar `employees` (pembuatan/pembaruan induk atau impor Excel)
     * tanpa menghapus riwayat jenjang pendidikan lainnya.
     */
    public function syncFromEmployee(Employee $employee): void
    {
        $jenjang = $this->cleanText($employee->pendidikan_terakhir);
        if ($jenjang === null) {
            return;
        }

        $institusi = $this->cleanText($employee->sekolah);
        $jurusan = $this->cleanText($employee->jurusan);

        $existing = $employee->educations()
            ->where('jenjang', $jenjang)
            ->orderByDesc('tahun_lulus')
            ->orderByDesc('id')
            ->first();

        if ($existing !== null) {
            $updates = [];
            if ($institusi !== null) {
                $updates['institusi'] = $institusi;
            }
            if ($jurusan !== null) {
                $updates['jurusan'] = $jurusan;
            }
            if ($updates !== []) {
                $existing->update($updates);
            }

            return;
        }

        EmployeeEducation::create([
            'employee_nik' => $employee->nik,
            'jenjang' => $jenjang,
            'institusi' => $institusi,
            'jurusan' => $jurusan,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalizePayload(array $data): array
    {
        return [
            'jenjang' => $this->cleanText($data['jenjang'] ?? null),
            'institusi' => $this->cleanText($data['institusi'] ?? null),
            'jurusan' => $this->cleanText($data['jurusan'] ?? null),
            'tahun_lulus' => isset($data['tahun_lulus']) && $data['tahun_lulus'] !== '' ? (int) $data['tahun_lulus'] : null,
            'gelar' => $this->cleanText($data['gelar'] ?? null),
            'nomor_ijazah' => $this->cleanText($data['nomor_ijazah'] ?? null),
        ];
    }

    private function cleanText(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function auditLabel(Employee $employee, EmployeeEducation $education): string
    {
        return "{$employee->nama} ({$employee->nik}) — {$education->jenjang}";
    }

    /**
     * @return array<string, mixed>
     */
    private function auditSnapshot(EmployeeEducation $education): array
    {
        return [
            'jenjang' => $education->jenjang,
            'institusi' => $education->institusi,
            'jurusan' => $education->jurusan,
            'tahun_lulus' => $education->tahun_lulus,
            'gelar' => $education->gelar,
            'nomor_ijazah' => $education->nomor_ijazah,
        ];
    }
}
