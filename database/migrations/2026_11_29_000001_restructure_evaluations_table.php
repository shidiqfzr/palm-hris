<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Restructure evaluations to annual performance & 9-box records (DOMAIN.md §2.3).
     * Assessment fields move to employee_assessments; weighted 4-criteria columns are retired.
     */
    public function up(): void
    {
        Schema::table('evaluations', function (Blueprint $table) {
            $table->dropColumn([
                'nilai_kepemimpinan',
                'nilai_perilaku_budaya',
                'nilai_pengalaman_teknis',
                'nilai_kematangan_pribadi',
                'nilai_tertimbang',
                'lembaga_asesmen',
                'tanggal_pelaksanaan_asesmen',
                'hasil_skor_asesmen',
                'kategori_asesmen',
                'keterangan_asesmen',
                'expired_asesmen',
            ]);
        });

        Schema::table('evaluations', function (Blueprint $table) {
            $table->unsignedSmallInteger('tahun')->default(2025)->after('employee_nik');
            $table->string('sistem_kinerja', 20)->default('SMKBK')->after('tahun');
            $table->decimal('skor_smkbk_9box', 6, 2)->nullable()->change();
            $table->string('performance_rating', 50)->nullable()->after('skor_smkbk_9box');

            $table->unique(['employee_nik', 'tahun']);
            $table->index('tahun');
        });
    }

    public function down(): void
    {
        Schema::table('evaluations', function (Blueprint $table) {
            $table->dropUnique(['employee_nik', 'tahun']);
            $table->dropIndex(['tahun']);
            $table->dropColumn(['tahun', 'sistem_kinerja', 'performance_rating']);
            $table->decimal('skor_smkbk_9box', 5, 2)->nullable()->change();
        });

        Schema::table('evaluations', function (Blueprint $table) {
            $table->decimal('nilai_kepemimpinan', 5, 2)->nullable();
            $table->decimal('nilai_perilaku_budaya', 5, 2)->nullable();
            $table->decimal('nilai_pengalaman_teknis', 5, 2)->nullable();
            $table->decimal('nilai_kematangan_pribadi', 5, 2)->nullable();
            $table->decimal('nilai_tertimbang', 5, 2)->nullable();
            $table->string('lembaga_asesmen')->nullable();
            $table->date('tanggal_pelaksanaan_asesmen')->nullable();
            $table->decimal('hasil_skor_asesmen', 5, 2)->nullable();
            $table->string('kategori_asesmen')->nullable();
            $table->string('keterangan_asesmen')->nullable();
            $table->date('expired_asesmen')->nullable();
        });
    }
};
