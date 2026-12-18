<?php

namespace Tests\Feature;

use App\Livewire\Admin\Employees\BezettingRecap;
use App\Models\BezettingPeriod;
use App\Models\Employee;
use App\Models\MasterAuditLog;
use App\Models\User;
use App\Services\Bezetting\BezettingRecapService;
use Carbon\Carbon;
use Database\Seeders\PositionUnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use Tests\TestCase;

/**
 * SUT: Rekap Bulanan (Bezetting) route, Livewire BezettingRecap component, and BezettingRecapExportController.
 */
class BezettingRecapPageTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-02 10:00:00');
        $this->admin = User::factory()->create(['name' => 'Admin Rekap', 'role' => 'kabag_sdm']);
        $this->seed(PositionUnitSeeder::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_route_authorization_section_nav_and_clean_enterprise_ui_copy(): void
    {
        $this->get(route('admin.employees.bezetting-recap.index'))
            ->assertRedirect(route('login'));

        $regularUser = User::factory()->create(['role' => 'user']);
        $this->actingAs($regularUser)
            ->get(route('admin.employees.bezetting-recap.index'))
            ->assertForbidden();

        $indexHtml = $this->actingAs($this->admin)
            ->get(route('admin.employees.index'))
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('Rekap Bulanan (Bezetting)', $indexHtml);

        $recapHtml = $this->actingAs($this->admin)
            ->get(route('admin.employees.bezetting-recap.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Daftar Karyawan', $recapHtml);
        $this->assertStringContainsString('Rekap Bulanan (Bezetting)', $recapHtml);
        $this->assertStringContainsString('aria-current="page"', $recapHtml);
        $this->assertStringContainsString('Filter Lanjutan', $recapHtml);
        $this->assertStringContainsString("open ? panelStyle : 'display:none;'", $recapHtml);

        // AGENTS.md rule 6: never expose internal markdown filenames or SSOT in user-facing HTML
        foreach (['AGENTS.md', 'DOMAIN.md', 'DESIGN.md', 'ENGINEERING.md', 'SECURITY.md', 'SSOT'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $recapHtml);
        }
    }

    public function test_livewire_filtering_month_navigation_and_unit_summary_drilldown(): void
    {
        Employee::factory()->create([
            'nik' => '60000001',
            'nama' => 'SARI TANAMAN',
            'jabatan' => 'Kepala Bagian Tanaman',
            'unit_kerja' => 'Bagian Tanaman',
            'level' => Employee::LEVEL_KARPIM,
            'rm_level' => 'RM-1',
            'status_penugasan' => Employee::STATUS_PJS,
            'golongan' => 'IVC/02',
            'tmt_bekerja' => '2014-01-01',
            'tanggal_dalam_jabatan' => '2025-01-01',
            'tanggal_lahir' => '1980-01-01',
        ]);

        Employee::factory()->create([
            'nik' => '60000002',
            'nama' => 'DODI KARPEL',
            'jabatan' => 'Kerani SDM',
            'unit_kerja' => 'Bagian Sumber Daya Manusia',
            'level' => Employee::LEVEL_KARPEL,
            'rm_level' => 'RM-4',
            'golongan' => 'IIB/01',
            'tmt_bekerja' => '2021-03-01',
            'tanggal_dalam_jabatan' => '2025-01-01',
            'tanggal_lahir' => '1990-01-01',
        ]);

        Employee::factory()->create([
            'nik' => '60000003',
            'nama' => 'JOKO MENJELANG PENSIUN',
            'jabatan' => 'Manajer',
            'unit_kerja' => 'Kebun Tajati',
            'level' => Employee::LEVEL_KARPIM,
            'rm_level' => 'RM-1',
            'golongan' => 'IVB/03',
            'tmt_bekerja' => '2005-01-01',
            'tanggal_dalam_jabatan' => '2025-01-01',
            'tanggal_lahir' => '1971-04-01', // BUP 2027-04-01 -> Menjelang Pensiun in Dec 2026 (4 mos away)
        ]);

        Employee::factory()->create([
            'nik' => '60000004',
            'nama' => 'BIMA BUP',
            'jabatan' => 'Asisten Afdeling I',
            'unit_kerja' => 'Kebun Tajati',
            'level' => Employee::LEVEL_KARPIM,
            'rm_level' => 'RM-3',
            'golongan' => 'IIIB/01',
            'tmt_bekerja' => '2000-01-01',
            'tanggal_dalam_jabatan' => '2024-01-01',
            'tanggal_lahir' => '1970-11-15', // BUP 2026-11-01 -> Melewati BUP in Dec 2026
        ]);

        $this->actingAs($this->admin);

        // Tampered URL state is cleanly sanitized
        Livewire::test(BezettingRecap::class, [
            'view' => 'hacked',
            'level' => 'Bogus',
            'rmLevel' => 'RM-99',
            'bidang' => 'XYZ',
            'statusKhusus' => 'unknown',
        ])
            ->assertSet('view', 'daftar')
            ->assertSet('level', '')
            ->assertSet('rmLevel', '')
            ->assertSet('bidang', '')
            ->assertSet('statusKhusus', '');

        $component = Livewire::test(BezettingRecap::class)
            ->assertSee('SARI TANAMAN')
            ->assertSee('DODI KARPEL')
            ->assertSee('JOKO MENJELANG PENSIUN')
            ->assertSee('BIMA BUP')
            ->assertSee('title="Pejabat Sementara (Pjs)"', false)
            ->assertDontSee('>Pejabat Sementara (Pjs)<', false)
            ->call('toggleKpiLevel', Employee::LEVEL_KARPEL)
            ->assertSee('DODI KARPEL')
            ->assertDontSee('SARI TANAMAN')
            ->call('toggleKpiLevel', Employee::LEVEL_KARPIM)
            ->assertSee('SARI TANAMAN')
            ->assertDontSee('DODI KARPEL')
            ->set('rmLevel', 'RM-3')
            ->assertSee('BIMA BUP')
            ->assertDontSee('SARI TANAMAN')
            // Switching to incompatible strata automatically clears Karpim-only RM-3 filter
            ->call('toggleKpiLevel', Employee::LEVEL_KARPEL)
            ->assertSet('rmLevel', '')
            ->assertSee('DODI KARPEL')
            ->call('clearKpiFilters')
            ->set('rmLevel', 'RM-3')
            ->assertSee('BIMA BUP')
            ->assertDontSee('SARI TANAMAN')
            ->set('rmLevel', '')
            ->set('bidang', 'TAN')
            ->assertSee('SARI TANAMAN')
            ->assertSee('JOKO MENJELANG PENSIUN')
            ->assertDontSee('DODI KARPEL')
            ->call('resetFilters')
            ->call('toggleKpiSpecial', 'menjelang_pensiun')
            ->assertSee('JOKO MENJELANG PENSIUN')
            ->assertDontSee('SARI TANAMAN')
            ->call('toggleKpiSpecial', 'bup')
            ->assertSee('BIMA BUP')
            ->assertDontSee('JOKO MENJELANG PENSIUN')
            ->call('resetFilters')
            ->set('search', 'DODI')
            ->assertSee('DODI')
            ->assertSee('KARPEL')
            ->assertSee('<mark', false)
            ->assertDontSee('SARI TANAMAN')
            ->call('resetFilters');

        // Unfiltered Ringkasan shows TOTAL REGIONAL V; filtered Ringkasan shows TOTAL HASIL FILTER
        $component->call('setView', 'ringkasan')
            ->assertSee('TOTAL REGIONAL V')
            ->set('level', Employee::LEVEL_KARPIM)
            ->assertSee('TOTAL HASIL FILTER')
            ->assertDontSee('TOTAL REGIONAL V')
            ->call('resetFilters')
            ->call('selectUnit', 'Kebun Tajati')
            ->assertSet('view', 'daftar')
            ->assertSet('unitKerja', 'Kebun Tajati')
            ->assertSee('JOKO MENJELANG PENSIUN')
            ->assertDontSee('SARI TANAMAN');

        // Navigate back to November 2026 and forward again
        $component->call('resetFilters')
            ->call('previousMonth')
            ->assertSet('year', 2026)
            ->assertSet('month', 11)
            ->assertDontSee('Belum Ditutup')
            ->assertSee('Periode Nov 2026 belum ditutup:')
            ->call('nextMonth')
            ->assertSet('year', 2026)
            ->assertSet('month', 12)
            ->assertDontSee('Data Langsung');
    }

    public function test_livewire_period_capture_close_and_reopen_flow(): void
    {
        Employee::factory()->create([
            'nik' => '70000001',
            'nama' => 'PERIODE TEST',
            'jabatan' => 'Manajer',
            'unit_kerja' => 'Kebun Tajati',
            'level' => Employee::LEVEL_KARPIM,
            'tmt_bekerja' => '2020-01-01',
            'tanggal_dalam_jabatan' => '2025-01-01',
        ]);

        $this->actingAs($this->admin);

        Livewire::test(BezettingRecap::class, ['year' => 2026, 'month' => 11])
            ->call('capturePeriod')
            ->assertSee('Draf Tersimpan · Rev 1')
            ->call('requestPeriodAction', 'close')
            ->set('periodNote', 'Tutup bulan November')
            ->call('confirmPeriodAction')
            ->assertSee('Periode Ditutup · Rev 1')
            ->call('requestPeriodAction', 'reopen')
            ->set('periodReason', 'pendek')
            ->call('confirmPeriodAction')
            ->assertSee('Minimal 10 karakter')
            ->set('periodReason', 'Koreksi mutasi susulan bulan November')
            ->call('confirmPeriodAction')
            ->assertSee('Draf Tersimpan · Rev 2');

        $period = app(BezettingRecapService::class)->find(2026, 11);
        $this->assertSame(BezettingPeriod::STATUS_DRAFT, $period?->status);
        $this->assertSame(2, $period?->revision);
    }

    public function test_excel_export_generates_two_corporate_sheets_preserves_nik_neutralises_formulas_and_audits(): void
    {
        $regularUser = User::factory()->create(['role' => 'user']);
        $this->actingAs($regularUser)
            ->get(route('admin.employees.bezetting-recap.export', ['year' => 2026, 'month' => 12]))
            ->assertForbidden();

        Employee::factory()->create([
            'nik' => '00123456',
            'nama' => '=SUM(A1)', // Formula injection payload test
            'jabatan' => 'Manajer',
            'unit_kerja' => 'Kebun Tajati',
            'level' => Employee::LEVEL_KARPIM,
            'rm_level' => 'RM-1',
            'golongan' => 'IVB/02',
            'tmt_bekerja' => '2018-01-01',
            'tanggal_dalam_jabatan' => '2025-01-01',
            'tmt_unit_kerja' => '2025-01-01',
            'tanggal_lahir' => '1982-06-15',
        ]);

        $response = $this->actingAs($this->admin)
            ->get(route('admin.employees.bezetting-recap.export', [
                'year' => 2026,
                'month' => 12,
                'level' => Employee::LEVEL_KARPIM,
            ]));

        $response->assertOk();
        $this->assertStringContainsString('bezetting_karpim_2026_12_', (string) $response->headers->get('content-disposition'));

        $file = $response->getFile();
        $spreadsheet = IOFactory::load($file->getPathname());

        $this->assertSame(2, $spreadsheet->getSheetCount());

        $rosterSheet = $spreadsheet->getSheet(0);
        $this->assertSame('Bezetting Des 2026', $rosterSheet->getTitle());
        $this->assertSame('PT PERKEBUNAN NUSANTARA IV REGIONAL V', $rosterSheet->getCell('A1')->getValue());
        $this->assertSame('DAFTAR BEZETTING KARYAWAN PIMPINAN (KARPIM)', $rosterSheet->getCell('A2')->getValue());
        $this->assertStringContainsString('PER DESEMBER 2026', (string) $rosterSheet->getCell('A3')->getValue());

        // Row 7 is unit banner, Row 8 is first employee row
        $this->assertStringContainsString('Kebun Tajati', (string) $rosterSheet->getCell('A7')->getValue());
        $this->assertSame("'=SUM(A1)", $rosterSheet->getCell('B8')->getValue());
        $this->assertSame('00123456', $rosterSheet->getCell('C8')->getValue());
        $this->assertSame(DataType::TYPE_STRING, $rosterSheet->getCell('C8')->getDataType());

        $summarySheet = $spreadsheet->getSheet(1);
        $this->assertSame('Ringkasan per Unit', $summarySheet->getTitle());
        $this->assertSame('Filter: Strata: Karpim', $summarySheet->getCell('A4')->getValue());
        $this->assertSame('TOTAL HASIL FILTER', $summarySheet->getCell('B7')->getValue());
        $this->assertSame(1, (int) $summarySheet->getCell('O7')->getValue());

        // Document properties carry UU PDP metadata
        $this->assertStringContainsString('Rekap Bezetting Bulanan', (string) $spreadsheet->getProperties()->getTitle());
        $this->assertSame('HR Confidential Document', $spreadsheet->getProperties()->getCategory());

        // Unfiltered export shows TOTAL REGIONAL V; single wilayah shows no redundant subtotal row (TOTAL on row 7)
        $unfiltered = $this->actingAs($this->admin)
            ->get(route('admin.employees.bezetting-recap.export', ['year' => 2026, 'month' => 12]))
            ->assertOk();
        $unfilteredSheet = IOFactory::load($unfiltered->getFile()->getPathname())->getSheet(1);
        $this->assertSame('Seluruh Unit & Strata', $unfilteredSheet->getCell('A4')->getValue());
        $this->assertSame('TOTAL REGIONAL V', $unfilteredSheet->getCell('B7')->getValue());

        // Search export logs pencarian_aktif without leaking searched NIK into master_audit_logs
        $this->actingAs($this->admin)
            ->get(route('admin.employees.bezetting-recap.export', [
                'year' => 2026,
                'month' => 12,
                'search' => '00123456',
            ]))
            ->assertOk();

        // Audited in master_audit_logs without personal identifiers and rendered with business field labels
        $audit = MasterAuditLog::where('action', 'bezetting_recap.export')->latest('id')->first();
        $this->assertNotNull($audit);
        $this->assertSame(1, $audit->new_values['jumlah_baris'] ?? null);
        $this->assertTrue($audit->new_values['filter']['pencarian_aktif'] ?? false);
        $this->assertStringContainsString('Pencarian Aktif=ya', implode(' | ', $audit->changeSummary()));
        $serialized = json_encode($audit->toArray());
        $this->assertStringNotContainsString('00123456', (string) $serialized);
        $this->assertStringNotContainsString('=SUM(A1)', (string) $serialized);

        // Empty-result filtered export succeeds with 2 valid sheets and 0 total
        $emptyExport = $this->actingAs($this->admin)
            ->get(route('admin.employees.bezetting-recap.export', [
                'year' => 2026,
                'month' => 12,
                'level' => Employee::LEVEL_KARPEL,
            ]))
            ->assertOk();
        $emptyBook = IOFactory::load($emptyExport->getFile()->getPathname());
        $this->assertSame(2, $emptyBook->getSheetCount());
        $emptySummary = $emptyBook->getSheet(1);
        $this->assertSame('TOTAL HASIL FILTER', $emptySummary->getCell('B6')->getValue());
        $this->assertSame(0, (int) $emptySummary->getCell('O6')->getValue());

        // Two-wilayah export renders Subtotal rows per wilayah before TOTAL REGIONAL V
        Employee::factory()->create([
            'nik' => '00123457',
            'nama' => 'HO WORKER',
            'jabatan' => 'Kepala Bagian Tanaman',
            'unit_kerja' => 'Bagian Tanaman',
            'level' => Employee::LEVEL_KARPIM,
            'rm_level' => 'RM-1',
            'golongan' => 'IVC/01',
            'tmt_bekerja' => '2016-01-01',
            'tanggal_dalam_jabatan' => '2025-01-01',
        ]);
        $multiWilayah = $this->actingAs($this->admin)
            ->get(route('admin.employees.bezetting-recap.export', ['year' => 2026, 'month' => 12]))
            ->assertOk();
        $multiBook = IOFactory::load($multiWilayah->getFile()->getPathname());
        $multiRoster = $multiBook->getSheet(0);
        foreach ([7, 9] as $bannerRow) {
            $bannerStyle = $multiRoster->getStyle("A{$bannerRow}");
            $this->assertSame(Alignment::HORIZONTAL_LEFT, $bannerStyle->getAlignment()->getHorizontal());
            $this->assertTrue($bannerStyle->getFont()->getBold());
            $this->assertSame('EBF5EE', $bannerStyle->getFill()->getStartColor()->getRGB());
        }

        $multiSheet = $multiBook->getSheet(1);
        $this->assertStringContainsString('Subtotal Regional Office', (string) $multiSheet->getCell('B7')->getValue());
        $this->assertStringContainsString('Subtotal Wilayah Kalimantan Timur', (string) $multiSheet->getCell('B9')->getValue());
        $this->assertSame('TOTAL REGIONAL V', $multiSheet->getCell('B10')->getValue());
    }

    public function test_ckp_employee_displays_ckp_badge_in_karpim_bezetting_page(): void
    {
        Employee::factory()->create([
            'nik' => '70000099',
            'nama' => 'ANDI TRANSISI CKP',
            'jabatan' => 'Calon Karyawan Pimpinan (CKP)',
            'unit_kerja' => 'Kebun Tajati',
            'level' => Employee::LEVEL_KARPIM,
            'rm_level' => 'RM-3',
            'jalur_masuk' => 'CKP',
            'tmt_bekerja' => '2024-01-01',
            'tanggal_dalam_jabatan' => '2026-06-01',
        ]);

        $this->actingAs($this->admin);

        Livewire::test(BezettingRecap::class, ['year' => 2026, 'month' => 12])
            ->set('level', Employee::LEVEL_KARPIM)
            ->assertSee('ANDI TRANSISI CKP')
            ->assertSee('CKP (Transisi)')
            ->assertDontSee('Overflow');
    }
}
