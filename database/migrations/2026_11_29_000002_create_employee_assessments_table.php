<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Separate periodic competency assessment history from annual performance evaluations (DOMAIN.md §2.3).
     */
    public function up(): void
    {
        Schema::create('employee_assessments', function (Blueprint $table) {
            $table->id();
            $table->string('employee_nik', 8);
            $table->foreign('employee_nik')->references('nik')->on('employees')->onDelete('cascade');

            $table->date('tanggal_pelaksanaan')->nullable();
            $table->date('expired_at')->nullable();
            $table->decimal('skor', 5, 2)->nullable();
            $table->string('kategori_hasil', 100)->nullable();
            $table->string('keterangan_kompetensi', 100)->nullable();
            $table->string('lembaga_asesmen', 255)->nullable();
            $table->text('keterangan')->nullable();

            $table->timestamps();

            $table->index(['employee_nik', 'tanggal_pelaksanaan']);
            $table->index('expired_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_assessments');
    }
};
