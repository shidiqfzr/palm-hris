<?php

namespace Tests\Feature;

use App\Livewire\Admin\TrainingRecap;
use App\Models\Employee;
use App\Models\MasterAuditLog;
use App\Models\Training;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use Tests\TestCase;

/**
 * SUT: App\Livewire\Admin\TrainingRecap dan endpoint ekspor rekapitulasi program pelatihan.
 */
class TrainingRecapTest extends TestCase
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

    public function test_non_admin_is_refused_from_recap_component_and_export(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        Livewire::actingAs($user)->test(TrainingRecap::class)->assertForbidden();

        $this->actingAs($user)
            ->get(route('admin.trainings.recap.export', ['year' => 2026]))
            ->assertForbidden();
    }

    public function test_hr_portal_users_can_view_recap_switch_views_and_filter_pldp(): void
    {
        $emp = Employee::factory()->create([
            'nama' => 'Budi Manajer',
            'level' => 'Karpim',
            'rm_level' => 'RM-1',
            'jabatan' => 'Manajer Kebun',
        ]);

        Training::create([
            'judul' => 'PALMS : Business Strategy',
            'jenis' => 'Soft Competency',
            'metode' => 'Online',
            'kategori_pembelajaran' => '10 - Online Learning',
            'pembebanan' => 'NON LPP',
            'tanggal_mulai' => '2026-01-15',
            'tanggal_akhir' => '2026-01-15',
            'biaya_pelatihan' => 0,
            'biaya_tiket_peserta' => 0,
            'penyelenggara' => 'PTPN IV',
            'bidang_pelatihan' => 'UMU',
            'jam_belajar_per_hari' => 2,
            'jumlah_man_hours' => 2,
        ])->employees()->attach($emp->nik);

        Livewire::actingAs($this->kabag)
            ->test(TrainingRecap::class)
            ->set('year', 2026)
            ->assertSee('Realisasi Bulanan')
            ->assertSee('2 JPL')
            ->assertSee('Soft Competency')
            ->call('setView', 'pldp')
            ->assertSet('view', 'pldp')
            ->assertSee('Budi Manajer')
            ->set('pldpRm', 'RM-3')
            ->assertDontSee('Budi Manajer')
            ->set('pldpRm', 'RM-INVALID')
            ->assertSet('pldpRm', '')
            ->set('pldpBidang', 'INVALID')
            ->assertSet('pldpBidang', '')
            ->set('pldpStatus', 'INVALID')
            ->assertSet('pldpStatus', '')
            ->set('search', 'Budi')
            ->assertSee('<mark', false)
            ->call('resetPldpFilters')
            ->assertSee('Budi Manajer');
    }

    public function test_recap_excel_export_downloads_and_logs_audit_without_pii(): void
    {
        Training::create([
            'judul' => 'Pelatihan Teknis PKS',
            'jenis' => 'Hard Competency',
            'metode' => 'Offline',
            'tanggal_mulai' => '2026-03-10',
            'tanggal_akhir' => '2026-03-11',
            'biaya_pelatihan' => 1500000,
            'biaya_tiket_peserta' => 500000,
            'penyelenggara' => 'LPP',
            'bidang_pelatihan' => 'TEK',
            'jam_belajar_per_hari' => 8,
            'jumlah_man_hours' => 16,
        ]);

        $response = $this->actingAs($this->kasubbag)
            ->get(route('admin.trainings.recap.export', ['year' => 2026]));

        $response->assertOk();
        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            (string) $response->headers->get('content-type')
        );

        $log = MasterAuditLog::where('action', 'training_recap.export')->firstOrFail();
        $this->assertSame(['tahun' => 2026], $log->new_values);
    }

    public function test_recap_export_rejects_invalid_year_and_applies_uupdp_footer_and_nik_text_format(): void
    {
        $this->actingAs($this->kasubbag)
            ->get(route('admin.trainings.recap.export', ['year' => 1900]))
            ->assertStatus(422);

        $emp = Employee::factory()->create([
            'nik' => '04011883',
            'nama' => 'Sari Leading Zero',
            'level' => Employee::LEVEL_KARPIM,
            'rm_level' => 'RM-1',
            'jabatan' => 'Manajer Kebun',
        ]);

        $empNumericNik = Employee::factory()->create([
            'nik' => '13005519',
            'nama' => 'Zaki Numerik NIK',
            'level' => Employee::LEVEL_KARPIM,
            'rm_level' => 'RM-2',
            'jabatan' => 'Kepala Sub Bagian',
        ]);

        $training = Training::create([
            'judul' => 'Pelatihan Teknis PKS',
            'jenis' => 'Hard Competency',
            'metode' => 'Offline',
            'tanggal_mulai' => '2026-03-10',
            'tanggal_akhir' => '2026-03-11',
            'biaya_pelatihan' => 1500000,
            'biaya_tiket_peserta' => 500000,
            'penyelenggara' => 'LPP',
            'bidang_pelatihan' => 'TEK',
            'jam_belajar_per_hari' => 8,
            'jumlah_man_hours' => 32,
        ]);
        $training->employees()->attach([$emp->nik, $empNumericNik->nik]);

        $response = $this->actingAs($this->kasubbag)
            ->get(route('admin.trainings.recap.export', ['year' => 2026]));

        $response->assertOk();

        $tmp = tempnam(sys_get_temp_dir(), 'trn_recap_');
        $this->assertNotFalse($tmp);

        try {
            file_put_contents($tmp, $response->streamedContent());
            $spreadsheet = IOFactory::load($tmp);

            foreach ($spreadsheet->getAllSheets() as $sheet) {
                $this->assertStringContainsString('UU PDP No. 27/2022', $sheet->getHeaderFooter()->getOddFooter());
                $this->assertSame(PageSetup::ORIENTATION_LANDSCAPE, $sheet->getPageSetup()->getOrientation());
                $this->assertSame(PageSetup::PAPERSIZE_A4, $sheet->getPageSetup()->getPaperSize());
            }

            $participantsSheet = $spreadsheet->getSheetByName('Rincian Peserta Diklat');
            $this->assertNotNull($participantsSheet);
            $this->assertSame('04011883', (string) $participantsSheet->getCell('C2')->getValue());
            $this->assertSame(DataType::TYPE_STRING, $participantsSheet->getCell('C2')->getDataType());
            $this->assertSame('13005519', (string) $participantsSheet->getCell('C3')->getValue());
            $this->assertSame(DataType::TYPE_STRING, $participantsSheet->getCell('C3')->getDataType());
            $this->assertSame(
                NumberFormat::FORMAT_TEXT,
                $participantsSheet->getStyle('C2')->getNumberFormat()->getFormatCode()
            );

            $pldpSheet = $spreadsheet->getSheetByName('Kepatuhan PLDP & Sertifikasi');
            $this->assertNotNull($pldpSheet);
            $this->assertSame('04011883', (string) $pldpSheet->getCell('B2')->getValue());
            $this->assertSame(DataType::TYPE_STRING, $pldpSheet->getCell('B2')->getDataType());
            $this->assertSame('13005519', (string) $pldpSheet->getCell('B3')->getValue());
            $this->assertSame(DataType::TYPE_STRING, $pldpSheet->getCell('B3')->getDataType());
            $this->assertSame(
                NumberFormat::FORMAT_TEXT,
                $pldpSheet->getStyle('B2')->getNumberFormat()->getFormatCode()
            );
        } finally {
            @unlink($tmp);
        }
    }
}
