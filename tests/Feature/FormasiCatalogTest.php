<?php

namespace Tests\Feature;

use App\Models\Position;
use App\Models\Unit;
use App\Services\Formasi\FormasiCatalog;
use Database\Seeders\PositionUnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FormasiCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_standar_formasi_equals_the_seeded_seats(): void
    {
        $this->seed(PositionUnitSeeder::class);

        $this->assertSame([
            'RM-1' => ['KEU' => 1, 'TAN' => 27, 'TEK' => 11, 'UMU' => 5],
            'RM-2' => ['KEU' => 6, 'TAN' => 38, 'TEK' => 12, 'UMU' => 20],
            'RM-3' => ['KEU' => 66, 'TAN' => 146, 'TEK' => 61, 'UMU' => 65],
        ], app(FormasiCatalog::class)->standarFormasi());
    }

    public function test_a_pool_position_opened_on_a_unit_never_gives_a_seat_bidang(): void
    {
        $unit = Unit::create(['nama' => 'Kebun Katalog Uji', 'kode' => 'Kebun', 'wilayah' => 'Wilayah Kalimantan Barat', 'is_active' => true, 'urutan' => 1]);
        $manager = Position::create(['nama' => 'Manajer Katalog', 'level' => 'Karpim', 'rm_level' => 'RM-1', 'is_active' => true]);
        $advisor = Position::create(['nama' => 'Advisor RM-3', 'level' => 'Karpim', 'rm_level' => 'RM-3', 'is_active' => true, 'is_overflow' => true]);
        foreach ([[$manager, 1, 'TAN'], [$advisor, 0, 'UMU']] as [$position, $kuota, $bidang]) {
            DB::table('position_unit')->insert(['unit_id' => $unit->id, 'position_id' => $position->id, 'kuota' => $kuota, 'bidang' => $bidang, 'created_at' => now(), 'updated_at' => now()]);
        }

        $catalog = app(FormasiCatalog::class);

        $this->assertSame('TAN', $catalog->seatBidang('Kebun Katalog Uji', 'Manajer Katalog'));
        $this->assertNull($catalog->seatBidang('Kebun Katalog Uji', 'Advisor RM-3'), 'A pool Jabatan keeps the estimated Bidang, never the link marker.');
    }

    public function test_standar_formasi_is_zero_when_no_seats_are_seeded(): void
    {
        $this->assertSame([
            'RM-1' => ['KEU' => 0, 'TAN' => 0, 'TEK' => 0, 'UMU' => 0],
            'RM-2' => ['KEU' => 0, 'TAN' => 0, 'TEK' => 0, 'UMU' => 0],
            'RM-3' => ['KEU' => 0, 'TAN' => 0, 'TEK' => 0, 'UMU' => 0],
        ], app(FormasiCatalog::class)->standarFormasi());
    }

    public function test_seat_bidang_is_per_unit(): void
    {
        $this->seed(PositionUnitSeeder::class);
        $catalog = app(FormasiCatalog::class);

        $this->assertSame('TAN', $catalog->seatBidang('Kebun Tajati', 'Manajer'));
        $this->assertSame('TEK', $catalog->seatBidang('PKS Kembayan', 'Manajer'));
        $this->assertNull($catalog->seatBidang('Kebun Tajati', 'Advisor RM-1'));
        $this->assertNull($catalog->seatBidang('Unit Tidak Ada', 'Manajer'));
    }

    public function test_inactive_units_and_positions_are_excluded_from_standar_formasi(): void
    {
        $activeUnit = Unit::create(['nama' => 'Kebun Aktif Uji', 'kode' => 'Kebun', 'wilayah' => 'Wilayah Kalimantan Barat', 'is_active' => true, 'urutan' => 1]);
        $inactiveUnit = Unit::create(['nama' => 'Kebun Nonaktif Uji', 'kode' => 'Kebun', 'wilayah' => 'Wilayah Kalimantan Barat', 'is_active' => false, 'urutan' => 2]);
        $activePos = Position::create(['nama' => 'Manajer Aktif Uji', 'level' => 'Karpim', 'rm_level' => 'RM-1', 'is_active' => true]);
        $inactivePos = Position::create(['nama' => 'Manajer Nonaktif Uji', 'level' => 'Karpim', 'rm_level' => 'RM-1', 'is_active' => false]);

        DB::table('position_unit')->insert([
            ['unit_id' => $activeUnit->id, 'position_id' => $activePos->id, 'kuota' => 2, 'bidang' => 'TAN', 'created_at' => now(), 'updated_at' => now()],
            ['unit_id' => $inactiveUnit->id, 'position_id' => $activePos->id, 'kuota' => 5, 'bidang' => 'TAN', 'created_at' => now(), 'updated_at' => now()],
            ['unit_id' => $activeUnit->id, 'position_id' => $inactivePos->id, 'kuota' => 4, 'bidang' => 'TAN', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $catalog = app(FormasiCatalog::class);

        $this->assertSame(2, $catalog->standarFormasi()['RM-1']['TAN']);
        $this->assertSame('TAN', $catalog->seatBidang('Kebun Aktif Uji', 'Manajer Aktif Uji'));
        $this->assertNull($catalog->seatBidang('Kebun Nonaktif Uji', 'Manajer Aktif Uji'));
        $this->assertNull($catalog->seatBidang('Kebun Aktif Uji', 'Manajer Nonaktif Uji'));
    }
}
