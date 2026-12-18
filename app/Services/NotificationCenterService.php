<?php

namespace App\Services;

use App\Models\BezettingBackfillRun;
use App\Models\Employee;
use App\Models\EmployeeImportLog;
use App\Models\MutasiChainProposal;
use App\Models\StructureDecree;
use App\Models\User;
use App\Support\HrisPermission;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;

/**
 * Pusat Pemberitahuan: daftar pekerjaan SDM yang menunggu tindak lanjut, dihitung langsung dari data
 * (bukan peristiwa tersimpan), sehingga angkanya selalu sama dengan layar tujuannya dan tidak perlu status "dibaca".
 * Setiap butir hanya muncul bila jumlahnya > 0 dan pengguna berwenang menindaklanjutinya (SECURITY.md §3).
 */
class NotificationCenterService
{
    /**
     * @return list<array{key: string, title: string, detail: string, count: int, icon: string, url: string}>
     */
    public function itemsFor(User $user): array
    {
        if (app()->runningUnitTests()) {
            return $this->computeItemsFor($user);
        }

        return Cache::remember(
            self::userItemsCacheKey($user),
            45,
            fn (): array => $this->computeItemsFor($user),
        );
    }

    /**
     * @return list<array{key: string, title: string, detail: string, count: int, icon: string, url: string}>
     */
    private function computeItemsFor(User $user): array
    {
        $items = [];

        $pendingImports = EmployeeImportLog::query()->where('status', EmployeeImportLog::STATUS_PENDING)->count();
        if ($pendingImports > 0) {
            $items[] = [
                'key' => 'import',
                'title' => 'Impor Data Karyawan Menunggu Persetujuan',
                'detail' => $pendingImports.' berkas impor belum diputuskan.',
                'count' => $pendingImports,
                'icon' => 'fas fa-file-import',
                'url' => route('admin.employees.import.batches.index', ['status' => 'pending']),
            ];
        }

        if (Gate::forUser($user)->allows(HrisPermission::KARYAWAN_IMPORT)) {
            $pendingBezetting = BezettingBackfillRun::query()
                ->where('status', BezettingBackfillRun::STATUS_PENDING)
                ->where(fn ($q) => $q->whereNull('maker_id')->orWhere('maker_id', '!=', $user->id))
                ->orderBy('id')
                ->get(['id']);
            if ($pendingBezetting->isNotEmpty()) {
                $items[] = [
                    'key' => 'rekonstruksi-bezetting',
                    'title' => 'Rekonstruksi Riwayat Karir Menunggu Persetujuan',
                    'detail' => $pendingBezetting->count().' proses rekonstruksi Bezetting menunggu persetujuan Anda.',
                    'count' => $pendingBezetting->count(),
                    'icon' => 'fas fa-timeline',
                    'url' => $pendingBezetting->count() === 1 ? route('admin.employees.bezetting.show', $pendingBezetting->first()) : route('admin.employees.bezetting.index'),
                ];
            }
        }

        if (Gate::forUser($user)->allows(HrisPermission::MUTASI_APPROVE)) {
            $pendingByType = MutasiChainProposal::query()
                ->where('status', MutasiChainProposal::STATUS_PENDING)
                ->selectRaw('type, count(*) as total')
                ->groupBy('type')
                ->pluck('total', 'type');
            $pendingProposals = (int) $pendingByType->sum();
            if ($pendingProposals > 0) {
                $single = (int) ($pendingByType[MutasiChainProposal::TYPE_SINGLE] ?? 0);
                $chain = (int) ($pendingByType[MutasiChainProposal::TYPE_CHAIN] ?? 0);

                $items[] = [
                    'key' => 'usulan',
                    'title' => 'Usulan Mutasi Menunggu Persetujuan',
                    'detail' => match (true) {
                        $single > 0 && $chain > 0 => "{$pendingProposals} usulan ({$single} tunggal, {$chain} berantai) menunggu keputusan Anda.",
                        $single > 0 => "{$single} usulan mutasi tunggal menunggu keputusan Anda.",
                        default => "{$chain} usulan mutasi berantai menunggu keputusan Anda.",
                    },
                    'count' => $pendingProposals,
                    'icon' => 'fas fa-file-signature',
                    'url' => route('admin.mutasi.index', ['tab' => 'usulan']),
                ];
            }
        }

        if (Gate::forUser($user)->allows(HrisPermission::STRUKTUR_APPROVE)) {
            $submitted = StructureDecree::query()->where('status', StructureDecree::STATUS_SUBMITTED)->orderBy('id')->get(['id']);
            if ($submitted->isNotEmpty()) {
                $items[] = [
                    'key' => 'sk-struktur',
                    'title' => 'SK Struktur Organisasi Menunggu Persetujuan',
                    'detail' => $submitted->count().' SK struktur organisasi menunggu keputusan Anda.',
                    'count' => $submitted->count(),
                    'icon' => 'fas fa-file-signature',
                    'url' => $submitted->count() === 1 ? route('admin.master.sk.show', $submitted->first()) : route('admin.master.sk.index'),
                ];
            }
        }

        if (Gate::forUser($user)->allows(HrisPermission::STRUKTUR_PREPARE)) {
            $attention = StructureDecree::query()->whereIn('status', [StructureDecree::STATUS_STALE, StructureDecree::STATUS_FAILED])->orderBy('id')->get(['id']);
            if ($attention->isNotEmpty()) {
                $items[] = [
                    'key' => 'sk-struktur-tindakan',
                    'title' => 'SK Struktur Organisasi Perlu Tindakan',
                    'detail' => $attention->count().' SK struktur organisasi perlu ditinjau ulang atau diterapkan ulang.',
                    'count' => $attention->count(),
                    'icon' => 'fas fa-triangle-exclamation',
                    'url' => $attention->count() === 1 ? route('admin.master.sk.show', $attention->first()) : route('admin.master.sk.index'),
                ];
            }
        }

        $approachingPension = $this->approachingPensionCount();
        if ($approachingPension > 0) {
            $items[] = [
                'key' => 'menjelang-pensiun',
                'title' => 'Karyawan Menjelang Pensiun',
                'detail' => $approachingPension.' karyawan memasuki batas usia pensiun dalam '.KepegawaianPolicy::PENSIUN_PERINGATAN_BULAN.' bulan ke depan.',
                'count' => $approachingPension,
                'icon' => 'fas fa-hourglass-half',
                'url' => route('admin.employees.index', ['status_kepegawaian' => 'menjelang_pensiun']),
            ];
        }

        return $items;
    }

    /** Total badge value: the number of items needing action, not the sum of their rows. */
    public function totalFor(User $user): int
    {
        return count($this->itemsFor($user));
    }

    public static function forgetForUser(User $user): void
    {
        Cache::forget(self::userItemsCacheKey($user));
    }

    private static function userItemsCacheKey(User $user): string
    {
        return "hris_notification_center_items:{$user->id}:{$user->role}";
    }

    public static function forgetPensionCountCache(): void
    {
        Cache::forget(self::pensionCountCacheKey());
    }

    private static function pensionCountCacheKey(): string
    {
        return 'hris_approaching_pension_count:'.today()->toDateString();
    }

    private function approachingPensionCount(): int
    {
        return (int) Cache::remember(
            self::pensionCountCacheKey(),
            900,
            static fn (): int => Employee::menjelangPensiun()->count(),
        );
    }
}
