<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tambahkan indeks komposit sekunder untuk kueri pensiun, RM Band, dan tugas rangkap.
     */
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->index(['tanggal_berhenti', 'tanggal_pensiun'], 'employees_aktif_pensiun_idx');
            $table->index(['tanggal_berhenti', 'rm_level'], 'employees_aktif_rm_level_idx');
        });

        Schema::table('job_histories', function (Blueprint $table) {
            $table->index(['is_applied', 'tmt_akhir', 'status_penugasan'], 'job_histories_concurrent_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropIndex('employees_aktif_pensiun_idx');
            $table->dropIndex('employees_aktif_rm_level_idx');
        });

        Schema::table('job_histories', function (Blueprint $table) {
            $table->dropIndex('job_histories_concurrent_idx');
        });
    }
};
