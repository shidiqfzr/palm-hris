<?php

namespace Tests\Unit;

use App\Models\Employee;
use App\Models\JobHistory;
use App\Services\EvaluationPositionResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * SUT: App\Services\EvaluationPositionResolver (point-in-time & annual longest-tenure resolution from job_histories).
 */
class EvaluationPositionResolverTest extends TestCase
{
    use RefreshDatabase;

    private EvaluationPositionResolver $resolver;

    protected function setUp(): void
    {
        parent::setUp();

        $this->resolver = app(EvaluationPositionResolver::class);
    }

    public function test_resolves_full_year_single_position_without_using_newer_current_employee_role(): void
    {
        $employee = Employee::factory()->create([
            'nik' => '13004853',
            'jabatan' => 'Kepala Sub Bagian Pengembangan SDM & Talenta',
            'unit_kerja' => 'Bagian Sumber Daya Manusia',
            'level' => 'Karpim',
            'golongan' => 'IIID/02',
            'tanggal_dalam_jabatan' => '2026-06-01',
        ]);

        // Replace seeded initial history with historical 2022-2026 progression
        JobHistory::where('employee_nik', $employee->nik)->forceDelete();

        JobHistory::create([
            'employee_nik' => $employee->nik,
            'jabatan' => 'Asisten Afdeling I',
            'unit_kerja' => 'Kebun Parindu',
            'status_penugasan' => Employee::STATUS_DEFINITIF,
            'level' => 'Karpim',
            'golongan' => 'IIIB/01',
            'tmt_awal' => '2022-01-01',
            'tmt_akhir' => '2024-12-31',
            'sumber' => JobHistory::SUMBER_BEZETTING,
            'is_applied' => true,
        ]);

        JobHistory::create([
            'employee_nik' => $employee->nik,
            'jabatan' => 'Kepala Sub Bagian Pengembangan SDM & Talenta',
            'unit_kerja' => 'Bagian Sumber Daya Manusia',
            'status_penugasan' => Employee::STATUS_DEFINITIF,
            'level' => 'Karpim',
            'golongan' => 'IIID/02',
            'tmt_awal' => '2026-06-01',
            'tmt_akhir' => null,
            'sumber' => JobHistory::SUMBER_MUTASI,
            'jenis_mutasi' => 'PROMOSI',
            'is_applied' => true,
        ]);

        $res2023 = $this->resolver->resolveForEvaluationYear($employee->nik, 2023);
        $this->assertSame([
            'jabatan' => 'Asisten Afdeling I',
            'unit_kerja' => 'Kebun Parindu',
            'rm_level' => 'RM-3',
            'bidang_tugas' => 'TAN',
        ], $res2023);

        // Year 2025 has a gap in career history -> must return null, NEVER fabricate from 2026 current employee
        $res2025 = $this->resolver->resolveForEvaluationYear($employee->nik, 2025);
        $this->assertSame([
            'jabatan' => null,
            'unit_kerja' => null,
            'rm_level' => null,
            'bidang_tugas' => null,
        ], $res2025);
    }

