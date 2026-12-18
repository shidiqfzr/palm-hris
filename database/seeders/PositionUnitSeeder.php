<?php

namespace Database\Seeders;

use App\Models\Position;
use App\Models\StructureDecree;
use App\Models\Unit;
use App\Models\UnitAlias;
use App\Services\Structure\StructureReader;
use Illuminate\Database\Seeder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class PositionUnitSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::transaction(fn () => $this->seedFormasi());
    }

    private function seedFormasi(): void
    {
        $jsonPath = database_path('data/master_formasi.json');

        if (! file_exists($jsonPath)) {
            $this->command->error('File data master formasi tidak ditemukan di database/data/master_formasi.json');

            return;
        }

        $this->command->info('Membaca file JSON master formasi...');
        $data = json_decode(file_get_contents($jsonPath), true);

        if (! is_array($data)) {
            $this->command->error('Format JSON tidak valid.');

            return;
        }

        $positionUnitMap = [];
        $insertedCount = 0;

        $this->command->info('Memproses baris formasi Karpim...');

        foreach ($data as $unitData) {
            // Buat atau update Unit
            $unit = Unit::firstOrCreate(
                ['nama' => $unitData['nama']],
                [
                    'kode' => $unitData['kode'],
                    'wilayah' => $unitData['wilayah'],
                    'is_active' => $unitData['is_active'],
                    'urutan' => $unitData['urutan'],
                ]
            );
            // Seed ulang menyelaraskan atribut master; status aktif yang diatur admin tidak diubah.
            $unit->fill(Arr::only($unitData, ['kode', 'wilayah', 'urutan']))->save();

            foreach ($unitData['aliases'] ?? [] as $alias) {
                UnitAlias::remember($unit, $alias, 'baseline');
            }

            if (! empty($unitData['positions'])) {
                foreach ($unitData['positions'] as $posData) {
                    $isOverflow = str_contains($posData['nama'], 'Advisor') || str_contains($posData['nama'], 'Diperbantukan');
                    $isDiperban = str_contains($posData['nama'], 'Diperbantukan');

                    // Bidang melekat pada kursi (position_unit), bukan pada nama jabatan.
                    $position = Position::firstOrCreate(
                        ['nama' => $posData['nama']],
                        [
                            'level' => $posData['level'],
                            'rm_level' => $posData['rm_level'],
                            'is_active' => true,
                            'is_overflow' => $isOverflow,
                            'is_diperban' => $isDiperban,
                        ]
                    );
                    $position->fill(Arr::only($posData, ['level', 'rm_level']))->save();

                    $key = $position->id.'_'.$unit->id;
                    if (! isset($positionUnitMap[$key])) {
                        $positionUnitMap[$key] = [
                            'position_id' => $position->id,
                            'unit_id' => $unit->id,
                            'kuota' => 0,
                            'bidang' => $posData['bidang'],
                        ];
                    }
                    $positionUnitMap[$key]['kuota'] += $posData['kuota'];
                    $insertedCount += $posData['kuota'];
                }
            }
        }

        if (empty($positionUnitMap)) {
            $this->command->info('Tidak ada formasi Karpim yang ditemukan.');

            return;
        }

        $values = array_values($positionUnitMap);

        DB::table('position_unit')->upsert(
            $values,
            ['position_id', 'unit_id'],
            ['kuota', 'bidang']
        );

        $this->command->info("Berhasil! {$insertedCount} formasi Karpim dipetakan ke dalam ".count($values).' kombinasi unik Jabatan-Unit Kerja murni.');

        // Explicitly seed standardized Pool Positions (Overflow/Advisor, Diperbantukan & CKP) since they are outside master JSON
        $this->command->info('Memastikan jabatan Penampungan (Advisor, Diperbantukan & CKP) tersedia...');
        foreach (Position::STANDARD_POOL_POSITIONS as $spec) {
            Position::firstOrCreate(
                ['nama' => $spec['nama']],
                [
                    'bidang' => 'UMU',
                    'level' => $spec['level'] ?? 'Karpim',
                    'rm_level' => $spec['rm_level'],
                    'is_active' => true,
                    'is_overflow' => $spec['is_overflow'],
                    'is_diperban' => $spec['is_diperban'],
                    'is_ckp' => $spec['is_ckp'] ?? false,
                ]
            );
        }

        $this->recordBaselineDecree($jsonPath);
    }

    /**
     * Mencatat SK yang menjadi dasar baseline sebagai SK Diterapkan, sehingga riwayat struktur pada instalasi baru
     * dimulai dari versi yang diketahui (DOMAIN.md §3.7). Idempoten menurut nomor SK.
     */
    private function recordBaselineDecree(string $baselinePath): void
    {
        $meta = json_decode((string) @file_get_contents(database_path('data/structure_decree.json')), true);
        if (! is_array($meta)) {
            return;
        }

        StructureDecree::updateOrCreate(
            ['sk_number' => StructureDecree::normalizeNumber($meta['sk_number'])],
            [
                'title' => $meta['title'],
                'revokes' => $meta['revokes'] ?? null,
                'note' => $meta['note'] ?? null,
                'sk_date' => $meta['sk_date'],
                'effective_date' => $meta['effective_date'],
                'status' => StructureDecree::STATUS_APPLIED,
                'source_path' => 'baseline:database/data/master_formasi.json',
                'source_sha256' => (string) hash_file('sha256', $baselinePath),
                'snapshot' => app(StructureReader::class)->current(),
                'applied_at' => now(),
            ]
        );
    }
}
