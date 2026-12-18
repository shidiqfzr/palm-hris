<?php

namespace Tests\Unit;

use App\Models\Evaluation;
use App\Services\TalentMatrixService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * SUT: App\Services\TalentMatrixService (ambang batas <70 / 70–85 / >85, kalkulator CLI 70/30, pemetaan 9-Box Romawi I–IX, aturan N/A).
 */
class TalentMatrixServiceTest extends TestCase
{
    private TalentMatrixService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new TalentMatrixService;
    }

    public function test_classify_band_respects_official_cutoffs(): void
    {
        $this->assertSame(TalentMatrixService::BAND_LOW, $this->service->classifyBand(0.0));
        $this->assertSame(TalentMatrixService::BAND_LOW, $this->service->classifyBand(69.99));
        $this->assertSame(TalentMatrixService::BAND_MID, $this->service->classifyBand(70.0));
        $this->assertSame(TalentMatrixService::BAND_MID, $this->service->classifyBand(85.0));
        $this->assertSame(TalentMatrixService::BAND_HIGH, $this->service->classifyBand(85.01));
        $this->assertSame(TalentMatrixService::BAND_HIGH, $this->service->classifyBand(125.0));
    }

    public function test_calculate_cli_uses_70_percent_soft_and_30_percent_hard_formula(): void
    {
        // Soft = (80 + 90 + 70) / 3 = 80; Hard = 100 -> CLI = (80 * 0.7) + (100 * 0.3) = 56 + 30 = 86.00
        $result = $this->service->calculateCli(80.0, 90.0, 70.0, 100.0);

        $this->assertSame(80.0, $result['soft']);
        $this->assertSame(100.0, $result['hard']);
        $this->assertSame(86.0, $result['cli']);
    }

    #[DataProvider('allNineBoxCoordinates')]
    public function test_map_scores_resolves_all_nine_roman_boxes(
        float $performance,
        float $cli,
        string $expectedRoman,
        string $expectedCategory,
        string $expectedGroup,
    ): void {
        $mapped = $this->service->mapScores($performance, $cli);

        $this->assertNotNull($mapped);
        $this->assertSame($expectedRoman, $mapped['roman']);
        $this->assertSame($expectedCategory, $mapped['category']);
        $this->assertSame($expectedGroup, $mapped['group']);
        $this->assertSame($expectedCategory, $this->service->resolveCategory($performance, $cli));
    }

    /** @return array<string, array{0: float, 1: float, 2: string, 3: string, 4: string}> */
    public static function allNineBoxCoordinates(): array
    {
        return [
            'Box I (High Perf, High Cap)' => [90.0, 88.0, 'I', 'High Potential', 'high_potential'],
            'Box II (Mid Perf, High Cap)' => [75.0, 86.0, 'II', 'Promotable', 'promotable'],
            'Box III (High Perf, Mid Cap)' => [92.0, 80.0, 'III', 'Promotable', 'promotable'],
            'Box IV (Mid Perf, Mid Cap)' => [70.0, 85.0, 'IV', 'Promotable', 'promotable'],
            'Box V (Low Perf, High Cap)' => [65.0, 90.0, 'V', 'Sleeping Tiger', 'pembinaan'],
            'Box VI (Low Perf, Mid Cap)' => [69.9, 75.0, 'VI', 'Sleeping Tiger', 'pembinaan'],
            'Box VII (High Perf, Low Cap)' => [86.0, 65.0, 'VII', 'Solid Contributor', 'solid'],
            'Box VIII (Mid Perf, Low Cap)' => [78.0, 69.99, 'VIII', 'Solid Contributor', 'solid'],
            'Box IX (Low Perf, Low Cap)' => [60.0, 55.0, 'IX', 'Unfit', 'pembinaan'],
        ];
    }

    public function test_missing_either_score_returns_null_na(): void
    {
        $this->assertNull($this->service->mapScores(95.0, null));
        $this->assertNull($this->service->mapScores(null, 90.0));
        $this->assertNull($this->service->mapScores(null, null));
        $this->assertNull($this->service->resolveCategory(95.0, null));

        $eval = new Evaluation(['skor_smkbk_9box' => 92.0, 'skor_cli_9box' => null]);
        $this->assertNull($this->service->resolveRomanBox($eval));
    }

    public function test_resolve_carry_forward_cli_respects_validity_window(): void
    {
        $cliByYear = [
            2021 => 78.0,
            2024 => 88.5,
        ];

        // 2024 -> exact year match (not carry-forward)
        $exact = $this->service->resolveCarryForwardCli($cliByYear, 2024);
        $this->assertSame(88.5, $exact['score']);
        $this->assertSame(2024, $exact['year']);
        $this->assertFalse($exact['is_carry_forward']);

        // 2025 -> carry-forward from 2024 (1 year)
        $cf2025 = $this->service->resolveCarryForwardCli($cliByYear, 2025);
        $this->assertSame(88.5, $cf2025['score']);
        $this->assertSame(2024, $cf2025['year']);
        $this->assertTrue($cf2025['is_carry_forward']);

        // 2026 -> carry-forward from 2024 (2 years)
        $cf2026 = $this->service->resolveCarryForwardCli($cliByYear, 2026);
        $this->assertSame(88.5, $cf2026['score']);
        $this->assertSame(2024, $cf2026['year']);
        $this->assertTrue($cf2026['is_carry_forward']);

        // 2027 -> boundary (3 years) still valid
        $cf2027 = $this->service->resolveCarryForwardCli($cliByYear, 2027);
        $this->assertSame(88.5, $cf2027['score']);

        // 2028 -> expired (> 3 years) -> null (N/A)
        $expired = $this->service->resolveCarryForwardCli($cliByYear, 2028);
        $this->assertNull($expired['score']);
        $this->assertNull($expired['year']);
        $this->assertFalse($expired['is_carry_forward']);
    }
}
