<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('evaluation_import_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_log_id')->constrained('evaluation_import_logs')->cascadeOnDelete();
            $table->string('record_type', 20);
            $table->unsignedBigInteger('record_id');
            $table->string('employee_nik', 8);
            $table->string('action', 10);
            $table->text('before_snapshot')->nullable();
            $table->timestamps();

            $table->index(['import_log_id', 'record_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('evaluation_import_changes');
    }
};
