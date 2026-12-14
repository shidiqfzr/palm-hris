<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const REGIONAL_OFFICE = 'Regional Office (Kantor Direksi Pontianak)';

    private const WILAYAH_KALBAR = 'Wilayah Kalimantan Barat';

    private const WILAYAH_KALTIM = 'Wilayah Kalimantan Timur';

    private const BASELINE_SOURCE_PATH = 'baseline:database/data/master_formasi.json';

    /**
     * Memindahkan unit PMO Investasi Tanaman Wilayah Kalbar ke Wilayah Kalimantan Barat
     * dan PMO Investasi Tanaman Wilayah Kaltim & Kalsel-Teng ke Wilayah Kalimantan Timur,
     * serta menyelaraskan urutan tampil unit (12–47) pada master unit, snapshot SK baseline,
     * dan baris rekap Bezetting jika ada.
     */
    public function up(): void
    {
        $targets = $this->targetMapping();

        DB::transaction(function () use ($targets): void {
            $this->applyUnitMapping($targets);
            $this->applyBaselineDecreeSnapshot($targets, updateSha256: true);
            $this->applyBezettingRows([
                'PMO Investasi Tanaman Wilayah Kalbar' => self::WILAYAH_KALBAR,
                'PMO Investasi Tanaman Wilayah Kaltim & Kalsel-Teng' => self::WILAYAH_KALTIM,
            ]);
        });
    }

    /**
     * Mengembalikan wilayah dua unit PMO Investasi Tanaman dan urutan tampil unit ke kondisi baseline sebelumnya.
     */
    public function down(): void
    {
        $previous = $this->previousMapping();

        DB::transaction(function () use ($previous): void {
            $this->applyUnitMapping($previous);
            $this->applyBaselineDecreeSnapshot($previous, updateSha256: false);
            $this->applyBezettingRows([
                'PMO Investasi Tanaman Wilayah Kalbar' => self::REGIONAL_OFFICE,
                'PMO Investasi Tanaman Wilayah Kaltim & Kalsel-Teng' => self::REGIONAL_OFFICE,
            ]);
        });
    }

    /**
     * @param  array<string, array{urutan: int, wilayah?: string}>  $mapping
     */
    private function applyUnitMapping(array $mapping): void
    {
        if (! Schema::hasTable('units')) {
            return;
        }

        $now = now();

        foreach ($mapping as $nama => $attributes) {
            $payload = ['urutan' => $attributes['urutan'], 'updated_at' => $now];
            if (isset($attributes['wilayah'])) {
                $payload['wilayah'] = $attributes['wilayah'];
            }

            DB::table('units')->where('nama', $nama)->update($payload);
        }
    }

    /**
     * @param  array<string, array{urutan: int, wilayah?: string}>  $mapping
     */
    private function applyBaselineDecreeSnapshot(array $mapping, bool $updateSha256): void
    {
        if (! Schema::hasTable('structure_decrees')) {
            return;
        }

        $baselinePath = database_path('data/master_formasi.json');
        $baselineSha = $updateSha256 && is_file($baselinePath)
            ? (string) hash_file('sha256', $baselinePath)
            : null;

        $decrees = DB::table('structure_decrees')
            ->where('source_path', self::BASELINE_SOURCE_PATH)
            ->get(['id', 'snapshot']);

        foreach ($decrees as $decree) {
            $snapshot = is_string($decree->snapshot) ? json_decode($decree->snapshot, true) : $decree->snapshot;
            if (! is_array($snapshot) || ! isset($snapshot['units']) || ! is_array($snapshot['units'])) {
                continue;
            }

            $changed = false;
            foreach ($mapping as $nama => $attributes) {
                if (! isset($snapshot['units'][$nama]) || ! is_array($snapshot['units'][$nama])) {
                    continue;
                }

                $snapshot['units'][$nama]['urutan'] = $attributes['urutan'];
                if (isset($attributes['wilayah'])) {
                    $snapshot['units'][$nama]['wilayah'] = $attributes['wilayah'];
                }
                $changed = true;
            }

            if (! $changed && $baselineSha === null) {
                continue;
            }

            $update = [
                'snapshot' => json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'updated_at' => now(),
            ];
            if ($baselineSha !== null) {
                $update['source_sha256'] = $baselineSha;
            }

            DB::table('structure_decrees')->where('id', $decree->id)->update($update);
        }
    }

    /**
     * @param  array<string, string>  $wilayahByUnit
     */
    private function applyBezettingRows(array $wilayahByUnit): void
    {
        if (! Schema::hasTable('bezetting_period_rows')) {
            return;
        }

        foreach ($wilayahByUnit as $unitNama => $wilayah) {
            DB::table('bezetting_period_rows')
                ->where('unit_kerja', $unitNama)
                ->update(['wilayah' => $wilayah]);
        }
    }

    /**
     * @return array<string, array{urutan: int, wilayah?: string}>
     */
    private function targetMapping(): array
    {
        return [
            'PMO Batu Bara & Bisnis Lainnya' => ['urutan' => 12],
            'Tim Penguatan ERP SAP' => ['urutan' => 13],
            'Unit Group Kalimantan Barat' => ['urutan' => 14],
            'Kebun Inti Gunung Meliau' => ['urutan' => 15],
            'PKS Gunung Meliau' => ['urutan' => 16],
            'Kebun Gunung Emas' => ['urutan' => 17],
            'Kebun Inti Sungai Dekan' => ['urutan' => 18],
            'Kebun Rimba Belian' => ['urutan' => 19],
            'PKS Rimba Belian' => ['urutan' => 20],
            'Kebun Sintang' => ['urutan' => 21],
            'Kebun Ngabang' => ['urutan' => 22],
            'PKS Ngabang' => ['urutan' => 23],
            'Kebun Parindu' => ['urutan' => 24],
            'PKS Parindu' => ['urutan' => 25],
            'Kebun Kembayan' => ['urutan' => 26],
            'PKS Kembayan' => ['urutan' => 27],
            'PMO Investasi Tanaman Wilayah Kalbar' => ['wilayah' => self::WILAYAH_KALBAR, 'urutan' => 28],
            'Unit Group Kalimantan Selatan/Tengah' => ['urutan' => 29],
            'Kebun Danau Salak' => ['urutan' => 30],
            'Kebun Pamukan' => ['urutan' => 31],
            'PKS Pamukan' => ['urutan' => 32],
            'Kebun Batulicin' => ['urutan' => 33],
            'Kebun Pelaihari' => ['urutan' => 34],
            'PKS Pelaihari' => ['urutan' => 35],
            'Kebun Kumai' => ['urutan' => 36],
            'PKR Tambarangan' => ['urutan' => 37],
            'Proyek Batubara Danau Salak' => ['urutan' => 38],
            'Kebun Raren Batuah' => ['urutan' => 39],
            'Unit Group Kalimantan Timur' => ['urutan' => 40],
            'Kebun Tabara' => ['urutan' => 41],
            'Kebun Tajati' => ['urutan' => 42],
            'Kebun Inti Pandawa' => ['urutan' => 43],
            'PKS Longpinang' => ['urutan' => 44],
            'PKS Samuntai' => ['urutan' => 45],
            'Kebun-PKS Longkali' => ['urutan' => 46],
            'PMO Investasi Tanaman Wilayah Kaltim & Kalsel-Teng' => ['wilayah' => self::WILAYAH_KALTIM, 'urutan' => 47],
        ];
    }

    /**
     * @return array<string, array{urutan: int, wilayah?: string}>
     */
    private function previousMapping(): array
    {
        return [
            'PMO Investasi Tanaman Wilayah Kalbar' => ['wilayah' => self::REGIONAL_OFFICE, 'urutan' => 12],
            'PMO Investasi Tanaman Wilayah Kaltim & Kalsel-Teng' => ['wilayah' => self::REGIONAL_OFFICE, 'urutan' => 13],
            'PMO Batu Bara & Bisnis Lainnya' => ['urutan' => 14],
            'Tim Penguatan ERP SAP' => ['urutan' => 15],
            'Unit Group Kalimantan Barat' => ['urutan' => 16],
            'Kebun Inti Gunung Meliau' => ['urutan' => 17],
            'PKS Gunung Meliau' => ['urutan' => 18],
            'Kebun Gunung Emas' => ['urutan' => 19],
            'Kebun Inti Sungai Dekan' => ['urutan' => 20],
            'Kebun Rimba Belian' => ['urutan' => 21],
            'PKS Rimba Belian' => ['urutan' => 22],
            'Kebun Sintang' => ['urutan' => 23],
            'Kebun Ngabang' => ['urutan' => 24],
            'PKS Ngabang' => ['urutan' => 25],
            'Kebun Parindu' => ['urutan' => 26],
            'PKS Parindu' => ['urutan' => 27],
            'Kebun Kembayan' => ['urutan' => 28],
            'PKS Kembayan' => ['urutan' => 29],
            'Unit Group Kalimantan Selatan/Tengah' => ['urutan' => 30],
            'Kebun Danau Salak' => ['urutan' => 31],
            'Kebun Pamukan' => ['urutan' => 32],
            'PKS Pamukan' => ['urutan' => 33],
            'Kebun Batulicin' => ['urutan' => 34],
            'Kebun Pelaihari' => ['urutan' => 35],
            'PKS Pelaihari' => ['urutan' => 36],
            'Kebun Kumai' => ['urutan' => 37],
            'PKR Tambarangan' => ['urutan' => 38],
            'Proyek Batubara Danau Salak' => ['urutan' => 39],
            'Kebun Raren Batuah' => ['urutan' => 40],
            'Unit Group Kalimantan Timur' => ['urutan' => 41],
            'Kebun Tabara' => ['urutan' => 42],
            'Kebun Tajati' => ['urutan' => 43],
            'Kebun Inti Pandawa' => ['urutan' => 44],
            'PKS Longpinang' => ['urutan' => 45],
            'PKS Samuntai' => ['urutan' => 46],
            'Kebun-PKS Longkali' => ['urutan' => 47],
        ];
    }
};
