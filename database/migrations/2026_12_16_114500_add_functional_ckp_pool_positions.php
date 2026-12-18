<?php

use App\Models\Employee;
use App\Models\Position;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Seeds functional CKP (Calon Karyawan Pimpinan) transitional pool positions
     * used in operational units (RM-3, Karpim, kuota = 0) on existing databases.
     */
    public function up(): void
    {
        if (! Position::where('is_overflow', true)->exists()) {
            return;
        }

        DB::transaction(function (): void {
            foreach (Position::STANDARD_POOL_POSITIONS as $spec) {
                if (empty($spec['is_ckp'])) {
                    continue;
                }

                Position::firstOrCreate(
                    ['nama' => $spec['nama']],
                    [
                        'bidang' => 'UMU',
                        'level' => $spec['level'] ?? Employee::LEVEL_KARPIM,
                        'rm_level' => $spec['rm_level'],
                        'is_active' => true,
                        'is_overflow' => $spec['is_overflow'],
                        'is_diperban' => $spec['is_diperban'],
                        'is_ckp' => true,
                    ]
                );
            }
        });

        Cache::forget(Position::CACHE_KEY);
    }

    public function down(): void
    {
        // Intentional no-op.
    }
};
