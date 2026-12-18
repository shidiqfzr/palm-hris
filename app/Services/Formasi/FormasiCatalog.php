<?php

namespace App\Services\Formasi;

use Illuminate\Support\Facades\DB;

/**
 * Model baca atas formasi jabatan (position_unit): bidang per formasi jabatan dan
 * Standar Formasi per Level RM x Bidang. Dimuat sekali per instans.
 */
class FormasiCatalog
{
    private const RM_LEVELS = ['RM-1', 'RM-2', 'RM-3'];

    private const BIDANG = ['KEU', 'TAN', 'TEK', 'UMU'];

    /** @var array<string, string>|null  "unit|jabatan" => bidang */
    private ?array $seatBidang = null;

    /** @var array<string, array<string, int>>|null */
    private ?array $standarFormasi = null;

    /**
     * Bidang formasi jabatan pada (unit, jabatan); null bila tidak ada formasinya
     * (mis. jabatan pool Advisor/Diperbantukan atau unit tidak dikenal).
     */
    public function seatBidang(string $unitNama, string $jabatan): ?string
    {
        $this->load();

        return $this->seatBidang[$unitNama.'|'.$jabatan] ?? null;
    }

    /**
     * Standar Formasi per Level RM dan Bidang (jumlah kuota formasi jabatan definitif).
     *
     * @return array<string, array<string, int>>
     */
    public function standarFormasi(): array
    {
        $this->load();

        return $this->standarFormasi;
    }

    private function load(): void
    {
        if ($this->seatBidang !== null) {
            return;
        }

        $matrix = [];
        foreach (self::RM_LEVELS as $rm) {
            $matrix[$rm] = array_fill_keys(self::BIDANG, 0);
        }

        $seatBidang = [];

        $seats = DB::table('position_unit')
            ->join('positions', 'positions.id', '=', 'position_unit.position_id')
            ->join('units', 'units.id', '=', 'position_unit.unit_id')
            ->where('units.is_active', true)
            ->where('positions.is_active', true)
            ->get([
                'units.nama as unit',
                'positions.nama as jabatan',
                'positions.rm_level',
                'positions.is_overflow',
                'positions.is_diperban',
                'position_unit.kuota',
                'position_unit.bidang',
            ]);

        foreach ($seats as $seat) {
            // Tautan jabatan penampungan (dibuka pada unit) bukan kursi formasi: bidang karyawannya tetap perkiraan (§3.6 butir 9).
            if ($seat->bidang === null || $seat->is_overflow || $seat->is_diperban) {
                continue;
            }

            $seatBidang[$seat->unit.'|'.$seat->jabatan] = $seat->bidang;

            if (! $seat->is_overflow && ! $seat->is_diperban && isset($matrix[$seat->rm_level][$seat->bidang])) {
                $matrix[$seat->rm_level][$seat->bidang] += (int) $seat->kuota;
            }
        }

        $this->seatBidang = $seatBidang;
        $this->standarFormasi = $matrix;
    }

    /**
     * Daftar kursi struktural aktif (di luar jabatan penampungan) untuk satu RM Band,
     * opsional disaring berdasarkan Bidang Fungsional.
     *
     * @return list<array{unit: string, jabatan: string, bidang: string, kuota: int}>
     */
    public function activeStructuralSeats(string $rmLevel, ?string $bidang = null): array
    {
        return DB::table('position_unit')
            ->join('positions', 'positions.id', '=', 'position_unit.position_id')
            ->join('units', 'units.id', '=', 'position_unit.unit_id')
            ->where('units.is_active', true)
            ->where('positions.is_active', true)
            ->where('positions.rm_level', $rmLevel)
            ->where('positions.is_overflow', false)
            ->where('positions.is_diperban', false)
            ->whereNotNull('position_unit.bidang')
            ->when(
                $bidang !== null && in_array($bidang, self::BIDANG, true),
                fn ($query) => $query->where('position_unit.bidang', $bidang)
            )
            ->orderBy('position_unit.bidang')
            ->orderBy('units.urutan')
            ->orderBy('units.nama')
            ->orderBy('positions.nama')
            ->get([
                'units.nama as unit',
                'positions.nama as jabatan',
                'position_unit.bidang',
                'position_unit.kuota',
            ])
            ->map(fn (object $row): array => [
                'unit' => (string) $row->unit,
                'jabatan' => (string) $row->jabatan,
                'bidang' => (string) $row->bidang,
                'kuota' => (int) $row->kuota,
            ])
            ->values()
            ->all();
    }
}