    public function test_mid_year_transfer_selects_longest_tenure_and_breaks_exact_ties_by_latest_tmt(): void
    {
        $employee = Employee::factory()->create([
            'nik' => '13001122',
            'tanggal_dalam_jabatan' => '2024-01-01',
        ]);
        JobHistory::where('employee_nik', $employee->nik)->forceDelete();

        // 2023: Jan 1..Sep 30 (273 days) at Kebun Gunung Emas, Oct 1..Dec 31 (92 days) at PKS Gunung Meliau
        JobHistory::create([
            'employee_nik' => $employee->nik,
            'jabatan' => 'Asisten Afdeling I',
            'unit_kerja' => 'Kebun Gunung Emas',
            'status_penugasan' => Employee::STATUS_DEFINITIF,
            'level' => 'Karpim',
            'golongan' => 'IIIA/01',
            'tmt_awal' => '2023-01-01',
            'tmt_akhir' => '2023-09-30',
            'sumber' => JobHistory::SUMBER_MUTASI,
            'is_applied' => true,
        ]);
        JobHistory::create([
            'employee_nik' => $employee->nik,
            'jabatan' => 'Asisten Pengolahan',
            'unit_kerja' => 'PKS Gunung Meliau',
            'status_penugasan' => Employee::STATUS_DEFINITIF,
            'level' => 'Karpim',
            'golongan' => 'IIIB/01',
            'tmt_awal' => '2023-10-01',
            'tmt_akhir' => '2023-12-31',
            'sumber' => JobHistory::SUMBER_MUTASI,
            'is_applied' => true,
        ]);

        $res2023 = $this->resolver->resolveForEvaluationYear($employee->nik, 2023);
        $this->assertSame('Asisten Afdeling I', $res2023['jabatan']);
        $this->assertSame('Kebun Gunung Emas', $res2023['unit_kerja']);
        $this->assertSame('TAN', $res2023['bidang_tugas']);

        // 2025 (365 days): exact 182.5? No, test 180 vs 180 days: Jan 1..Jun 29 (180 days) vs Jul 5..Dec 31 (180 days)
        JobHistory::create([
            'employee_nik' => $employee->nik,
            'jabatan' => 'Asisten Tanaman',
            'unit_kerja' => 'Kebun Parindu',
            'status_penugasan' => Employee::STATUS_DEFINITIF,
            'level' => 'Karpim',
            'golongan' => 'IIIB/01',
            'tmt_awal' => '2025-01-01',
            'tmt_akhir' => '2025-06-29',
            'sumber' => JobHistory::SUMBER_MUTASI,
            'is_applied' => true,
        ]);
        JobHistory::create([
            'employee_nik' => $employee->nik,
            'jabatan' => 'Asisten Akuntansi',
            'unit_kerja' => 'Bagian Akuntansi & Keuangan',
            'status_penugasan' => Employee::STATUS_DEFINITIF,
            'level' => 'Karpim',
            'golongan' => 'IIIB/01',
            'tmt_awal' => '2025-07-05',
            'tmt_akhir' => '2025-12-31',
            'sumber' => JobHistory::SUMBER_MUTASI,
            'is_applied' => true,
        ]);

        $res2025 = $this->resolver->resolveForEvaluationYear($employee->nik, 2025);
        $this->assertSame('Asisten Akuntansi', $res2025['jabatan']);
        $this->assertSame('KEU', $res2025['bidang_tugas']);
    }

    public function test_prioritizes_primary_seat_over_concurrent_and_ignores_unapplied_or_deleted_rows(): void
    {
        $employee = Employee::factory()->create([
            'nik' => '13002233',
            'tanggal_dalam_jabatan' => '2024-01-01',
        ]);
        JobHistory::where('employee_nik', $employee->nik)->forceDelete();

        // Primary seat for 100 days
        JobHistory::create([
            'employee_nik' => $employee->nik,
            'jabatan' => 'Asisten Afdeling II',
            'unit_kerja' => 'Kebun Parindu',
            'status_penugasan' => Employee::STATUS_DEFINITIF,
            'level' => 'Karpim',
            'golongan' => 'IIIB/01',
            'tmt_awal' => '2024-01-01',
            'tmt_akhir' => '2024-04-09',
            'sumber' => JobHistory::SUMBER_MUTASI,
            'is_applied' => true,
        ]);

        // Concurrent Plt / TUGAS_RANGKAP / impor covering the entire year (should lose to primary)
        JobHistory::create([
            'employee_nik' => $employee->nik,
            'jabatan' => 'Manajer Kebun',
            'unit_kerja' => 'Kebun Parindu',
            'status_penugasan' => Employee::STATUS_PLT,
            'level' => 'Karpim',
            'golongan' => 'IIIB/01',
            'tmt_awal' => '2024-01-01',
            'tmt_akhir' => '2024-12-31',
            'sumber' => JobHistory::SUMBER_IMPOR,
            'jenis_perubahan_terdeteksi' => 'TUGAS_RANGKAP',
            'is_applied' => true,
        ]);

        // Unapplied scheduled mutation (must be ignored)
        JobHistory::create([
            'employee_nik' => $employee->nik,
            'jabatan' => 'Kepala Bagian SDM',
            'unit_kerja' => 'Bagian Sumber Daya Manusia',
            'status_penugasan' => Employee::STATUS_DEFINITIF,
            'level' => 'Karpim',
            'golongan' => 'IVA/01',
            'tmt_awal' => '2024-01-01',
            'tmt_akhir' => '2024-12-31',
            'sumber' => JobHistory::SUMBER_MUTASI,
            'is_applied' => false,
        ]);

        // Soft-deleted row (must be ignored)
        $deleted = JobHistory::create([
            'employee_nik' => $employee->nik,
            'jabatan' => 'General Manager',
            'unit_kerja' => 'Unit Group Kalimantan Barat',
            'status_penugasan' => Employee::STATUS_DEFINITIF,
            'level' => 'Karpim',
            'golongan' => 'IVB/01',
            'tmt_awal' => '2024-01-01',
            'tmt_akhir' => '2024-12-31',
            'sumber' => JobHistory::SUMBER_MUTASI,
            'is_applied' => true,
        ]);
        $deleted->delete();

        $res2024 = $this->resolver->resolveForEvaluationYear($employee->nik, 2024);
        $this->assertSame('Asisten Afdeling II', $res2024['jabatan']);
        $this->assertSame('RM-3', $res2024['rm_level']);
        $this->assertSame('TAN', $res2024['bidang_tugas']);
    }

