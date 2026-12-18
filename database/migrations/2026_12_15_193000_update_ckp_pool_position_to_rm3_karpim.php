<?php

use App\Models\Employee;
use App\Models\Position;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Aligns CKP (Calon Karyawan Pimpinan) transitional pool positions and any active
     * incumbents from RM-4/Karpel to RM-3/Karpim (DOMAIN.md §3.6).
     */
    public function up(): void
    {
        $ckpNames = Position::where('is_ckp', true)->pluck('nama')->all();
        if ($ckpNames === []) {
            return;
        }

        DB::transaction(function () use ($ckpNames): void {
            Position::where('is_ckp', true)->update([
                'level' => Employee::LEVEL_KARPIM,
                'rm_level' => 'RM-3',
            ]);

            Employee::whereIn('jabatan', $ckpNames)->update([
                'level' => Employee::LEVEL_KARPIM,
                'rm_level' => 'RM-3',
            ]);
        });

        Cache::forget(Position::CACHE_KEY);
    }

    public function down(): void
    {
        // Intentional no-op.
    }
};
