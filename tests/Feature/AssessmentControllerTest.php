<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\EmployeeAssessment;
use App\Models\MasterAuditLog;
use App\Models\User;
use App\Support\HrisPermission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

/**
 * SUT: App\Http\Controllers\Admin\AssessmentController (simpan, ubah, hapus Riwayat Asesmen).
 */
class AssessmentControllerTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => 'kasubbag_sdm']);
        $this->employee = Employee::factory()->create([
            'jabatan' => 'Asisten Afdeling I',
            'unit_kerja' => 'Kebun Parindu',
            'tanggal_dalam_jabatan' => '2024-01-01',
        ]);
    }

    /** @param array<string, mixed> $overrides */
    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'employee_nik' => $this->employee->nik,
            'tanggal_pelaksanaan' => '2025-06-18',
            'expired_at' => '',
            'skor' => 3.85,
            'kategori_hasil' => 'Disarankan Dengan Pengembangan',
            'keterangan_kompetensi' => '14 Kompetensi',
            'lembaga_asesmen' => 'Assessment Center Holding Perkebunan',
        ];
    }

    public function test_non_admin_cannot_access_assessment_routes(): void
    {
        $this->post(route('admin.assessments.store'), $this->payload())->assertRedirect();
        $this->actingAs(User::factory()->create(['role' => 'user']))
            ->post(route('admin.assessments.store'), $this->payload())
            ->assertForbidden();
    }

    public function test_store_auto_calculates_three_year_expiry_and_audits_without_scores(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.assessments.store'), $this->payload())
            ->assertRedirect(route('admin.evaluations.index', ['tab' => 'asesmen']));

        $assessment = EmployeeAssessment::firstOrFail();
        $this->assertSame('2028-06-18', $assessment->expired_at?->toDateString());
        $this->assertSame('Asisten Afdeling I', $assessment->jabatan);
        $this->assertSame('Kebun Parindu', $assessment->unit_kerja);
        $this->assertSame('RM-3', $assessment->rm_level);

        $log = MasterAuditLog::where('action', 'assessment.created')->firstOrFail();
        $this->assertStringNotContainsString('3.85', json_encode($log->toArray()));
    }

    public function test_rejects_expired_before_execution_and_score_above_5(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.assessments.store'), $this->payload(['expired_at' => '2025-01-01']))
            ->assertSessionHasErrors('expired_at');

        $this->actingAs($this->admin)
            ->post(route('admin.assessments.store'), $this->payload(['skor' => 5.5]))
            ->assertSessionHasErrors('skor');
    }

    public function test_update_and_destroy_work_with_audit_trail(): void
    {
        $assessment = EmployeeAssessment::create([
            'employee_nik' => $this->employee->nik,
            'tanggal_pelaksanaan' => '2025-06-18',
            'expired_at' => '2028-06-18',
            'skor' => 3.5,
            'kategori_hasil' => 'Disarankan',
        ]);

        $this->actingAs($this->admin)
            ->put(route('admin.assessments.update', $assessment), $this->payload(['skor' => 4.1]))
            ->assertRedirect(route('admin.evaluations.index', ['tab' => 'asesmen']));

        $this->assertEquals(4.1, (float) $assessment->fresh()->skor);
        $this->assertDatabaseHas('master_audit_logs', ['action' => 'assessment.updated']);

        $this->actingAs($this->admin)
            ->delete(route('admin.assessments.destroy', $assessment), ['alasan' => 'Data asesmen duplikat'])
            ->assertRedirect(route('admin.evaluations.index', ['tab' => 'asesmen']));

        $this->assertModelMissing($assessment);
        $this->assertDatabaseHas('master_audit_logs', ['action' => 'assessment.deleted']);
    }

    public function test_show_page_renders_clean_detail_layout_semantic_result_badge_and_active_sidebar(): void
    {
        $assessment = EmployeeAssessment::create([
            'employee_nik' => $this->employee->nik,
            'tanggal_pelaksanaan' => '2025-06-18',
            'expired_at' => '2028-06-18',
            'jabatan' => 'Asisten Kebun Lama',
            'unit_kerja' => 'Kebun Gunung Emas',
            'rm_level' => 'RM-3',
            'skor' => 3.88,
            'kategori_hasil' => 'Tidak Disarankan',
            'keterangan_kompetensi' => 'Kompetensi Teknis Perkebunan',
        ]);

        $html = $this->actingAs($this->admin)
            ->get(route('admin.assessments.show', $assessment))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('bg-danger-100', $html);
        $this->assertStringContainsString('Tanggal Kedaluwarsa', $html);
        $this->assertStringNotContainsString('(Expired)', $html);
        $this->assertStringContainsString('Jabatan saat ini:', $html);
        $this->assertStringContainsString('Jabatan (Saat Asesmen)', $html);
        $this->assertStringContainsString('Unit Kerja (Saat Asesmen)', $html);
        $this->assertStringContainsString('Asisten Kebun Lama', $html);
        $this->assertStringContainsString('Kebun Gunung Emas', $html);
        $this->assertStringContainsString(route('admin.employees.show', $this->employee->nik), $html);
        $this->assertStringContainsString('<dl', $html);
        $this->assertMatchesRegularExpression('/href="'.preg_quote(route('admin.evaluations.index'), '/').'"[^>]*aria-current="page"/s', $html);
    }

    public function test_penilaian_manage_permission_is_required_for_write_routes(): void
    {
        $assessment = EmployeeAssessment::create([
            'employee_nik' => $this->employee->nik,
            'tanggal_pelaksanaan' => '2025-06-18',
            'expired_at' => '2028-06-18',
            'skor' => 3.88,
            'kategori_hasil' => 'Disarankan',
        ]);

        Gate::define(HrisPermission::PENILAIAN_MANAGE, fn () => false);

        $this->actingAs($this->admin)
            ->get(route('admin.assessments.show', $assessment))
            ->assertOk()
            ->assertDontSee('Ubah Asesmen');

        $this->actingAs($this->admin)->get(route('admin.assessments.create'))->assertForbidden();
        $this->actingAs($this->admin)->post(route('admin.assessments.store'), $this->payload())->assertForbidden();
        $this->actingAs($this->admin)->get(route('admin.assessments.edit', $assessment))->assertForbidden();
        $this->actingAs($this->admin)->put(route('admin.assessments.update', $assessment), $this->payload())->assertForbidden();
        $this->actingAs($this->admin)->delete(route('admin.assessments.destroy', $assessment), ['alasan' => 'Alasan lengkap penghapusan'])->assertForbidden();
    }

    public function test_store_accepts_expired_at_without_execution_date_and_rejects_empty_submission(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.assessments.store'), [
                'employee_nik' => $this->employee->nik,
                'tanggal_pelaksanaan' => '',
                'expired_at' => '2028-06-18',
                'skor' => 3.75,
                'kategori_hasil' => 'Disarankan',
            ])
            ->assertRedirect(route('admin.evaluations.index', ['tab' => 'asesmen']));

        $this->assertDatabaseCount('employee_assessments', 1);

        $this->actingAs($this->admin)
            ->post(route('admin.assessments.store'), [
                'employee_nik' => $this->employee->nik,
            ])
            ->assertSessionHasErrors('tanggal_pelaksanaan');

        $this->assertDatabaseCount('employee_assessments', 1);
    }
}
