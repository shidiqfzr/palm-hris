<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add point-in-time organizational position snapshot columns to evaluations and employee_assessments
     * so historical appraisals and assessments align with Riwayat Karir (job_histories) (DOMAIN.md §2.3).
     */
    public function up(): void
    {
        Schema::table('evaluations', function (Blueprint $table): void {
            $table->string('jabatan')->nullable()->after('bidang_tugas');
            $table->string('unit_kerja')->nullable()->after('jabatan');
            $table->string('rm_level', 10)->nullable()->after('unit_kerja');
        });

        Schema::table('employee_assessments', function (Blueprint $table): void {
            $table->string('jabatan')->nullable()->after('expired_at');
            $table->string('unit_kerja')->nullable()->after('jabatan');
            $table->string('rm_level', 10)->nullable()->after('unit_kerja');
        });
    }

    public function down(): void
    {
        Schema::table('evaluations', function (Blueprint $table): void {
            $table->dropColumn(['jabatan', 'unit_kerja', 'rm_level']);
        });

        Schema::table('employee_assessments', function (Blueprint $table): void {
            $table->dropColumn(['jabatan', 'unit_kerja', 'rm_level']);
        });
    }
};
