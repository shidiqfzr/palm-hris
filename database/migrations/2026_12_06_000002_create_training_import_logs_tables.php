<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Jejak batch impor Pelatihan dan snapshot sebelum impor (terenkripsi) untuk pembatalan 7 hari (UU PDP).
     */
    public function up(): void
    {
        Schema::create('training_import_logs', function (Blueprint $table) {
            $table->id();
            $table->uuid('token')->unique();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('user_name');
            $table->string('file_name');
            $table->string('file_sha256', 64);
            $table->string('format_detected', 40);
            $table->string('status', 20)->default('completed');
            $table->unsignedInteger('trainings_created')->default(0);
            $table->unsignedInteger('trainings_updated')->default(0);
            $table->unsignedInteger('participants_created')->default(0);
            $table->unsignedInteger('participants_updated')->default(0);
            $table->unsignedInteger('unchanged_count')->default(0);
            $table->unsignedInteger('skipped_count')->default(0);
            $table->unsignedInteger('normalizations_count')->default(0);
            $table->timestamp('committed_at')->nullable();
            $table->timestamp('rolled_back_at')->nullable();
            $table->foreignId('rolled_back_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('rolled_back_by_name')->nullable();
            $table->text('rollback_reason')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at'], 'training_import_logs_status_created_idx');
        });

        Schema::create('training_import_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_log_id')->constrained('training_import_logs')->cascadeOnDelete();
            $table->string('entity_type', 20);
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->unsignedBigInteger('training_id')->nullable();
            $table->string('employee_nik', 8)->nullable();
            $table->string('action', 16);
            $table->text('before_payload')->nullable();
            $table->string('after_fingerprint', 64)->nullable();
            $table->timestamps();

            $table->index(['import_log_id', 'entity_type'], 'training_import_changes_log_type_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('training_import_changes');
        Schema::dropIfExists('training_import_logs');
    }
};
