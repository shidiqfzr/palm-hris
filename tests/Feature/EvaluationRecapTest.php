<?php

namespace Tests\Feature;

use App\Exports\EvaluationsExport;
use App\Livewire\Admin\EvaluationIndexTable;
use App\Livewire\Admin\EvaluationRecap;
use App\Models\Employee;
use App\Models\EmployeeAssessment;
use App\Models\Evaluation;
use App\Models\MasterAuditLog;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use Tests\TestCase;

/**
 * SUT: App\Livewire\Admin\EvaluationRecap dan endpoint ekspor rekapitulasi penilaian & matriks 9-Box.
 */
class EvaluationRecapTest extends TestCase
{
    use RefreshDatabase;

    private User $kabag;

    private User $kasubbag;

    protected function setUp(): void
    {
        parent::setUp();

        $this->kabag = User::factory()->create(['role' => 'kabag_sdm']);
        $this->kasubbag = User::factory()->create(['role' => 'kasubbag_sdm']);
    }

    public function test_non_hr_user_is_refused_from_recap_component_and_export(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        Livewire::actingAs($user)->test(EvaluationRecap::class)->assertForbidden();

        $this->actingAs($user)
            ->get(route('admin.evaluations.recap.export', ['year' => 2025]))
            ->assertForbidden();
    }

    public function test_hr_portal_users_can_view_9box_matrix_switch_to_compliance_and_filter(): void
    {
        $emp = Employee::factory()->create([
            'nik' => '13005511',
            'nama' => 'Budi Talenta',
            'level' => Employee::LEVEL_KARPIM,
            'rm_level' => 'RM-1',
            'jabatan' => 'Manajer Kebun',
            'unit_kerja' => 'Kebun Parindu',
        ]);

        Evaluation::create([
            'employee_nik' => $emp->nik,
            'tahun' => 2025,
            'sistem_kinerja' => 'APMS',
            'skor_smkbk_9box' => 104.50,
            'performance_rating' => 'Outstanding',
            'skor_cli_9box' => 91.0,
            'kategori_9box' => 'High Potential',
            'bidang_tugas' => 'TAN',
            'rm_level' => 'RM-1',
        ]);

        // Tambah 1 karyawan Karpim yang skor CLI-nya kosong -> harus memicu banner N/A
        $naEmp = Employee::factory()->create([
            'nik' => '13005599',
            'nama' => 'Sari Belum CLI',
            'level' => Employee::LEVEL_KARPIM,
            'rm_level' => 'RM-2',
            'jabatan' => 'Asisten Kepala Tanaman',
            'unit_kerja' => 'Kebun Parindu',
        ]);

        Evaluation::create([
            'employee_nik' => $naEmp->nik,
            'tahun' => 2025,
            'sistem_kinerja' => 'APMS',
            'skor_smkbk_9box' => 88.00,
            'performance_rating' => 'Above Target',
            'skor_cli_9box' => null,
            'kategori_9box' => null,
            'bidang_tugas' => 'TAN',
            'rm_level' => 'RM-2',
        ]);

        EmployeeAssessment::create([
            'employee_nik' => $emp->nik,
            'tanggal_pelaksanaan' => now()->subMonths(4)->toDateString(),
            'expired_at' => now()->addYears(2)->toDateString(),
            'skor' => 4.20,
            'kategori_hasil' => 'Disarankan',
        ]);

        Livewire::actingAs($this->kabag)
            ->test(EvaluationRecap::class)
            ->set('year', 2025)
            ->assertSee('Matriks Talenta 9-Box (2025)')
            ->assertSee('Kotak I')
            ->assertSee('High Potential')
            ->assertDontSee('Tidak Digunakan')
            ->assertSee('evaluasi berstatus N/A')
            ->assertSee('96,25')
            ->set('rmLevel', 'RM-1')
            ->assertSee('rm=RM-1', false)
            ->assertSee('bidang=', false)
            ->set('rmLevel', 'RM-INVALID')
            ->assertSet('rmLevel', '')
            ->call('setView', 'asesmen')
            ->assertSet('view', 'asesmen')
            ->assertSee('Matriks Kepatuhan Asesmen Kompetensi Karpim')
            ->assertSee('Budi Talenta')
            ->assertSee('*****511')
            ->assertDontSee('>13005511<', false)
            ->set('assessRm', 'RM-3')
            ->assertDontSee('Budi Talenta')
            ->set('assessRm', 'RM-INVALID')
            ->assertSet('assessRm', '')
            ->set('assessStatus', 'INVALID')
            ->assertSet('assessStatus', '')
            ->set('search', 'Budi')
            ->assertSee('<mark', false)
            ->call('resetAssessFilters')
            ->assertSee('Budi Talenta');

        Livewire::actingAs($this->kabag)
            ->test(EvaluationIndexTable::class, ['rm' => 'RM-1', 'box' => 'I'])
            ->assertSee('Budi Talenta')
            ->assertDontSee('Sari Belum CLI')
            ->set('rm', 'RM-2')
            ->assertDontSee('Budi Talenta');

        Livewire::actingAs($this->kabag)
            ->test(EvaluationIndexTable::class, ['tahun' => '2025', 'box' => 'NA'])
            ->assertSee('Sari Belum CLI')
            ->assertDontSee('Budi Talenta');
    }

