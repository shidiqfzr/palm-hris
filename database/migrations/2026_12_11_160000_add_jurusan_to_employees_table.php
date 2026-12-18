<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tambahkan kolom jurusan (Jurusan / Program Studi) setelah kolom sekolah.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('employees', 'jurusan')) {
            Schema::table('employees', function (Blueprint $table) {
                $table->string('jurusan')->nullable()->after('sekolah');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('employees', 'jurusan')) {
            Schema::table('employees', function (Blueprint $table) {
                $table->dropColumn('jurusan');
            });
        }
    }
};
