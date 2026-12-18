<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Penyelarasan skema Pelatihan dengan standar Laporan Program Pelatihan & Pengembangan SDM
     * serta pelacakan biaya, durasi efektif, snapshot posisi peserta, dan metadata sertifikat.
     */
    public function up(): void
    {
        Schema::table('trainings', function (Blueprint $table) {
            $table->string('lokasi_pelatihan', 255)->nullable()->after('judul');
            $table->string('kategori_pembelajaran', 100)->nullable()->after('metode');
            $table->string('pembebanan', 20)->nullable()->after('kategori_pembelajaran');
            $table->string('rkap_sumber', 255)->nullable()->after('pembebanan');
            $table->string('kategori_program', 255)->nullable()->after('rkap_sumber');
            $table->string('klasifikasi_sertifikasi', 50)->nullable()->after('kategori_program');
            $table->unsignedSmallInteger('jumlah_hari')->nullable()->after('tanggal_akhir');
            $table->text('jadwal_detail')->nullable()->after('jumlah_hari');

            $table->string('nomor_surat', 255)->nullable()->change();
            $table->date('tanggal_surat')->nullable()->change();
            $table->text('keterangan')->nullable()->change();
            $table->unsignedBigInteger('biaya_tiket_peserta')->default(0)->change();
            $table->unsignedBigInteger('biaya_pelatihan')->default(0)->change();
            $table->unsignedBigInteger('jumlah_man_hours')->nullable()->change();

            $table->index(['tanggal_mulai', 'tanggal_akhir'], 'trainings_tanggal_range_idx');
            $table->index('pembebanan', 'trainings_pembebanan_idx');
            $table->index('bidang_pelatihan', 'trainings_bidang_idx');
            $table->index('klasifikasi_sertifikasi', 'trainings_sertifikasi_idx');
        });

        Schema::table('employee_training', function (Blueprint $table) {
            $table->string('jabatan', 255)->nullable()->after('sertifikat');
            $table->string('unit_kerja', 255)->nullable()->after('jabatan');
            $table->string('rm_level', 10)->nullable()->after('unit_kerja');
            $table->unsignedBigInteger('biaya_tiket')->nullable()->after('rm_level');
            $table->unsignedBigInteger('biaya_pelatihan')->nullable()->after('biaya_tiket');
            $table->unsignedSmallInteger('jumlah_hari')->nullable()->after('biaya_pelatihan');
            $table->unsignedTinyInteger('jam_belajar_per_hari')->nullable()->after('jumlah_hari');
            $table->string('nomor_sertifikat', 100)->nullable()->after('jam_belajar_per_hari');
            $table->date('tanggal_sertifikat')->nullable()->after('nomor_sertifikat');
            $table->date('berlaku_hingga')->nullable()->after('tanggal_sertifikat');

            $table->index(['training_id', 'employee_nik'], 'employee_training_pair_idx');
        });
    }

    public function down(): void
    {
        Schema::table('employee_training', function (Blueprint $table) {
            $table->dropIndex('employee_training_pair_idx');
            $table->dropColumn([
                'jabatan',
                'unit_kerja',
                'rm_level',
                'biaya_tiket',
                'biaya_pelatihan',
                'jumlah_hari',
                'jam_belajar_per_hari',
                'nomor_sertifikat',
                'tanggal_sertifikat',
                'berlaku_hingga',
            ]);
        });

        Schema::table('trainings', function (Blueprint $table) {
            $table->dropIndex('trainings_tanggal_range_idx');
            $table->dropIndex('trainings_pembebanan_idx');
            $table->dropIndex('trainings_bidang_idx');
            $table->dropIndex('trainings_sertifikasi_idx');

            $table->dropColumn([
                'lokasi_pelatihan',
                'kategori_pembelajaran',
                'pembebanan',
                'rkap_sumber',
                'kategori_program',
                'klasifikasi_sertifikasi',
                'jumlah_hari',
                'jadwal_detail',
            ]);
        });
    }
};
