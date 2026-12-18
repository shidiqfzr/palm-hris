<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Buat tabel riwayat pendidikan formal karyawan (`employee_educations`) dan backfill data yang ada.
     */
    public function up(): void
    {
        if (! Schema::hasTable('employee_educations')) {
            Schema::create('employee_educations', function (Blueprint $table) {
                $table->id();
                $table->string('employee_nik', 8);
                $table->string('jenjang', 50);
                $table->string('institusi', 255)->nullable();
                $table->string('jurusan', 255)->nullable();
                $table->unsignedSmallInteger('tahun_lulus')->nullable();
                $table->string('gelar', 50)->nullable();
                $table->string('nomor_ijazah', 100)->nullable();
                $table->timestamps();

                $table->foreign('employee_nik')
                    ->references('nik')
                    ->on('employees')
                    ->cascadeOnUpdate()
                    ->cascadeOnDelete();

                $table->index(['employee_nik', 'jenjang']);
            });
        }

        // Backfill data pendidikan formal eksisting dari kolom proyeksi tabel `employees`.
        $now = now();
        $hasJurusan = Schema::hasColumn('employees', 'jurusan');

        $columns = ['nik', 'pendidikan_terakhir', 'sekolah'];
        if ($hasJurusan) {
            $columns[] = 'jurusan';
        }

        DB::table('employees')
            ->whereNotNull('pendidikan_terakhir')
            ->where('pendidikan_terakhir', '!=', '')
            ->orderBy('nik')
            ->select($columns)
            ->chunk(500, function ($rows) use ($now, $hasJurusan): void {
                $payload = [];

                foreach ($rows as $row) {
                    $jenjang = trim((string) $row->pendidikan_terakhir);
                    if ($jenjang === '') {
                        continue;
                    }

                    $exists = DB::table('employee_educations')
                        ->where('employee_nik', $row->nik)
                        ->where('jenjang', $jenjang)
                        ->exists();

                    if ($exists) {
                        continue;
                    }

                    $institusi = $row->sekolah !== null ? trim((string) $row->sekolah) : null;
                    $jurusan = ($hasJurusan && $row->jurusan !== null) ? trim((string) $row->jurusan) : null;

                    $payload[] = [
                        'employee_nik' => $row->nik,
                        'jenjang' => $jenjang,
                        'institusi' => $institusi !== '' ? $institusi : null,
                        'jurusan' => $jurusan !== '' ? $jurusan : null,
                        'tahun_lulus' => null,
                        'gelar' => null,
                        'nomor_ijazah' => null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                if ($payload !== []) {
                    DB::table('employee_educations')->insert($payload);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_educations');
    }
};
