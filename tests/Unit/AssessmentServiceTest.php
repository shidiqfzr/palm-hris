<?php

namespace Tests\Unit;

use App\Models\Employee;
use App\Models\EmployeeAssessment;
use App\Models\JobHistory;
use App\Services\AssessmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * SUT: App\Services\AssessmentService (default +3 tahun expired, normalisasi kategori, validityStatus, snapshot Riwayat Karir).
 */
class AssessmentServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_auto_sets_expired_at_three_years_after_execution_date_and_resolves_snapshot(): void
    {
        $employee = Employee::factory()->create([
            'jabatan' => 'Manajer Kebun',
            'unit_kerja' => 'Kebun Gunung Emas',
            'level' => 'Karpim',
            'golongan' => 'IVA/01',
            'tanggal_dalam_jabatan' => '2026-01-01',
        ]);
        JobHistory::where('employee_nik', $employee->nik)->forceDelete();

        JobHistory::create([
            'employee_nik' => $employee->nik,
            'jabatan' => 'Asisten Afdeling I',
            'unit_kerja' => 'Kebun Parindu',
            'status_penugasan' => Employee::STATUS_DEFINITIF,
            'level' => 'Karpim',
            'golongan' => 'IIIB/01',
            'tmt_awal' => '2024-01-01',
            'tmt_akhir' => '2025-12-31',
            'sumber' => JobHistory::SUMBER_BEZETTING,
            'is_applied' => true,
        ]);
        JobHistory::create([
            'employee_nik' => $employee->nik,
            'jabatan' => 'Manajer Kebun',
            'unit_kerja' => 'Kebun Gunung Emas',
            'status_penugasan' => Employee::STATUS_DEFINITIF,
            'level' => 'Karpim',
            'golongan' => 'IVA/01',
            'tmt_awal' => '2026-01-01',
            'tmt_akhir' => null,
            'sumber' => JobHistory::SUMBER_MUTASI,
            'is_applied' => true,
        ]);

        $service = new AssessmentService;

        $assessment = $service->processStore([
            'employee_nik' => $employee->nik,
            'tanggal_pelaksanaan' => '2025-06-18',
            'skor' => 4.25,
            'kategori_hasil' => 'Disarankan Dengan Pengembangan',
            'keterangan_kompetensi' => '14 Kompetensi',
            'jabatan' => 'Tampered',
        ]);

        $this->assertSame('2028-06-18', $assessment->expired_at?->toDateString());
        $this->assertSame('active', $assessment->validityStatus());
        $this->assertSame('Asisten Afdeling I', $assessment->jabatan);
        $this->assertSame('Kebun Parindu', $assessment->unit_kerja);
        $this->assertSame('RM-3', $assessment->rm_level);

        // Score update without date change preserves snapshot
        $service->processUpdate($assessment, [
            'tanggal_pelaksanaan' => '2025-06-18',
            'skor' => 4.40,
            'jabatan' => 'Tampered',
        ]);
        $this->assertSame('Asisten Afdeling I', $assessment->fresh()->jabatan);

        // Execution date change recomputes snapshot
        $service->processUpdate($assessment->fresh(), [
            'tanggal_pelaksanaan' => '2026-02-01',
            'expired_at' => '2029-02-01',
        ]);
        $fresh = $assessment->fresh();
        $this->assertSame('Manajer Kebun', $fresh->jabatan);
        $this->assertSame('Kebun Gunung Emas', $fresh->unit_kerja);
        $this->assertSame('RM-1', $fresh->rm_level);

        // Date prior to any career history stores nulls
        $uncovered = $service->processStore([
            'employee_nik' => $employee->nik,
            'tanggal_pelaksanaan' => '2020-01-10',
            'skor' => 3.10,
            'kategori_hasil' => 'Disarankan',
        ]);
        $this->assertNull($uncovered->jabatan);
        $this->assertNull($uncovered->unit_kerja);
        $this->assertNull($uncovered->rm_level);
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
