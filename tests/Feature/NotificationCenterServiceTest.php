<?php

namespace Tests\Feature;

use App\Models\BezettingBackfillRun;
use App\Models\Employee;
use App\Models\EmployeeImportLog;
use App\Models\MutasiChainProposal;
use App\Models\StructureDecree;
use App\Models\User;
use App\Services\NotificationCenterService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * SUT: App\Services\NotificationCenterService (butir pemberitahuan dihitung dari data, bukan angka tetap).
 */
class NotificationCenterServiceTest extends TestCase
{
    use RefreshDatabase;

    private function keys(User $user): array
    {
        return array_column(app(NotificationCenterService::class)->itemsFor($user), 'key');
    }

    public function test_it_is_empty_when_nothing_needs_action(): void
    {
        $kabag = User::factory()->create(['role' => 'kabag_sdm']);

        $this->assertSame([], app(NotificationCenterService::class)->itemsFor($kabag));
        $this->assertSame(0, app(NotificationCenterService::class)->totalFor($kabag));
    }

    public function test_pending_imports_are_counted_and_other_statuses_are_ignored(): void
    {
        $kabag = User::factory()->create(['role' => 'kabag_sdm']);
        EmployeeImportLog::create(['file_name' => 'a.xlsx', 'user_name' => 'X', 'status' => EmployeeImportLog::STATUS_PENDING, 'total_rows' => 1]);
        EmployeeImportLog::create(['file_name' => 'b.xlsx', 'user_name' => 'X', 'status' => EmployeeImportLog::STATUS_PENDING, 'total_rows' => 1]);
        EmployeeImportLog::create(['file_name' => 'c.xlsx', 'user_name' => 'X', 'status' => EmployeeImportLog::STATUS_COMPLETED, 'total_rows' => 1]);

        $item = app(NotificationCenterService::class)->itemsFor($kabag)[0];

        $this->assertSame('import', $item['key']);
        $this->assertSame(2, $item['count']);
        $this->assertStringContainsString('status=pending', $item['url']);
    }

    public function test_pending_proposals_are_shown_only_to_users_who_may_approve_them(): void
    {
        $maker = User::factory()->create(['role' => 'kasubbag_sdm']);
        $checker = User::factory()->create(['role' => 'kabag_sdm']);
        $staff = User::factory()->create(['role' => 'user']);
        MutasiChainProposal::unguard();
        MutasiChainProposal::create(['status' => MutasiChainProposal::STATUS_PENDING, 'created_by' => $maker->id, 'payload' => [], 'participant_count' => 2]);
        MutasiChainProposal::reguard();

        $this->assertContains('usulan', $this->keys($checker));
        $this->assertNotContains('usulan', $this->keys($maker));
        $this->assertNotContains('usulan', $this->keys($staff));
    }

    public function test_submitted_decrees_are_shown_to_approvers_and_stale_or_failed_ones_need_attention(): void
    {
        $maker = User::factory()->create(['role' => 'kasubbag_sdm']);
        $checker = User::factory()->create(['role' => 'kabag_sdm']);
        $staff = User::factory()->create(['role' => 'user']);
        $decree = fn (string $number, string $status) => StructureDecree::create(['sk_number' => $number, 'title' => 'SK', 'sk_date' => '2026-09-01', 'effective_date' => '2026-09-01', 'status' => $status, 'source_path' => 'x', 'source_sha256' => str_repeat('a', 64)]);

        $this->assertNotContains('sk-struktur', $this->keys($checker));

        $submitted = $decree('A/1', StructureDecree::STATUS_SUBMITTED);
        $item = collect(app(NotificationCenterService::class)->itemsFor($checker))->firstWhere('key', 'sk-struktur');
        $this->assertSame(1, $item['count']);
        $this->assertSame(route('admin.master.sk.show', $submitted), $item['url']);
        $this->assertNotContains('sk-struktur', $this->keys($maker));
        $this->assertNotContains('sk-struktur', $this->keys($staff));

        $submitted->update(['status' => StructureDecree::STATUS_STALE]);
        $this->assertContains('sk-struktur-tindakan', $this->keys($maker));
        $this->assertNotContains('sk-struktur-tindakan', $this->keys($checker));
        $submitted->update(['status' => StructureDecree::STATUS_FAILED]);
        $this->assertContains('sk-struktur-tindakan', $this->keys($maker));
        $this->assertNotContains('sk-struktur-tindakan', $this->keys($staff));
    }

