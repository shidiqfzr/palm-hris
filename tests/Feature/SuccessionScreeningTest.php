<?php

namespace Tests\Feature;

use App\Livewire\Admin\SuccessionScreening;
use App\Models\Employee;
use App\Models\EmployeeAssessment;
use App\Models\Evaluation;
use App\Models\MasterAuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use Tests\TestCase;

/**
 * SUT: App\Livewire\Admin\SuccessionScreening dan endpoint ekspor Seleksi Suksesor.
 */
class SuccessionScreeningTest extends TestCase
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

    private function seedQualifiedRm1(string $nik = '13008811', string $nama = 'ANDI SUKSESOR'): Employee
    {
        $emp = Employee::factory()->create([
            'nik' => $nik,
            'nama' => $nama,
            'level' => Employee::LEVEL_KARPIM,
            'rm_level' => 'RM-1',
            'jabatan' => 'Manajer Kebun',
            'unit_kerja' => 'Kebun Parindu',
            'golongan' => 'IVA/02',
            'status_penugasan' => Employee::STATUS_DEFINITIF,
            'pendidikan_terakhir' => 'D4 / S1',
            'tanggal_dalam_jabatan' => '2025-01-01',
            'tanggal_lahir' => '1978-05-10',
            'tanggal_pensiun' => '2034-06-01',
        ]);

        foreach ([
            2023 => ['On Target', 'High Potential'],
            2024 => ['Above Target', 'Promotable 1'],
            2025 => ['Outstanding', 'High Potential'],
        ] as $tahun => [$rating, $box]) {
            Evaluation::create([
                'employee_nik' => $emp->nik,
                'tahun' => $tahun,
                'sistem_kinerja' => $tahun >= 2025 ? 'APMS' : 'SMKBK',
                'skor_smkbk_9box' => 98.0,
                'performance_rating' => $rating,
                'skor_cli_9box' => 88.0,
                'kategori_9box' => $box,
            ]);
        }

        EmployeeAssessment::create([
            'employee_nik' => $emp->nik,
            'tanggal_pelaksanaan' => '2025-11-15',
            'expired_at' => '2028-11-15',
            'skor' => 4.25,
            'kategori_hasil' => 'Disarankan',
            'lembaga_asesmen' => 'Assessment Center Holding Perkebunan',
        ]);

        return $emp;
    }

    public function test_non_hr_user_is_refused_from_succession_component_and_export(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        Livewire::actingAs($user)->test(SuccessionScreening::class)->assertForbidden();

        $this->actingAs($user)
            ->get(route('admin.evaluations.succession.export'))
            ->assertForbidden();
    }

    public function test_hr_portal_users_can_screen_filter_and_open_candidate_detail(): void
    {
        $qualified = $this->seedQualifiedRm1('13008811', 'ANDI SUKSESOR');

        Employee::factory()->create([
            'nik' => '13008822',
            'nama' => 'BUDI TIDAK PENUHI',
            'level' => Employee::LEVEL_KARPIM,
            'rm_level' => 'RM-2',
            'jabatan' => 'Asisten Kepala Tanaman',
            'unit_kerja' => 'Kebun Gunung Emas',
            'status_penugasan' => Employee::STATUS_PJS,
            'pendidikan_terakhir' => 'D3',
            'tanggal_dalam_jabatan' => '2026-06-01',
            'tanggal_lahir' => '1979-01-01',
            'tanggal_pensiun' => '2035-02-01',
        ]);

        $this->actingAs($this->kasubbag)
            ->get(route('admin.evaluations.index', ['tab' => 'suksesi']))
            ->assertOk()
            ->assertSee('Seleksi Suksesor');

        Livewire::actingAs($this->kabag)
            ->test(SuccessionScreening::class)
            ->set('cutoffDate', '2026-12-08')
            ->assertSee('ANDI SUKSESOR')
            ->assertSee('BUDI TIDAK PENUHI')
            ->assertSee('Pjs')
            ->call('setStatus', 'qualified')
            ->assertSet('status', 'qualified')
            ->assertSee('ANDI SUKSESOR')
            ->assertDontSee('BUDI TIDAK PENUHI')
            ->call('setStatus', '')
            ->assertSet('status', '')
            ->assertSee('BUDI TIDAK PENUHI')
            ->set('status', 'qualified')
            ->set('targetBidang', 'TAN')
            ->assertSee('Sesuai TAN')
            ->set('bidang', 'KEU')
            ->assertDontSee('ANDI SUKSESOR')
            ->set('bidang', 'TAN')
            ->assertSee('ANDI SUKSESOR')
            ->call('openDetail', $qualified->nik)
            ->assertSet('selectedNik', $qualified->nik)
            ->assertSee('Rincian 8 Kriteria Wajib')
            ->assertSee('15 Nov 2025')
            ->assertSee('4,25')
            ->assertSee('Assessment Center Holding Perkebunan')
            ->assertDontSee('Minimal Level 2')
            ->assertDontSee('(Level 1)')
            ->call('closeDetail')
            ->assertSet('selectedNik', null);
    }

    public function test_succession_export_downloads_valid_workbook_and_records_audit_log(): void
    {
        $qualified = $this->seedQualifiedRm1('13008811', 'ANDI SUKSESOR');
        $qualified->update([
            'sekolah' => 'Universitas Tanjungpura',
            'jurusan' => 'Teknik Informatika',
        ]);

        $response = $this->actingAs($this->kabag)
            ->get(route('admin.evaluations.succession.export', [
                'cutoff_date' => '2026-12-08',
                'target_bidang' => 'TAN',
                'bidang' => 'TAN',
            ]));

        $response->assertOk();
        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            (string) $response->headers->get('content-type')
        );

        $tmpPath = tempnam(sys_get_temp_dir(), 'succ_').'.xlsx';
        file_put_contents($tmpPath, $response->streamedContent());

        try {
            $spreadsheet = IOFactory::load($tmpPath);
            $this->assertSame(['Ringkasan & Kriteria', 'Daftar Kandidat Suksesor'], $spreadsheet->getSheetNames());

            $summarySheet = $spreadsheet->getSheetByName('Ringkasan & Kriteria');
            $this->assertNotNull($summarySheet);
            $this->assertArrayHasKey('A1:D1', $summarySheet->getMergeCells());
            $this->assertArrayHasKey('A5:B5', $summarySheet->getMergeCells());
            $this->assertLessThanOrEqual(10.0, $summarySheet->getColumnDimension('A')->getWidth());

            $candidatesSheet = $spreadsheet->getSheetByName('Daftar Kandidat Suksesor');
            $this->assertNotNull($candidatesSheet);
            $this->assertSame([], $candidatesSheet->getMergeCells());
            $this->assertNull($candidatesSheet->getFreezePane());
            $this->assertLessThanOrEqual(10.0, $candidatesSheet->getColumnDimension('A')->getWidth());
            foreach (range('A', 'V') as $headerCol) {
                $this->assertNotEmpty($candidatesSheet->getCell("{$headerCol}1")->getValue());
            }
            $this->assertSame('PERINGKAT', $candidatesSheet->getCell('B1')->getValue());
            $this->assertSame('SKOR KESIAPAN (%)', $candidatesSheet->getCell('L1')->getValue());
            $this->assertSame('SKOR CLI (3 TAHUN)', $candidatesSheet->getCell('S1')->getValue());
            $this->assertEquals(1, $candidatesSheet->getCell('B2')->getValue());
            $this->assertSame(DataType::TYPE_STRING, $candidatesSheet->getCell('C2')->getDataType());
            $this->assertSame($qualified->nik, $candidatesSheet->getCell('C2')->getValue());
            $this->assertSame('ANDI SUKSESOR', $candidatesSheet->getCell('D2')->getValue());
            $this->assertSame('Memenuhi Semua Kriteria', $candidatesSheet->getCell('J2')->getValue());
            $this->assertSame('8/8', $candidatesSheet->getCell('K2')->getValue());
            $this->assertEquals(100, $candidatesSheet->getCell('L2')->getValue());
            $this->assertSame("[MEMENUHI] D4 / S1\nUniversitas Tanjungpura — Teknik Informatika", $candidatesSheet->getCell('P2')->getValue());
            $this->assertSame("[MEMENUHI]\n2023: 98,00 (On Target)\n2024: 98,00 (Above Target)\n2025: 98,00 (Outstanding)", $candidatesSheet->getCell('R2')->getValue());
            $cliCellValue = $candidatesSheet->getCell('S2')->getValue();
            $this->assertInstanceOf(RichText::class, $cliCellValue);
            $this->assertSame("2023: 88,00 (HIGH)\n2024: 88,00 (HIGH)\n2025: 88,00 (HIGH)", (string) $cliCellValue);
            foreach ($cliCellValue->getRichTextElements() as $element) {
                $this->assertSame('15803D', strtoupper((string) $element->getFont()?->getColor()?->getRGB()));
            }
            $this->assertSame("[MEMENUHI]\n2023: High Potential\n2024: Promotable 1\n2025: High Potential", $candidatesSheet->getCell('T2')->getValue());
            $this->assertSame("[MEMENUHI]\nDisarankan · 15 Nov 2025 · Skor 4,25\nAssessment Center Holding Perkebunan", $candidatesSheet->getCell('U2')->getValue());
        } finally {
            @unlink($tmpPath);
        }

        $log = MasterAuditLog::where('action', 'succession.export')->first();
        $this->assertNotNull($log);
        $this->assertSame('succession_screening', $log->entity_type);
        $this->assertSame('TAN', $log->new_values['bidang'] ?? null);
    }

    public function test_best_fit_banner_renders_when_no_candidate_meets_all_eight_criteria(): void
    {
        Employee::factory()->create([
            'nik' => '13008833',
            'nama' => 'KANDIDAT MENDEKATI',
            'level' => Employee::LEVEL_KARPIM,
            'rm_level' => 'RM-1',
            'jabatan' => 'Manajer Kebun',
            'unit_kerja' => 'Kebun Parindu',
            'pendidikan_terakhir' => 'D3',
            'tanggal_dalam_jabatan' => '2024-01-01',
            'tanggal_lahir' => '1978-05-10',
            'tanggal_pensiun' => '2034-06-01',
        ]);

        Livewire::actingAs($this->kabag)
            ->test(SuccessionScreening::class)
            ->set('cutoffDate', '2026-12-08')
            ->assertSee('Belum ada kandidat yang memenuhi seluruh 8/8 kriteria wajib')
            ->assertSee('Peringkat Kesiapan Tertinggi')
            ->assertSee('#1');
    }

    public function test_succession_livewire_and_export_support_auto_anchored_and_overridden_nine_box_period(): void
    {
        $emp = Employee::factory()->create([
            'nik' => '13008844',
            'nama' => 'SINTA 9BOX 2023 2024',
            'level' => Employee::LEVEL_KARPIM,
            'rm_level' => 'RM-1',
            'jabatan' => 'Manajer Kebun',
            'unit_kerja' => 'Kebun Parindu',
            'pendidikan_terakhir' => 'D4 / S1',
            'tanggal_dalam_jabatan' => '2024-01-01',
            'tanggal_lahir' => '1978-05-10',
            'tanggal_pensiun' => '2034-06-01',
        ]);

        Evaluation::create([
            'employee_nik' => $emp->nik,
            'tahun' => 2022,
            'sistem_kinerja' => 'SMKBK',
            'skor_smkbk_9box' => 92.0,
            'performance_rating' => 'On Target',
            'skor_cli_9box' => 87.0,
            'kategori_9box' => 'High Potential',
        ]);
        Evaluation::create([
            'employee_nik' => $emp->nik,
            'tahun' => 2023,
            'sistem_kinerja' => 'SMKBK',
            'skor_smkbk_9box' => 95.0,
            'performance_rating' => 'On Target',
            'skor_cli_9box' => 86.0,
            'kategori_9box' => 'High Potential',
        ]);
        Evaluation::create([
            'employee_nik' => $emp->nik,
            'tahun' => 2024,
            'sistem_kinerja' => 'SMKBK',
            'skor_smkbk_9box' => 82.0,
            'performance_rating' => 'Above Target',
            'skor_cli_9box' => 88.0,
            'kategori_9box' => 'Promotable',
        ]);
        Evaluation::create([
            'employee_nik' => $emp->nik,
            'tahun' => 2025,
            'sistem_kinerja' => 'APMS',
            'skor_smkbk_9box' => 102.0,
            'performance_rating' => 'Outstanding',
            'skor_cli_9box' => null,
            'kategori_9box' => null,
        ]);

        EmployeeAssessment::create([
            'employee_nik' => $emp->nik,
            'tanggal_pelaksanaan' => '2025-11-15',
            'expired_at' => '2028-11-15',
            'skor' => 4.25,
            'kategori_hasil' => 'Disarankan',
            'lembaga_asesmen' => 'Assessment Center Holding Perkebunan',
        ]);

        Livewire::actingAs($this->kabag)
            ->test(SuccessionScreening::class)
            ->set('cutoffDate', '2026-12-08')
            ->assertSee('9-Box:')
            ->assertSee('2023–2025')
            ->assertSee('Memenuhi Semua Kriteria')
            ->set('nineBoxEndYear', 2024)
            ->assertSee('2022–2024')
            ->assertSee('Memenuhi Semua Kriteria');

        $response = $this->actingAs($this->kabag)
            ->get(route('admin.evaluations.succession.export', [
                'cutoff_date' => '2026-12-08',
                'nine_box_end_year' => 2024,
            ]));

        $response->assertOk();
        $log = MasterAuditLog::where('action', 'succession.export')->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertSame([2022, 2023, 2024], $log->new_values['nine_box_years'] ?? null);
    }

    public function test_transition_assessment_mode_can_be_toggled_and_exported_with_audit_log(): void
    {
        $empPass = $this->seedQualifiedRm1('13008855', 'HASNAN TRANSISI LULUS');
        EmployeeAssessment::where('employee_nik', $empPass->nik)->update([
            'tanggal_pelaksanaan' => '2023-05-10',
            'expired_at' => '2026-05-10',
            'kategori_hasil' => 'Disarankan Dengan Pertimbangan',
        ]);

        $empFail = $this->seedQualifiedRm1('13008866', 'SUHARTONO TRANSISI GAGAL');
        EmployeeAssessment::where('employee_nik', $empFail->nik)->update([
            'tanggal_pelaksanaan' => '2023-04-13',
            'expired_at' => '2026-04-13',
            'kategori_hasil' => 'Kurang Disarankan',
        ]);

        Livewire::actingAs($this->kabag)
            ->test(SuccessionScreening::class)
            ->set('cutoffDate', '2026-12-10')
            ->assertSee('Data Belum Lengkap')
            ->set('assessmentMode', 'latest')
            ->assertSee('Mode Transisi Aktif: Menggunakan Hasil Asesmen Terakhir')
            ->assertSee('Memenuhi Semua Kriteria')
            ->assertSee('Belum Memenuhi');

        $response = $this->actingAs($this->kabag)
            ->get(route('admin.evaluations.succession.export', [
                'cutoff_date' => '2026-12-10',
                'assessment_mode' => 'latest',
            ]));

        $response->assertOk();
        $log = MasterAuditLog::where('action', 'succession.export')->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertSame('latest', $log->new_values['assessment_mode'] ?? null);
    }

    public function test_succession_export_color_codes_cli_column_by_low_middle_and_high_bands(): void
    {
        $mixed = $this->seedQualifiedRm1('13008871', 'ANDI MIXED CLI');
        Evaluation::where('employee_nik', $mixed->nik)->where('tahun', 2023)->update(['skor_cli_9box' => 65.0, 'kategori_9box' => null]);
        Evaluation::where('employee_nik', $mixed->nik)->where('tahun', 2024)->update(['skor_cli_9box' => 78.5, 'kategori_9box' => null]);
        Evaluation::where('employee_nik', $mixed->nik)->where('tahun', 2025)->update(['skor_cli_9box' => 92.0, 'kategori_9box' => null]);

        $boundary = $this->seedQualifiedRm1('13008872', 'BUDI BOUNDARY CLI');
        Evaluation::where('employee_nik', $boundary->nik)->where('tahun', 2023)->update(['skor_cli_9box' => 70.0, 'kategori_9box' => null]);
        Evaluation::where('employee_nik', $boundary->nik)->where('tahun', 2024)->update(['skor_cli_9box' => 85.0, 'kategori_9box' => null]);
        Evaluation::where('employee_nik', $boundary->nik)->where('tahun', 2025)->update(['skor_cli_9box' => null, 'kategori_9box' => null]);

        $response = $this->actingAs($this->kabag)
            ->get(route('admin.evaluations.succession.export', [
                'cutoff_date' => '2026-12-10',
            ]));

        $response->assertOk();

        $tmpPath = tempnam(sys_get_temp_dir(), 'succ_cli_').'.xlsx';
        file_put_contents($tmpPath, $response->streamedContent());

        try {
            $spreadsheet = IOFactory::load($tmpPath);
            $sheet = $spreadsheet->getSheetByName('Daftar Kandidat Suksesor');
            $this->assertNotNull($sheet);

            $rowByNik = [];
            for ($row = 2; $row <= 3; $row++) {
                $rowByNik[(string) $sheet->getCell("C{$row}")->getValue()] = $row;
            }

            $mixedRow = $rowByNik[$mixed->nik] ?? null;
            $this->assertNotNull($mixedRow);
            $mixedValue = $sheet->getCell("S{$mixedRow}")->getValue();
            $this->assertInstanceOf(RichText::class, $mixedValue);
            $mixedElements = $mixedValue->getRichTextElements();
            $this->assertCount(3, $mixedElements);
            $this->assertSame('2023: 65,00 (LOW)', trim($mixedElements[0]->getText()));
            $this->assertSame('B91C1C', strtoupper((string) $mixedElements[0]->getFont()?->getColor()?->getRGB()));
            $this->assertSame('2024: 78,50 (MIDDLE)', trim($mixedElements[1]->getText()));
            $this->assertSame('B45309', strtoupper((string) $mixedElements[1]->getFont()?->getColor()?->getRGB()));
            $this->assertSame('2025: 92,00 (HIGH)', trim($mixedElements[2]->getText()));
            $this->assertSame('15803D', strtoupper((string) $mixedElements[2]->getFont()?->getColor()?->getRGB()));

            $boundaryRow = $rowByNik[$boundary->nik] ?? null;
            $this->assertNotNull($boundaryRow);
            $boundaryValue = $sheet->getCell("S{$boundaryRow}")->getValue();
            $this->assertInstanceOf(RichText::class, $boundaryValue);
            $boundaryElements = $boundaryValue->getRichTextElements();
            $this->assertCount(3, $boundaryElements);
            $this->assertSame('2023: 70,00 (MIDDLE)', trim($boundaryElements[0]->getText()));
            $this->assertSame('B45309', strtoupper((string) $boundaryElements[0]->getFont()?->getColor()?->getRGB()));
            $this->assertSame('2024: 85,00 (MIDDLE)', trim($boundaryElements[1]->getText()));
            $this->assertSame('B45309', strtoupper((string) $boundaryElements[1]->getFont()?->getColor()?->getRGB()));
            $this->assertSame('2025: –', trim($boundaryElements[2]->getText()));
            $this->assertSame('64748B', strtoupper((string) $boundaryElements[2]->getFont()?->getColor()?->getRGB()));
        } finally {
            @unlink($tmpPath);
        }
    }
}
