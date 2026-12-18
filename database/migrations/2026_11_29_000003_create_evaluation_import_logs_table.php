<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('evaluation_import_logs', function (Blueprint $table) {
            $table->id();
            $table->uuid('token')->unique();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('user_name');
            $table->string('file_name');
            $table->string('file_sha256', 64);
            $table->string('format_detected', 40)->default('template_baku');
            $table->string('status', 30)->default('completed');
            $table->unsignedInteger('evaluations_created')->default(0);
            $table->unsignedInteger('evaluations_updated')->default(0);
            $table->unsignedInteger('assessments_created')->default(0);
            $table->unsignedInteger('assessments_updated')->default(0);
            $table->unsignedInteger('unchanged_count')->default(0);
            $table->unsignedInteger('skipped_count')->default(0);
            $table->unsignedInteger('normalizations_count')->default(0);
            $table->timestamp('committed_at')->nullable();
            $table->timestamp('rolled_back_at')->nullable();
            $table->foreignId('rolled_back_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('rolled_back_by_name')->nullable();
            $table->string('rollback_reason', 500)->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('evaluation_import_logs');
    }
};
