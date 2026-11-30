<?php

namespace Tests\Unit;

use App\Models\Employee;
use App\Models\Evaluation;
use App\Services\EvaluationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * SUT: App\Services\EvaluationService (store, update, destroy & normalisasi domain, DOMAIN.md §2.3 & §6).
 */
class EvaluationServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_normalizes_excel_typos_and_empty_tokens(): void
    {
        $this->assertSame('Unfit', Evaluation::normalizeKategori('Unift'));
        $this->assertSame('High Potential', Evaluation::normalizeKategori('high potential'));
        $this->assertNull(Evaluation::normalizeKategori('#N/A'));
        $this->assertNull(Evaluation::normalizeKategori('0'));
        $this->assertNull(Evaluation::normalizeKategori('-'));

        $this->assertSame('On Target', Evaluation::normalizeRating('ON TARGET'));
        $this->assertSame('Above Target', Evaluation::normalizeRating('ABOVE TARGET'));
        $this->assertNull(Evaluation::normalizeRating('#N/A'));

        $this->assertSame('UMU', Evaluation::normalizeBidang('UMUM'));
        $this->assertSame('TAN', Evaluation::normalizeBidang('tan'));
    }

    public function test_process_store_and_update_derive_and_preserve_bidang_tugas(): void
    {
        $employee = Employee::factory()->create([
            'jabatan' => 'Asisten Afdeling I',
            'unit_kerja' => 'Kebun Gunung Emas',
        ]);
        $service = new EvaluationService;

        // Manual bidang_tugas input is ignored; system derives TAN from jabatan/unit
        $evaluation = $service->processStore([
            'employee_nik' => $employee->nik,
            'tahun' => 2025,
            'sistem_kinerja' => 'APMS',
            'skor_smkbk_9box' => 105.50,
            'performance_rating' => 'Outstanding',
            'skor_cli_9box' => 92.00,
            'kategori_9box' => 'High Potential',
            'bidang_tugas' => 'KEU',
        ]);

        $this->assertSame(2025, $evaluation->tahun);
        $this->assertSame('APMS', $evaluation->sistem_kinerja);
        $this->assertEquals(105.50, $evaluation->skor_smkbk_9box);
        $this->assertSame('TAN', $evaluation->bidang_tugas);

        $service->processUpdate($evaluation, [
            'tahun' => 2025,
            'sistem_kinerja' => 'APMS',
            'skor_smkbk_9box' => 108.00,
            'performance_rating' => 'Outstanding',
            'skor_cli_9box' => 95.00,
            'kategori_9box' => 'High Potential',
            'bidang_tugas' => 'TEK',
        ]);

        $fresh = $evaluation->fresh();
        $this->assertEquals(108.00, $fresh->skor_smkbk_9box);
        $this->assertSame('TAN', $fresh->bidang_tugas);
    }
}
