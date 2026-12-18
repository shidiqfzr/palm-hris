<?php

namespace Tests\Feature;

use App\Exceptions\BezettingPeriodRuleViolationException;
use App\Models\BezettingPeriod;
use App\Models\BezettingPeriodRow;
use App\Models\Employee;
use App\Models\JobHistory;
use App\Models\MasterAuditLog;
use App\Models\Position;
use App\Models\StructureDecree;
use App\Models\User;
use App\Services\Bezetting\BezettingRecapService;
use App\Services\Structure\StructureDecreeService;
use App\Services\Structure\StructureReader;
use Carbon\Carbon;
use Database\Seeders\PositionUnitSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * SUT: App\Services\Bezetting\BezettingRecapService and Artisan command hris:bezetting-capture-period.
 */
class BezettingRecapServiceTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private BezettingRecapService $service;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-02 10:00:00');
        $this->admin = User::factory()->create(['name' => 'Admin SDM', 'role' => 'kabag_sdm']);
        $this->seed(PositionUnitSeeder::class);
        $this->service = app(BezettingRecapService::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_live_current_month_includes_active_karpim_karpel_and_concurrent_duties(): void
    {
        $karpim = Employee::factory()->create([
            'nik' => '10000001',
            'nama' => 'BUDI MANAGER',
            'jabatan' => 'Manajer',
            'unit_kerja' => 'Kebun Tajati',
            'level' => Employee::LEVEL_KARPIM,
            'rm_level' => 'RM-1',
            'golongan' => 'IVB/02',
            'tmt_bekerja' => '2010-01-01',
            'tanggal_dalam_jabatan' => '2026-01-01',
            'tmt_unit_kerja' => '2025-01-01',
            'tanggal_lahir' => '1978-05-10',
        ]);

        JobHistory::create([
            'employee_nik' => $karpim->nik,
            'jabatan' => 'Manajer',
            'unit_kerja' => 'Kebun Tabara',
            'status_penugasan' => Employee::STATUS_PLT,
            'level' => Employee::LEVEL_KARPIM,
            'tmt_awal' => '2026-10-01',
            'tmt_akhir' => null,
            'is_applied' => true,
            'sumber' => JobHistory::SUMBER_MUTASI,
        ]);

        Employee::factory()->create([
            'nik' => '10000002',
            'nama' => 'ANDI PELAKSANA',
            'jabatan' => 'Kerani SDM',
            'unit_kerja' => 'Bagian Sumber Daya Manusia',
            'level' => Employee::LEVEL_KARPEL,
            'rm_level' => 'RM-4',
            'golongan' => 'IIB/03',
            'tmt_bekerja' => '2020-02-01',
            'tanggal_dalam_jabatan' => '2024-01-01',
            'tmt_unit_kerja' => '2024-01-01',
            'tanggal_lahir' => '1990-01-01',
        ]);

        // Retired before current month -> excluded
        Employee::factory()->create([
            'nik' => '10000003',
            'nama' => 'PENSIUN LAMA',
            'jabatan' => 'Asisten Afdeling I',
            'unit_kerja' => 'Kebun Tajati',
            'level' => Employee::LEVEL_KARPIM,
            'tmt_bekerja' => '1995-01-01',
            'tanggal_berhenti' => '2026-10-01',
            'alasan_berhenti' => Employee::ALASAN_PENSIUN,
        ]);

        // Not yet hired in Dec 2026 -> excluded
        Employee::factory()->create([
            'nik' => '10000004',
            'nama' => 'CALON MASA DEPAN',
            'jabatan' => 'Asisten Afdeling I',
            'unit_kerja' => 'Kebun Tajati',
            'level' => Employee::LEVEL_KARPIM,
            'tmt_bekerja' => '2027-01-01',
        ]);

        $recap = $this->service->recap(2026, 12);

        $this->assertSame('live', $recap['meta']['state']);
        $this->assertSame(2, $recap['kpi']['total']);
        $this->assertSame(1, $recap['kpi']['karpim']);
        $this->assertSame(1, $recap['kpi']['karpel']);
        $this->assertSame(1, $recap['kpi']['rangkap']);

        $niks = array_column($recap['rows'], 'nik');
        $this->assertSame(['10000002', '10000001'], $niks); // Regional Office sorts before Wilayah Kaltim

        $budi = collect($recap['rows'])->firstWhere('nik', '10000001');
        $this->assertSame('[Plt] Manajer — Kebun Tabara', $budi['tugas_rangkap']);
        $this->assertSame('TAN', $budi['bidang']);
    }

    public function test_historical_month_reconstructs_strictly_from_job_histories_without_fabricating_missing_history(): void
    {
        // Employee promoted in Mar 2026, with historical row for 2025, and NO history for 2023.
        $emp = Employee::factory()->create([
            'nik' => '20000001',
            'nama' => 'CITRA HISTORIS',
            'jabatan' => 'Kepala Bagian Tanaman',
            'unit_kerja' => 'Bagian Tanaman',
            'level' => Employee::LEVEL_KARPIM,
            'rm_level' => 'RM-1',
            'golongan' => 'IVA/01',
            'tmt_bekerja' => '2015-01-01',
            'tanggal_dalam_jabatan' => '2026-03-01',
            'tmt_unit_kerja' => '2026-03-01',
            'tanggal_lahir' => '1970-12-15', // BUP 2027-01-01 -> Menjelang Pensiun in Nov 2026 (2 mos away), Aktif in Oct 2025
        ]);

        JobHistory::create([
            'employee_nik' => $emp->nik,
            'jabatan' => 'Asisten Afdeling I',
            'unit_kerja' => 'Kebun Tajati',
            'status_penugasan' => Employee::STATUS_DEFINITIF,
            'level' => Employee::LEVEL_KARPIM,
            'golongan' => 'IIIC/04',
            'tmt_awal' => '2024-06-01',
            'tmt_akhir' => '2026-02-28',
            'is_applied' => true,
            'sumber' => JobHistory::SUMBER_BEZETTING,
        ]);

        // Employee who retired in Dec 2025: still active as of Oct 2025!
        $retiredLater = Employee::factory()->create([
            'nik' => '20000002',
            'nama' => 'PURNA DESEMBER',
            'jabatan' => 'Manajer',
            'unit_kerja' => 'Kebun Tajati',
            'level' => Employee::LEVEL_KARPIM,
            'rm_level' => 'RM-1',
            'golongan' => 'IVB/03',
            'tmt_bekerja' => '2000-01-01',
            'tanggal_dalam_jabatan' => '2025-01-01',
            'tmt_unit_kerja' => '2025-01-01',
            'tanggal_lahir' => '1969-12-01',
            'tanggal_berhenti' => '2025-12-01',
            'alasan_berhenti' => Employee::ALASAN_PENSIUN,
        ]);
        // Ensure active row created by observer covers Oct 2025 cleanly
        JobHistory::where('employee_nik', $retiredLater->nik)->update([
            'tmt_awal' => '2025-01-01',
            'tmt_akhir' => '2025-11-30',
        ]);

        // Oct 2025: both employees have history covering 2025-10-31
        $oct2025 = $this->service->recap(2025, 10);
        $this->assertSame('unclosed', $oct2025['meta']['state']);
        $this->assertSame(0, $oct2025['meta']['missing_history_count']);
        $this->assertSame(2, $oct2025['kpi']['total']);

        $citraOct = collect($oct2025['rows'])->firstWhere('nik', '20000001');
        $this->assertSame('Asisten Afdeling I', $citraOct['jabatan']);
        $this->assertSame('Kebun Tajati', $citraOct['unit_kerja']);
        $this->assertSame('IIIC/04', $citraOct['golongan']);
        $this->assertSame('RM-3', $citraOct['rm_level']);
        $this->assertSame('Aktif', $citraOct['status_kepegawaian']);

        // Nov 2026: Citra is Menjelang Pensiun (BUP 2027-01-01), Purna Desember already retired
        $nov2026 = $this->service->recap(2026, 11);
        $this->assertSame(1, $nov2026['kpi']['total']);
        $this->assertSame(1, $nov2026['kpi']['menjelang_pensiun']);
        $this->assertSame('Menjelang Pensiun', $nov2026['rows'][0]['status_kepegawaian']);

        // Dec 2023: neither employee has job_histories covering 2023-12-31 -> NOT fabricated!
        $dec2023 = $this->service->recap(2023, 12);
        $this->assertSame(0, $dec2023['kpi']['total']);
        $this->assertSame(2, $dec2023['meta']['missing_history_count']);
    }

    public function test_canonical_sorting_unit_summary_and_monthly_movements(): void
    {
        // Two employees in Kebun Tajati (Wilayah Kaltim), one in Bagian Tanaman (Regional Office)
        Employee::factory()->create([
            'nik' => '30000001',
            'nama' => 'ZAKI GOL RENDAH',
            'jabatan' => 'Asisten Afdeling I',
            'unit_kerja' => 'Kebun Tajati',
            'level' => Employee::LEVEL_KARPIM,
            'rm_level' => 'RM-3',
            'golongan' => 'IIIA/01',
            'tmt_bekerja' => '2026-12-01', // Masuk in Dec 2026
            'tanggal_dalam_jabatan' => '2026-12-01',
        ]);

        Employee::factory()->create([
            'nik' => '30000002',
            'nama' => 'ABU GOL TINGGI',
            'jabatan' => 'Asisten Afdeling II',
            'unit_kerja' => 'Kebun Tajati',
            'level' => Employee::LEVEL_KARPIM,
            'rm_level' => 'RM-3',
            'golongan' => 'IIIB/02',
            'tmt_bekerja' => '2018-01-01',
            'tanggal_dalam_jabatan' => '2026-12-01',
        ]);
        JobHistory::where('employee_nik', '30000002')->update(['sumber' => JobHistory::SUMBER_MUTASI]);

        Employee::factory()->create([
            'nik' => '30000003',
            'nama' => 'KABAG PUSAT',
            'jabatan' => 'Kepala Bagian Tanaman',
            'unit_kerja' => 'Bagian Tanaman',
            'level' => Employee::LEVEL_KARPIM,
            'rm_level' => 'RM-1',
            'golongan' => 'IVC/01',
            'tmt_bekerja' => '2012-01-01',
            'tanggal_dalam_jabatan' => '2024-01-01',
        ]);

        // Employee exiting in Dec 2026
        Employee::factory()->create([
            'nik' => '30000004',
            'nama' => 'KELUAR DESEMBER',
            'jabatan' => 'Manajer',
            'unit_kerja' => 'Kebun Tajati',
            'level' => Employee::LEVEL_KARPIM,
            'tmt_bekerja' => '1999-01-01',
            'tanggal_berhenti' => '2026-12-01',
            'alasan_berhenti' => Employee::ALASAN_PENSIUN,
        ]);

        $recap = $this->service->recap(2026, 12);

        // Order: Regional Office (30000003), then Kaltim IIIB/02 (30000002), then Kaltim IIIA/01 (30000001)
        $this->assertSame(['30000003', '30000002', '30000001'], array_column($recap['rows'], 'nik'));

        $this->assertSame(['masuk' => 1, 'mutasi' => 1, 'keluar' => 1], $recap['kpi']['dinamika']);

        $grand = $recap['unit_summary']['grand_total'];
        $this->assertSame(1, $grand['rm1']);
        $this->assertSame(2, $grand['rm3']);
        $this->assertSame(3, $grand['karpim']);
        $this->assertSame(3, $grand['tan']);
        $this->assertSame(3, $grand['total']);
    }

    public function test_period_capture_close_reopen_governance_and_uu_pdp_audit_minimization(): void
    {
        $emp = Employee::factory()->create([
            'nik' => '40000001',
            'nama' => 'RAHASIA PRIBADI',
            'jabatan' => 'Manajer',
            'unit_kerja' => 'Kebun Tajati',
            'level' => Employee::LEVEL_KARPIM,
            'rm_level' => 'RM-1',
            'golongan' => 'IVB/02',
            'tmt_bekerja' => '2015-01-01',
            'tanggal_dalam_jabatan' => '2025-01-01',
            'tmt_unit_kerja' => '2025-01-01',
            'tanggal_lahir' => '1980-05-05',
        ]);

        // Cannot capture current month
        try {
            $this->service->capture(2026, 12, $this->admin);
            $this->fail('Expected current month capture to be refused.');
        } catch (BezettingPeriodRuleViolationException $e) {
            $this->assertStringContainsString('belum dapat direkam', $e->getMessage());
        }

        // Capture Nov 2026 draft
        $draft = $this->service->capture(2026, 11, $this->admin);
        $this->assertSame(BezettingPeriod::STATUS_DRAFT, $draft->status);
        $this->assertSame(1, $draft->revision);

        // UU PDP: snapshot row does not duplicate nama or tanggal_lahir
        $row = BezettingPeriodRow::where('bezetting_period_id', $draft->id)->first();
        $this->assertNotNull($row);
        $this->assertSame($emp->nik, $row->employee_nik);
        $this->assertArrayNotHasKey('nama', $row->getAttributes());
        $this->assertArrayNotHasKey('tanggal_lahir', $row->getAttributes());

        // Stale expectedCapturedAt is rejected on close
        try {
            $this->service->close(2026, 11, 'OK', $this->admin, '2026-11-01 00:00:00');
            $this->fail('Expected stale captured_at check to fail.');
        } catch (BezettingPeriodRuleViolationException $e) {
            $this->assertStringContainsString('telah diperbarui', $e->getMessage());
        }

        // Close with matching expectedCapturedAt
        $closed = $this->service->close(
            2026,
            11,
            'Disetujui rapat SDM',
            $this->admin,
            $draft->captured_at->format('Y-m-d H:i:s')
        );
        $this->assertSame(BezettingPeriod::STATUS_CLOSED, $closed->status);
        $this->assertSame('Disetujui rapat SDM', $closed->close_note);

        // Cannot re-capture while closed
        try {
            $this->service->capture(2026, 11, $this->admin);
            $this->fail('Expected re-capture on closed period to be refused.');
        } catch (BezettingPeriodRuleViolationException $e) {
            $this->assertStringContainsString('sudah ditutup', $e->getMessage());
        }

        // Reopen requires >= 10 chars reason
        try {
            $this->service->reopen(2026, 11, 'pendek', $this->admin);
            $this->fail('Expected short reopen reason to be refused.');
        } catch (BezettingPeriodRuleViolationException $e) {
            $this->assertStringContainsString('minimal 10 karakter', $e->getMessage());
        }

        $reopened = $this->service->reopen(2026, 11, 'Koreksi mutasi susulan bulan November', $this->admin);
        $this->assertSame(BezettingPeriod::STATUS_DRAFT, $reopened->status);
        $this->assertSame(2, $reopened->revision);
        $this->assertNull($reopened->closed_at);

        // Verify audit logs contain zero NIKs or personal names
        $logs = MasterAuditLog::where('entity_type', 'bezetting_period')->get();
        $this->assertCount(3, $logs);
        $serialized = json_encode($logs->toArray());
        $this->assertStringNotContainsString('40000001', (string) $serialized);
        $this->assertStringNotContainsString('RAHASIA PRIBADI', (string) $serialized);
    }

    public function test_capture_command_captures_previous_month_skips_closed_and_is_scheduled_monthly(): void
    {
        Carbon::setTestNow('2026-12-01 01:15:00');

        Employee::factory()->create([
            'nik' => '50000001',
            'nama' => 'PESERTA JADWAL',
            'jabatan' => 'Manajer',
            'unit_kerja' => 'Kebun Tajati',
            'level' => Employee::LEVEL_KARPIM,
            'tmt_bekerja' => '2020-01-01',
            'tanggal_dalam_jabatan' => '2025-01-01',
        ]);

        $this->artisan('hris:bezetting-capture-period')
            ->expectsOutputToContain('Draf rekap Bezetting Nov 2026 direkam.')
            ->assertExitCode(0);

        $period = $this->service->find(2026, 11);
        $this->assertNotNull($period);
        $this->assertSame(BezettingPeriod::STATUS_DRAFT, $period->status);
        $this->assertNull($period->captured_by);

        $this->service->close(2026, 11, null, $this->admin);

        $this->artisan('hris:bezetting-capture-period')
            ->expectsOutputToContain('Periode Bezetting Nov 2026 sudah ditutup; dilewati.')
            ->assertExitCode(0);

        $event = collect(app(Schedule::class)->events())
            ->first(fn ($e) => str_contains((string) $e->command, 'hris:bezetting-capture-period'));

        $this->assertNotNull($event);
        $this->assertSame('15 1 1 * *', $event->expression);
    }

    public function test_recap_avoids_n_plus_one_queries_handles_sole_data_awal_plt_and_filters_rm_and_bup(): void
    {
        // Sole open data_awal Plt row matching primary position should NOT duplicate as tugas_rangkap in live month
        $pltPrimary = Employee::factory()->create([
            'nik' => '51000001',
            'nama' => 'PLT PRIMARY',
            'jabatan' => 'Manajer',
            'unit_kerja' => 'Kebun Tajati',
            'level' => Employee::LEVEL_KARPIM,
            'rm_level' => 'RM-1',
            'status_penugasan' => Employee::STATUS_PLT,
            'tmt_bekerja' => '2015-01-01',
            'tanggal_dalam_jabatan' => '2025-08-01',
            'tanggal_lahir' => '1980-05-05',
        ]);

        // Employee past BUP in Dec 2026
        Employee::factory()->create([
            'nik' => '51000002',
            'nama' => 'LEWAT BUP',
            'jabatan' => 'Asisten Afdeling I',
            'unit_kerja' => 'Kebun Tajati',
            'level' => Employee::LEVEL_KARPIM,
            'rm_level' => 'RM-3',
            'tmt_bekerja' => '2000-01-01',
            'tanggal_dalam_jabatan' => '2024-01-01',
            'tanggal_lahir' => '1970-11-10', // BUP 2026-11-01 -> Melewati BUP in Dec 2026
        ]);

        Employee::factory()->create([
            'nik' => '51000003',
            'nama' => 'KASUBAG RM2',
            'jabatan' => 'Kasubag Tanaman',
            'unit_kerja' => 'Bagian Tanaman',
            'level' => Employee::LEVEL_KARPIM,
            'rm_level' => 'RM-2',
            'tmt_bekerja' => '2016-01-01',
            'tanggal_dalam_jabatan' => '2025-01-01',
            'tanggal_lahir' => '1985-03-03',
        ]);

        // Warm Position cache first so we measure recap() query efficiency cleanly
        Position::getAllCached();

        DB::flushQueryLog();
        DB::enableQueryLog();
        $live = $this->service->recap(2026, 12);
        $queryCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertLessThanOrEqual(10, $queryCount, 'Expected constant query count without per-employee N+1 cache/DB queries.');
        $this->assertSame(0, $live['kpi']['rangkap']);
        $this->assertSame(1, $live['kpi']['bup']);

        $pltRow = collect($live['rows'])->firstWhere('nik', $pltPrimary->nik);
        $this->assertNull($pltRow['tugas_rangkap']);
        $this->assertSame(Employee::STATUS_PLT, $pltRow['status_penugasan']);

        $bupFiltered = $this->service->recap(2026, 12, ['status_khusus' => 'bup']);
        $this->assertCount(1, $bupFiltered['rows']);
        $this->assertSame('51000002', $bupFiltered['rows'][0]['nik']);

        $rmFiltered = $this->service->recap(2026, 12, ['rm_level' => 'RM-2']);
        $this->assertCount(1, $rmFiltered['rows']);
        $this->assertSame('51000003', $rmFiltered['rows'][0]['nik']);
    }

    public function test_service_rbac_length_bounds_freeze_before_structure_decree_and_shared_domain_helpers(): void
    {
        Employee::factory()->create([
            'nik' => '52000001',
            'nama' => 'UJI TATA KELOLA',
            'jabatan' => 'Manajer',
            'unit_kerja' => 'Kebun Tajati',
            'level' => Employee::LEVEL_KARPIM,
            'rm_level' => 'RM-1',
            'tmt_bekerja' => '2018-01-01',
            'tanggal_dalam_jabatan' => '2025-01-01',
        ]);

        // 1. Service-level RBAC refuses non-admin users on capture, close, and reopen
        $regularUser = User::factory()->create(['role' => 'user']);
        foreach ([
            fn () => $this->service->capture(2026, 11, $regularUser),
            fn () => $this->service->close(2026, 11, null, $regularUser),
            fn () => $this->service->reopen(2026, 11, 'Alasan cukup panjang untuk buka kembali', $regularUser),
        ] as $call) {
            try {
                $call();
                $this->fail('Expected AuthorizationException for unauthorized user.');
            } catch (AuthorizationException $e) {
                $this->assertStringContainsString('tidak memiliki izin', $e->getMessage());
            }
        }

        // 2. Max-length bounds enforced on close note and reopen reason (> 500 chars)
        $draft = $this->service->capture(2026, 11, $this->admin);
        try {
            $this->service->close(2026, 11, str_repeat('a', 501), $this->admin);
            $this->fail('Expected over-limit close note to be rejected.');
        } catch (BezettingPeriodRuleViolationException $e) {
            $this->assertStringContainsString('maksimal 500 karakter', $e->getMessage());
        }

        $this->service->close(2026, 11, 'OK', $this->admin, $draft->captured_at?->format('Y-m-d H:i:s'));
        try {
            $this->service->reopen(2026, 11, str_repeat('b', 501), $this->admin);
            $this->fail('Expected over-limit reopen reason to be rejected.');
        } catch (BezettingPeriodRuleViolationException $e) {
            $this->assertStringContainsString('maksimal 500 karakter', $e->getMessage());
        }

        // 3. freezeBefore freezes prior month on SK apply and leaves closed / same-day periods untouched
        $this->service->capture(2026, 9, $this->admin);
        $this->service->close(2026, 9, 'Tutup September', $this->admin);
        $this->assertNull($this->service->freezeBefore(Carbon::parse('2026-10-01'), null));

        $snapshot = app(StructureReader::class)->current();
        $snapshot['units']['Kebun Tajati']['positions']['Manajer']['kuota'] = 2;
        $decree = StructureDecree::create([
            'sk_number' => 'SK/001/BEZ/2026',
            'title' => 'Penyesuaian Kuota',
            'sk_date' => '2026-11-01',
            'effective_date' => '2026-11-01',
            'status' => StructureDecree::STATUS_APPROVED,
            'source_path' => 'inline.xlsx',
            'source_sha256' => str_repeat('c', 64),
            'target' => $snapshot,
            'diff' => ['added_units' => [], 'removed_units' => [], 'added_positions' => [], 'removed_positions' => [], 'changed_quotas' => [['unit' => 'Kebun Tajati', 'jabatan' => 'Manajer', 'old' => 1, 'new' => 2]], 'changed_levels' => [], 'renamed_units' => []],
            'unit_mapping' => [],
            'submitted_by' => $this->admin->id,
            'decided_by' => $this->admin->id,
            'decided_at' => now(),
        ]);

        app(StructureDecreeService::class)->apply($decree);
        $octPeriod = $this->service->find(2026, 10);
        $this->assertNotNull($octPeriod);
        $this->assertSame(BezettingPeriod::STATUS_DRAFT, $octPeriod->status);

        // 4. UU PDP filter audit sanitizer strips raw search text & shared model helpers match domain order
        $auditFilters = BezettingRecapService::sanitizeFiltersForAudit([
            'level' => Employee::LEVEL_KARPIM,
            'search' => '52000001 UJI TATA KELOLA',
        ]);
        $this->assertSame([
            'level' => Employee::LEVEL_KARPIM,
            'pencarian_aktif' => true,
        ], $auditFilters);

        $this->assertSame(1, Position::rmRank('RM-1'));
        $this->assertSame(7, Position::rmRank('RM-7'));
        $this->assertSame(99, Position::rmRank(null));

        $this->assertSame('Pjs', Employee::assignmentStatusBadge(Employee::STATUS_PJS));
        $this->assertSame(Employee::STATUS_PLT, Employee::assignmentStatusBadge(Employee::STATUS_PLT));

        $pltRow = new JobHistory(['status_penugasan' => Employee::STATUS_PLT, 'sumber' => JobHistory::SUMBER_MUTASI]);
        $definitifRow = new JobHistory(['status_penugasan' => Employee::STATUS_DEFINITIF, 'sumber' => JobHistory::SUMBER_MUTASI]);
        $this->assertTrue($pltRow->isConcurrent());
        $this->assertFalse($definitifRow->isConcurrent());
    }

    public function test_ckp_transitional_employees_appear_in_karpim_recap_filter_with_ckp_flag_and_snapshot(): void
    {
        $ckp = Employee::factory()->create([
            'nik' => '10000099',
            'nama' => 'CALON PIMPINAN CKP',
            'jabatan' => 'Calon Karyawan Pimpinan (CKP)',
            'unit_kerja' => 'Kebun Tajati',
            'level' => Employee::LEVEL_KARPIM,
            'rm_level' => 'RM-3',
            'jalur_masuk' => 'CKP',
            'tmt_bekerja' => '2024-01-01',
            'tanggal_dalam_jabatan' => '2026-06-01',
            'tmt_unit_kerja' => '2026-06-01',
        ]);

        // Live month: CKP appears under Karpim filter, under status_khusus = ckp, and without overflow badge
        $karpimRecap = $this->service->recap(2026, 12, ['level' => Employee::LEVEL_KARPIM]);
        $this->assertCount(1, $karpimRecap['rows']);
        $row = $karpimRecap['rows'][0];
        $this->assertSame($ckp->nik, $row['nik']);
        $this->assertTrue($row['is_ckp']);
        $this->assertFalse($row['is_overflow']);

        $ckpFiltered = $this->service->recap(2026, 12, ['status_khusus' => 'ckp']);
        $this->assertCount(1, $ckpFiltered['rows']);

        // Snapshot capture persists is_ckp flag and keeps it visible under Karpim filter
        $period = $this->service->capture(2026, 11, $this->admin);
        $storedRow = BezettingPeriodRow::where('bezetting_period_id', $period->id)
            ->where('employee_nik', $ckp->nik)
            ->firstOrFail();
        $this->assertTrue($storedRow->is_ckp);

        $snapshotRecap = $this->service->recap(2026, 11, ['level' => Employee::LEVEL_KARPIM]);
        $this->assertCount(1, $snapshotRecap['rows']);
        $this->assertTrue($snapshotRecap['rows'][0]['is_ckp']);
    }
}