    public function test_resolves_assessment_point_in_time_including_boundaries_and_missing_dates(): void
    {
        $employee = Employee::factory()->create([
            'nik' => '13003344',
            'tanggal_dalam_jabatan' => '2025-01-01',
        ]);
        JobHistory::where('employee_nik', $employee->nik)->forceDelete();

        JobHistory::create([
            'employee_nik' => $employee->nik,
            'jabatan' => 'Asisten SDM',
            'unit_kerja' => 'Bagian Sumber Daya Manusia',
            'status_penugasan' => Employee::STATUS_DEFINITIF,
            'level' => 'Karpim',
            'golongan' => 'IIIB/01',
            'tmt_awal' => '2023-03-01',
            'tmt_akhir' => '2024-12-31',
            'sumber' => JobHistory::SUMBER_BEZETTING,
            'is_applied' => true,
        ]);

        JobHistory::create([
            'employee_nik' => $employee->nik,
            'jabatan' => 'Kepala Sub Bagian Pengembangan SDM & Talenta',
            'unit_kerja' => 'Bagian Sumber Daya Manusia',
            'status_penugasan' => Employee::STATUS_DEFINITIF,
            'level' => 'Karpim',
            'golongan' => 'IIIC/02',
            'tmt_awal' => '2025-01-01',
            'tmt_akhir' => null,
            'sumber' => JobHistory::SUMBER_MUTASI,
            'is_applied' => true,
        ]);

        // Exact boundary end date
        $onEnd = $this->resolver->resolveForAssessmentDate($employee->nik, '2024-12-31');
        $this->assertSame('Asisten SDM', $onEnd['jabatan']);
        $this->assertSame('RM-3', $onEnd['rm_level']);

        // Exact boundary start date of new role
        $onStart = $this->resolver->resolveForAssessmentDate($employee->nik, '2025-01-01');
        $this->assertSame('Kepala Sub Bagian Pengembangan SDM & Talenta', $onStart['jabatan']);
        $this->assertSame('RM-2', $onStart['rm_level']);

        // Date prior to any history -> null
        $beforeHistory = $this->resolver->resolveForAssessmentDate($employee->nik, '2022-05-10');
        $this->assertSame(['jabatan' => null, 'unit_kerja' => null, 'rm_level' => null], $beforeHistory);

        // Null date -> null
        $nullDate = $this->resolver->resolveForAssessmentDate($employee->nik, null);
        $this->assertSame(['jabatan' => null, 'unit_kerja' => null, 'rm_level' => null], $nullDate);
    }
}
