<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->index(['tanggal_berhenti', 'level'], 'employees_aktif_level_idx');
            $table->index(['tanggal_berhenti', 'tanggal_mbt'], 'employees_aktif_mbt_idx');
            $table->index(['tanggal_berhenti', 'tanggal_berakhir_sanksi'], 'employees_aktif_sanksi_idx');
            $table->index(['tanggal_berhenti', 'unit_kerja'], 'employees_aktif_unit_idx');
        });

        Schema::table('job_histories', function (Blueprint $table) {
            $table->index(['deleted_at', 'tmt_akhir', 'jabatan'], 'job_histories_departure_idx');
            $table->index(['is_applied', 'tmt_akhir'], 'job_histories_applied_akhir_idx');
            $table->index(['employee_nik', 'tmt_akhir'], 'job_histories_nik_akhir_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropIndex('employees_aktif_level_idx');
            $table->dropIndex('employees_aktif_mbt_idx');
            $table->dropIndex('employees_aktif_sanksi_idx');
            $table->dropIndex('employees_aktif_unit_idx');
        });

        Schema::table('job_histories', function (Blueprint $table) {
            $table->dropIndex('job_histories_departure_idx');
            $table->dropIndex('job_histories_applied_akhir_idx');
            $table->dropIndex('job_histories_nik_akhir_idx');
        });
    }
};
