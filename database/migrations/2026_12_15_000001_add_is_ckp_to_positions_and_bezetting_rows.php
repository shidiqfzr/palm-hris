<?php

use App\Models\Employee;
use App\Models\Position;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Adds `is_ckp` flag to `positions` and `bezetting_period_rows` for tracking
     * Calon Karyawan Pimpinan (CKP) transitional pool positions, and seeds the
     * standard CKP pool position on existing databases.
     */
    public function up(): void
    {
        Schema::table('positions', function (Blueprint $table): void {
            $table->boolean('is_ckp')->default(false)->after('is_diperban');
        });

        Schema::table('bezetting_period_rows', function (Blueprint $table): void {
            $table->boolean('is_ckp')->default(false)->after('is_sanction');
        });

        if (! Position::where('is_overflow', true)->exists()) {
            return;
        }

        DB::transaction(function (): void {
            Position::firstOrCreate(
                ['nama' => 'Calon Karyawan Pimpinan (CKP)'],
                [
                    'bidang' => 'UMU',
                    'level' => Employee::LEVEL_KARPEL,
                    'rm_level' => 'RM-4',
                    'is_active' => true,
                    'is_overflow' => true,
                    'is_diperban' => false,
                    'is_ckp' => true,
                ]
            );
        });
    }

    public function down(): void
    {
        Schema::table('bezetting_period_rows', function (Blueprint $table): void {
            $table->dropColumn('is_ckp');
        });

        Schema::table('positions', function (Blueprint $table): void {
            $table->dropColumn('is_ckp');
        });
    }
};
