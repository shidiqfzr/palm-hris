<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Bekukan tanggal pensiun pada salinan anggota periode MPP agar perubahan atau penghapusan
     * data karyawan tidak menghilangkan tanggal pensiun pada periode tertutup.
     */
    public function up(): void
    {
        Schema::table('mpp_period_members', function (Blueprint $table) {
            $table->date('tanggal_pensiun')->nullable()->after('tanggal_penempatan');
        });
    }

    public function down(): void
    {
        Schema::table('mpp_period_members', function (Blueprint $table) {
            $table->dropColumn('tanggal_pensiun');
        });
    }
};
