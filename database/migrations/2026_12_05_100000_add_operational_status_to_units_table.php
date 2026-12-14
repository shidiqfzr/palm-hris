<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('units', function (Blueprint $table): void {
            $table->string('operational_status', 30)->default('aktif')->after('is_active');
        });

        DB::table('units')
            ->where('is_active', false)
            ->update(['operational_status' => 'non_operasional']);
    }

    public function down(): void
    {
        Schema::table('units', function (Blueprint $table): void {
            $table->dropColumn('operational_status');
        });
    }
};
