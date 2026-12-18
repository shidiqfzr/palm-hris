<?php

use App\Models\Position;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const LEGACY_POOL_NAMES = [
        'Advisor RM-1',
        'Advisor RM-2',
        'Advisor RM-3',
        'Karyawan Diperbantukan RM-1',
        'Karyawan Diperbantukan RM-2',
        'Karyawan Diperbantukan RM-3',
        'Staf Pimpinan Diperbantukan',
    ];

    /**
     * Menyelaraskan katalog Jabatan Penampungan pada basis data yang sudah berjalan tanpa mengganggu
     * instalasi baru atau uji otomatis yang memulai dari basis data kosong.
     */
    public function up(): void
    {
        if (! Position::whereIn('nama', self::LEGACY_POOL_NAMES)->exists()) {
            return;
        }

        DB::transaction(function (): void {
            foreach (Position::STANDARD_POOL_POSITIONS as $spec) {
                Position::firstOrCreate(
                    ['nama' => $spec['nama']],
                    [
                        'bidang' => 'UMU',
                        'level' => 'Karpim',
                        'rm_level' => $spec['rm_level'],
                        'is_active' => true,
                        'is_overflow' => $spec['is_overflow'],
                        'is_diperban' => $spec['is_diperban'],
                    ]
                );
            }

            foreach (self::LEGACY_POOL_NAMES as $legacyName) {
                $position = Position::where('nama', $legacyName)->first();
                if ($position === null) {
                    continue;
                }

                $referenced = DB::table('position_unit')->where('position_id', $position->id)->exists()
                    || DB::table('employees')->where('jabatan', $position->nama)->exists()
                    || DB::table('job_histories')->where('jabatan', $position->nama)->exists();

                if ($referenced) {
                    $position->update(['is_active' => false]);
                } else {
                    $position->delete();
                }
            }
        });
    }

    /**
     * Tidak mengembalikan nama generik lama; penyesuaian lanjutan dilakukan lewat master jabatan.
     */
    public function down(): void
    {
        // Intentional no-op.
    }
};
