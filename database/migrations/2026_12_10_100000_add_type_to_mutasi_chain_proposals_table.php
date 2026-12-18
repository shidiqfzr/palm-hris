<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bedakan usulan Mutasi Tunggal & Swap ('single') dari Mutasi Berantai ('chain') pada antrean Usulan Mutasi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mutasi_chain_proposals', function (Blueprint $table) {
            $table->string('type', 20)->default('chain')->after('id')->index();
        });
    }

    public function down(): void
    {
        Schema::table('mutasi_chain_proposals', function (Blueprint $table) {
            $table->dropIndex(['type']);
            $table->dropColumn('type');
        });
    }
};