    public function test_recap_displays_carry_forward_basis_and_drills_down_to_matching_employee(): void
    {
        $emp = Employee::factory()->create([
            'nik' => '13006611',
            'nama' => 'Citra Carry Forward',
            'level' => Employee::LEVEL_KARPIM,
            'rm_level' => 'RM-1',
            'jabatan' => 'Manajer Kebun',
            'unit_kerja' => 'Kebun Parindu',
        ]);

        // CLI tersedia di 2024
        Evaluation::create([
            'employee_nik' => $emp->nik,
            'tahun' => 2024,
            'sistem_kinerja' => 'SMKBK',
            'skor_smkbk_9box' => 88.0,
            'skor_cli_9box' => 89.0,
            'kategori_9box' => 'High Potential',
            'bidang_tugas' => 'TAN',
            'rm_level' => 'RM-1',
        ]);

        // Kinerja 2025 tanpa CLI
        Evaluation::create([
            'employee_nik' => $emp->nik,
            'tahun' => 2025,
            'sistem_kinerja' => 'APMS',
            'skor_smkbk_9box' => 95.0,
            'skor_cli_9box' => null,
            'kategori_9box' => null,
            'bidang_tugas' => 'TAN',
            'rm_level' => 'RM-1',
        ]);

        Livewire::actingAs($this->kabag)
            ->test(EvaluationRecap::class)
            ->set('year', 2026)
            ->assertSee('Dasar Pemetaan 9-Box 2026: Kinerja 2025 (nilai terakhir) × CLI 2024 (nilai terakhir berlaku)')
            ->assertDontSee('Carry-Forward')
            ->assertSee('box_year=2026', false);

        Livewire::actingAs($this->kabag)
            ->test(EvaluationIndexTable::class, ['tahun' => '2025', 'box' => 'I', 'box_year' => '2026'])
            ->assertSee('Citra Carry Forward')
            ->assertSee('Menampilkan hasil pemetaan')
            ->assertSee('9-Box 2026')
            ->assertSee('89,00')
            ->assertSee('Ref. CLI 2024')
            ->assertSee('High Potential')
            ->assertSee('Kotak I')
            ->call('resetFilters')
            ->assertSet('box', '')
            ->assertSet('box_year', '');

        Carbon::setTestNow(Carbon::parse('2026-12-10 14:00:00'));

        try {
            Excel::fake();
            Livewire::actingAs($this->kabag)
                ->test(EvaluationIndexTable::class, ['tahun' => '2025', 'box' => 'I', 'box_year' => '2026'])
                ->call('export');

            Excel::assertDownloaded(
                'data_evaluasi_tahunan_2026-12-10_140000.xlsx',
                function (EvaluationsExport $export): bool {
                    $rows = $export->query()->get();
                    if ($rows->count() !== 1) {
                        return false;
                    }

                    $mapped = $export->map($rows->first());

                    return $mapped[10] === 89.0
                        && $mapped[11] === 'High Potential (Kotak I)';
                }
            );
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_recap_excel_export_downloads_and_logs_audit_without_pii(): void
    {
        $emp = Employee::factory()->create(['nik' => '13005512', 'nama' => 'Rahasia Uji']);

        Evaluation::create([
            'employee_nik' => $emp->nik,
            'tahun' => 2025,
            'sistem_kinerja' => 'APMS',
            'skor_smkbk_9box' => 98.50,
            'performance_rating' => 'Above Target',
            'skor_cli_9box' => 86.0,
            'kategori_9box' => 'Promotable 1',
            'bidang_tugas' => 'UMU',
            'rm_level' => 'RM-2',
        ]);

        $response = $this->actingAs($this->kasubbag)
            ->get(route('admin.evaluations.recap.export', ['year' => 2025, 'bidang' => 'UMU', 'rm' => 'RM-2']));

        $response->assertOk();
        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            (string) $response->headers->get('content-type')
        );

        $log = MasterAuditLog::where('action', 'evaluation_recap.export')->firstOrFail();
        $this->assertSame(['tahun' => 2025, 'bidang' => 'UMU', 'rm' => 'RM-2'], $log->new_values);
        $encoded = json_encode($log->toArray()) ?: '';
        $this->assertStringNotContainsString('98.5', $encoded);
        $this->assertStringNotContainsString('13005512', $encoded);
        $this->assertStringNotContainsString('Rahasia Uji', $encoded);
    }

    public function test_recap_export_rejects_invalid_year_and_applies_uupdp_footer_and_nik_text_format(): void
    {
        $this->actingAs($this->kasubbag)
            ->get(route('admin.evaluations.recap.export', ['year' => 1900]))
            ->assertStatus(422);

        $emp = Employee::factory()->create([
            'nik' => '04011884',
            'nama' => 'Budi Nol Depan',
            'level' => Employee::LEVEL_KARPIM,
            'rm_level' => 'RM-1',
            'jabatan' => 'Manajer Kebun',
        ]);

        $empNumericNik = Employee::factory()->create([
            'nik' => '13005518',
            'nama' => 'Tono Numerik NIK',
            'level' => Employee::LEVEL_KARPIM,
            'rm_level' => 'RM-2',
            'jabatan' => 'Asisten Kepala',
        ]);

        EmployeeAssessment::create([
            'employee_nik' => $emp->nik,
            'tanggal_pelaksanaan' => now()->subMonths(3)->toDateString(),
            'expired_at' => now()->addYears(2)->toDateString(),
            'skor' => 4.30,
            'kategori_hasil' => 'Disarankan',
        ]);

        EmployeeAssessment::create([
            'employee_nik' => $empNumericNik->nik,
            'tanggal_pelaksanaan' => now()->subMonths(4)->toDateString(),
            'expired_at' => now()->addYears(2)->toDateString(),
            'skor' => 4.10,
            'kategori_hasil' => 'Disarankan',
        ]);

        $response = $this->actingAs($this->kasubbag)
            ->get(route('admin.evaluations.recap.export', ['year' => 2025]));

        $response->assertOk();

        $tmp = tempnam(sys_get_temp_dir(), 'evl_recap_');
        $this->assertNotFalse($tmp);

        try {
            file_put_contents($tmp, $response->streamedContent());
            $spreadsheet = IOFactory::load($tmp);

            foreach ($spreadsheet->getAllSheets() as $sheet) {
                $this->assertStringContainsString('UU PDP No. 27/2022', $sheet->getHeaderFooter()->getOddFooter());
                $this->assertSame(PageSetup::ORIENTATION_LANDSCAPE, $sheet->getPageSetup()->getOrientation());
                $this->assertSame(PageSetup::PAPERSIZE_A4, $sheet->getPageSetup()->getPaperSize());
            }

            $matrixSheet = $spreadsheet->getSheetByName('Matriks 9-Box');
            $this->assertNotNull($matrixSheet);
            $this->assertSame('I', (string) $matrixSheet->getCell('A9')->getValue());
            $this->assertSame('IX', (string) $matrixSheet->getCell('A17')->getValue());

            $complianceSheet = $spreadsheet->getSheetByName('Kepatuhan Asesmen Karpim');
            $this->assertNotNull($complianceSheet);
            $this->assertSame('04011884', (string) $complianceSheet->getCell('B6')->getValue());
            $this->assertSame(DataType::TYPE_STRING, $complianceSheet->getCell('B6')->getDataType());
            $this->assertSame('13005518', (string) $complianceSheet->getCell('B7')->getValue());
            $this->assertSame(DataType::TYPE_STRING, $complianceSheet->getCell('B7')->getDataType());
            $this->assertSame(
                NumberFormat::FORMAT_TEXT,
                $complianceSheet->getStyle('B6')->getNumberFormat()->getFormatCode()
            );
        } finally {
            @unlink($tmp);
        }
    }
}
