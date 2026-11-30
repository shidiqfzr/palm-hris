<?php

namespace Tests\Unit;

use App\Models\Employee;
use App\Models\EmployeeAssessment;
use App\Services\AssessmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * SUT: App\Services\AssessmentService (default +3 tahun expired, normalisasi kategori, validityStatus).
 */
class AssessmentServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_auto_sets_expired_at_three_years_after_execution_date(): void
    {
        $employee = Employee::factory()->create();
        $service = new AssessmentService;

        $assessment = $service->processStore([
            'employee_nik' => $employee->nik,
            'tanggal_pelaksanaan' => '2025-06-18',
            'skor' => 4.25,
            'kategori_hasil' => 'Disarankan Dengan Pengembangan',
            'keterangan_kompetensi' => '14 Kompetensi',
        ]);

        $this->assertSame('2028-06-18', $assessment->expired_at?->toDateString());
        $this->assertSame('active', $assessment->validityStatus());
    }

    public function test_normalizes_excel_assessment_category_variants(): void
    {
        $this->assertSame('Masih Dapat Disarankan', EmployeeAssessment::normalizeKategoriHasil('Masih Dapat DIsarankan'));
        $this->assertSame('Masih Dapat Disarankan', EmployeeAssessment::normalizeKategoriHasil('Masih Disarankan'));
        $this->assertSame('Disarankan Dengan Pengembangan', EmployeeAssessment::normalizeKategoriHasil('Disarankan dengan Pengembangan'));
        $this->assertSame('Disarankan Dengan Pertimbangan', EmployeeAssessment::normalizeKategoriHasil('Masih Dipertimbangkan'));
        $this->assertSame('Ready to the Job Target', EmployeeAssessment::normalizeKategoriHasil('READY TO THE JOB TARGET'));
        $this->assertNull(EmployeeAssessment::normalizeKategoriHasil('#N/A'));
        $this->assertNull(EmployeeAssessment::normalizeKategoriHasil('-'));
    }

    public function test_validity_status_distinguishes_active_expiring_soon_and_expired(): void
    {
        $active = new EmployeeAssessment(['expired_at' => now()->addYear()]);
        $soon = new EmployeeAssessment(['expired_at' => now()->addMonths(3)]);
        $expired = new EmployeeAssessment(['expired_at' => now()->subDay()]);
        $unknown = new EmployeeAssessment(['expired_at' => null]);

        $this->assertSame('active', $active->validityStatus());
        $this->assertSame('expiring_soon', $soon->validityStatus());
        $this->assertSame('expired', $expired->validityStatus());
        $this->assertTrue($expired->isExpired());
        $this->assertSame('unknown', $unknown->validityStatus());
    }
}
