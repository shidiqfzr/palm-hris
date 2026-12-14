<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Monthly Bezetting recap snapshots: one period header per year/month with aggregate summary JSON,
     * plus minimal organizational rows. employee_nik intentionally avoids a foreign key so historical
     * archives remain intact if an employee master record is archived or removed (SECURITY.md §5.6c).
     */
    public function up(): void
    {
        Schema::create('bezetting_periods', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->string('status', 10)->default('draft')->comment('draft, closed');
            $table->unsignedSmallInteger('revision')->default(1);
            $table->json('summary');
            $table->timestamp('captured_at');
            $table->foreignId('captured_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('close_note')->nullable();
            $table->timestamps();

            $table->unique(['year', 'month']);
        });

        Schema::create('bezetting_period_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bezetting_period_id')->constrained('bezetting_periods')->cascadeOnDelete();
            $table->string('employee_nik', 8);
            $table->string('jabatan');
            $table->string('unit_kerja');
            $table->string('wilayah')->nullable();
            $table->string('level', 20)->nullable();
            $table->string('rm_level', 10)->nullable();
            $table->string('bidang', 5)->nullable();
            $table->string('golongan', 20)->nullable();
            $table->unsignedTinyInteger('job_grade')->nullable();
            $table->string('status_penugasan', 50)->nullable();
            $table->text('tugas_rangkap')->nullable();
            $table->date('tanggal_dalam_jabatan')->nullable();
            $table->date('tmt_unit_kerja')->nullable();
            $table->date('tanggal_mbt')->nullable();
            $table->date('tanggal_pensiun')->nullable();
            $table->string('status_kepegawaian', 20)->default('Aktif');
            $table->boolean('is_overflow')->default(false);
            $table->boolean('is_sanction')->default(false);

            $table->unique(['bezetting_period_id', 'employee_nik']);
            $table->index(['bezetting_period_id', 'level']);
            $table->index(['bezetting_period_id', 'unit_kerja']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bezetting_period_rows');
        Schema::dropIfExists('bezetting_periods');
    }
};