    public function test_only_employees_approaching_pension_within_the_warning_window_are_counted(): void
    {
        $kabag = User::factory()->create(['role' => 'kabag_sdm']);
        Employee::factory()->create(['tanggal_pensiun' => today()->addMonths(2)]);
        Employee::factory()->create(['tanggal_pensiun' => today()->addMonths(12)]);
        Employee::factory()->create(['tanggal_pensiun' => today()->subMonth()]);

        $pensiun = collect(app(NotificationCenterService::class)->itemsFor($kabag))->firstWhere('key', 'menjelang-pensiun');

        $this->assertSame(1, $pensiun['count']);
    }

    public function test_pending_bezetting_runs_notify_other_import_admins_only(): void
    {
        $maker = User::factory()->create(['role' => 'kasubbag_sdm']);
        $checker = User::factory()->create(['role' => 'kabag_sdm']);
        $staff = User::factory()->create(['role' => 'user']);

        $run = BezettingBackfillRun::create([
            'status' => BezettingBackfillRun::STATUS_PENDING,
            'maker_id' => $maker->id,
            'maker_name' => $maker->name,
            'files' => [],
            'period_from' => '2026-01',
            'period_to' => '2026-10',
        ]);

        $this->assertNotContains('rekonstruksi-bezetting', $this->keys($maker));
        $this->assertNotContains('rekonstruksi-bezetting', $this->keys($staff));
        $item = collect(app(NotificationCenterService::class)->itemsFor($checker))->firstWhere('key', 'rekonstruksi-bezetting');
        $this->assertSame(1, $item['count']);
        $this->assertSame(route('admin.employees.bezetting.show', $run), $item['url']);
    }

    public function test_pending_mutasi_proposal_notifications_reflect_single_chain_and_mixed_types(): void
    {
        $maker = User::factory()->create(['role' => 'kasubbag_sdm']);
        $checker = User::factory()->create(['role' => 'kabag_sdm']);
        $service = app(NotificationCenterService::class);

        MutasiChainProposal::unguard();
        $single = MutasiChainProposal::create([
            'type' => MutasiChainProposal::TYPE_SINGLE,
            'status' => MutasiChainProposal::STATUS_PENDING,
            'created_by' => $maker->id,
            'payload' => [],
            'participant_count' => 1,
        ]);
        MutasiChainProposal::reguard();

        $singleItem = collect($service->itemsFor($checker))->firstWhere('key', 'usulan');
        $this->assertSame('Usulan Mutasi Menunggu Persetujuan', $singleItem['title']);
        $this->assertSame('1 usulan mutasi tunggal menunggu keputusan Anda.', $singleItem['detail']);
        $this->assertSame('fas fa-file-signature', $singleItem['icon']);

        MutasiChainProposal::unguard();
        MutasiChainProposal::create([
            'type' => MutasiChainProposal::TYPE_CHAIN,
            'status' => MutasiChainProposal::STATUS_PENDING,
            'created_by' => $maker->id,
            'payload' => [],
            'participant_count' => 2,
        ]);
        MutasiChainProposal::reguard();

        $mixedItem = collect($service->itemsFor($checker))->firstWhere('key', 'usulan');
        $this->assertSame('Usulan Mutasi Menunggu Persetujuan', $mixedItem['title']);
        $this->assertSame('2 usulan (1 tunggal, 1 berantai) menunggu keputusan Anda.', $mixedItem['detail']);

        $single->delete();
        $chainOnlyItem = collect($service->itemsFor($checker))->firstWhere('key', 'usulan');
        $this->assertSame('Usulan Mutasi Menunggu Persetujuan', $chainOnlyItem['title']);
        $this->assertSame('1 usulan mutasi berantai menunggu keputusan Anda.', $chainOnlyItem['detail']);
    }
}
