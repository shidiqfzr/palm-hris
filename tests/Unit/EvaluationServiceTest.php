<?php

namespace Tests\Unit;

use App\Models\Employee;
use App\Models\EmployeeAssessment;
use App\Models\Evaluation;
use App\Models\JobHistory;
use App\Models\MasterAuditLog;
use App\Models\User;
use App\Services\EvaluationService;
use App\Services\EvaluationSnapshotSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * SUT: App\Services\EvaluationService (store, update, destroy, normalisasi domain & sinkronisasi snapshot, DOMAIN.md §2.3 & §6).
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

    public function test_process_store_and_update_resolve_preserve_and_recompute_historical_snapshots(): void
    {
        $employee = Employee::factory()->create([
            'jabatan' => 'Manajer Kebun',
            'unit_kerja' => 'Kebun Gunung Emas',
            'level' => 'Karpim',
            'golongan' => 'IVA/01',
            'tanggal_dalam_jabatan' => '2025-01-01',
        ]);
        JobHistory::where('employee_nik', $employee->nik)->forceDelete();

        JobHistory::create([
            'employee_nik' => $employee->nik,
            'jabatan' => 'Asisten Afdeling I',
            'unit_kerja' => 'Kebun Parindu',
            'status_penugasan' => Employee::STATUS_DEFINITIF,
            'level' => 'Karpim',
            'golongan' => 'IIIB/01',
            'tmt_awal' => '2023-01-01',
            'tmt_akhir' => '2024-12-31',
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
            'tmt_awal' => '2025-01-01',
            'tmt_akhir' => null,
            'sumber' => JobHistory::SUMBER_MUTASI,
            'is_applied' => true,
        ]);

        $service = new EvaluationService;

        // Caller-supplied snapshot fields are ignored; 2024 resolves to Asisten Afdeling I (not current Manajer Kebun)
        $evaluation = $service->processStore([
            'employee_nik' => $employee->nik,
            'tahun' => 2024,
            'sistem_kinerja' => 'SMKBK',
            'skor_smkbk_9box' => 95.50,
            'performance_rating' => 'Outstanding',
            'skor_cli_9box' => 92.00,
            'kategori_9box' => 'High Potential',
            'bidang_tugas' => 'KEU',
            'jabatan' => 'Fake Jabatan',
            'unit_kerja' => 'Fake Unit',
            'rm_level' => 'RM-1',
        ]);

        $this->assertSame(2024, $evaluation->tahun);
        $this->assertSame('Asisten Afdeling I', $evaluation->jabatan);
        $this->assertSame('Kebun Parindu', $evaluation->unit_kerja);
        $this->assertSame('RM-3', $evaluation->rm_level);
        $this->assertSame('TAN', $evaluation->bidang_tugas);

        // Score update without year change preserves snapshot
        $service->processUpdate($evaluation, [
            'tahun' => 2024,
            'sistem_kinerja' => 'SMKBK',
            'skor_smkbk_9box' => 98.00,
            'performance_rating' => 'Outstanding',
            'skor_cli_9box' => 95.00,
            'kategori_9box' => 'High Potential',
            'bidang_tugas' => 'TEK',
            'jabatan' => 'Tampered',
        ]);

        $fresh = $evaluation->fresh();
        $this->assertEquals(98.00, $fresh->skor_smkbk_9box);
        $this->assertSame('Asisten Afdeling I', $fresh->jabatan);
        $this->assertSame('TAN', $fresh->bidang_tugas);

        // Year change to 2025 recomputes snapshot from 2025 history
        $service->processUpdate($fresh, [
            'tahun' => 2025,
            'sistem_kinerja' => 'APMS',
        ]);
        $recomputed = $fresh->fresh();
        $this->assertSame('Manajer Kebun', $recomputed->jabatan);
        $this->assertSame('Kebun Gunung Emas', $recomputed->unit_kerja);
        $this->assertSame('RM-1', $recomputed->rm_level);

        // Year with no career history stores nulls (never fabricates) and N/A kategori_9box when CLI is missing
        $uncovered = $service->processStore([
            'employee_nik' => $employee->nik,
            'tahun' => 2021,
            'sistem_kinerja' => 'SMKBK',
            'skor_smkbk_9box' => 80.0,
            'kategori_9box' => 'Promotable',
        ]);
        $this->assertNull($uncovered->jabatan);
        $this->assertNull($uncovered->unit_kerja);
        $this->assertNull($uncovered->rm_level);
        $this->assertNull($uncovered->bidang_tugas);
        $this->assertNull($uncovered->kategori_9box);

        // CLI calculator components (70% soft + 30% hard) derive skor_cli_9box and kategori_9box
        $calculated = $service->processStore([
            'employee_nik' => $employee->nik,
            'tahun' => 2020,
            'sistem_kinerja' => 'SMKBK',
            'skor_smkbk_9box' => 88.0,
            'cli_inti' => 80.0,
            'cli_kepemimpinan' => 90.0,
            'cli_manajerial' => 70.0,
            'cli_spesifik' => 100.0,
        ]);
        $this->assertEquals(86.0, (float) $calculated->skor_cli_9box);
        $this->assertSame('High Potential', $calculated->kategori_9box);
    }

    public function test_snapshot_sync_service_supports_dry_run_only_missing_full_sync_and_uu_pdp_audit(): void
    {
        $admin = User::factory()->create(['role' => 'kasubbag_sdm']);
        $employee = Employee::factory()->create([
            'nik' => '13004853',
            'jabatan' => 'Manajer Kebun',
            'unit_kerja' => 'Kebun Gunung Emas',
            'level' => 'Karpim',
            'golongan' => 'IVA/01',
            'tanggal_dalam_jabatan' => '2025-01-01',
        ]);
        JobHistory::where('employee_nik', $employee->nik)->forceDelete();

        JobHistory::create([
            'employee_nik' => $employee->nik,
            'jabatan' => 'Asisten Afdeling I',
            'unit_kerja' => 'Kebun Parindu',
            'status_penugasan' => Employee::STATUS_DEFINITIF,
            'level' => 'Karpim',
            'golongan' => 'IIIB/01',
            'tmt_awal' => '2023-01-01',
            'tmt_akhir' => '2024-12-31',
            'sumber' => JobHistory::SUMBER_BEZETTING,
            'is_applied' => true,
        ]);

        // Legacy evaluation with missing snapshot + wrong bidang_tugas, and one assessment with missing snapshot
        $legacyEval = Evaluation::create([
            'employee_nik' => $employee->nik,
            'tahun' => 2023,
            'sistem_kinerja' => 'SMKBK',
            'skor_smkbk_9box' => 90.0,
            'bidang_tugas' => 'UMU',
            'jabatan' => null,
            'unit_kerja' => null,
            'rm_level' => null,
        ]);
        $staleEval = Evaluation::create([
            'employee_nik' => $employee->nik,
            'tahun' => 2024,
            'sistem_kinerja' => 'SMKBK',
            'skor_smkbk_9box' => 88.0,
            'bidang_tugas' => 'KEU',
            'jabatan' => 'Jabatan Lama Keliru',
            'unit_kerja' => 'Unit Keliru',
            'rm_level' => 'RM-1',
        ]);
        $legacyAssess = EmployeeAssessment::create([
            'employee_nik' => $employee->nik,
            'tanggal_pelaksanaan' => '2024-06-15',
            'expired_at' => '2027-06-15',
            'skor' => 4.2,
            'kategori_hasil' => 'Disarankan',
        ]);

        $sync = new EvaluationSnapshotSyncService;

        // Dry run changes nothing
        $dry = $sync->sync(onlyMissing: false, dryRun: true, actor: $admin);
        $this->assertSame(2, $dry['evaluations_updated']);
        $this->assertSame(1, $dry['assessments_updated']);
        $this->assertNull($legacyEval->fresh()->jabatan);
        $this->assertDatabaseMissing('master_audit_logs', ['action' => 'evaluation.snapshots_synced']);

        // --only-missing updates only rows where jabatan is null
        $onlyMissing = $sync->sync(onlyMissing: true, dryRun: false, actor: $admin);
        $this->assertSame(1, $onlyMissing['evaluations_updated']);
        $this->assertSame(1, $onlyMissing['assessments_updated']);
        $this->assertSame('Asisten Afdeling I', $legacyEval->fresh()->jabatan);
        $this->assertSame('TAN', $legacyEval->fresh()->bidang_tugas);
        $this->assertSame('Jabatan Lama Keliru', $staleEval->fresh()->jabatan);
        $this->assertSame('Asisten Afdeling I', $legacyAssess->fresh()->jabatan);

        // Full sync fixes remaining stale row and records aggregate audit without NIK/name/scores
        $full = $sync->sync(onlyMissing: false, dryRun: false, actor: $admin);
        $this->assertSame(1, $full['evaluations_updated']);
        $this->assertSame(0, $full['assessments_updated']);
        $this->assertSame('Asisten Afdeling I', $staleEval->fresh()->jabatan);
        $this->assertSame('TAN', $staleEval->fresh()->bidang_tugas);

        // Idempotent: subsequent run makes 0 changes
        $repeat = $sync->sync(onlyMissing: false, dryRun: false, actor: $admin);
        $this->assertSame(0, $repeat['evaluations_updated']);
        $this->assertSame(0, $repeat['assessments_updated']);

        $audit = MasterAuditLog::where('action', 'evaluation.snapshots_synced')->latest('id')->firstOrFail();
        $encoded = json_encode($audit->toArray());
        $this->assertStringNotContainsString('13004853', $encoded);
        $this->assertStringNotContainsString('90.0', $encoded);

        // Scoped sync updates only specified NIKs and leaves other employees untouched
        $otherEmp = Employee::factory()->create([
            'nik' => '13009988',
            'jabatan' => 'Asisten Afdeling I',
            'unit_kerja' => 'Kebun Parindu',
            'tanggal_dalam_jabatan' => '2024-01-01',
        ]);
        $otherEval = Evaluation::create([
            'employee_nik' => $otherEmp->nik,
            'tahun' => 2024,
            'sistem_kinerja' => 'SMKBK',
            'skor_smkbk_9box' => 85.0,
            'jabatan' => null,
            'unit_kerja' => null,
            'rm_level' => null,
            'bidang_tugas' => null,
        ]);

        $scopedEmpty = $sync->sync(onlyMissing: true, dryRun: false, actor: $admin, nikScope: [$employee->nik]);
        $this->assertSame(0, $scopedEmpty['evaluations_updated']);
        $this->assertNull($otherEval->fresh()->jabatan);

        $scopedOther = $sync->sync(onlyMissing: true, dryRun: false, actor: $admin, nikScope: [$otherEmp->nik]);
        $this->assertSame(1, $scopedOther['evaluations_updated']);
        $this->assertSame('Asisten Afdeling I', $otherEval->fresh()->jabatan);
        $this->assertSame('TAN', $otherEval->fresh()->bidang_tugas);
    }
}
