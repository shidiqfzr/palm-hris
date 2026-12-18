<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Position;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmployeePeriodFilterTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::first() ?? User::factory()->create(['role' => 'kabag_sdm']);
    }

    public function test_authenticated_admin_can_access_employees_index(): void
    {
        $response = $this->actingAs($this->user)->get(route('admin.employees.index'));

        $response->assertStatus(200);
        $response->assertSee('Daftar Karyawan');
        $response->assertSee('Unit Kerja');
        $response->assertSee('Bidang');
        $response->assertSee('Semua Bidang');
        $response->assertSee('RM Band');
        $response->assertSee('Golongan');
        // Jabatan is a column and a search field, no longer a filter control.
        $response->assertDontSee('Semua Jabatan');
        // Period filters are reachable by link only; the panel keeps four primary filters.
        $response->assertDontSee('Semua Angkatan');
        // The shared table header's export button (runs the component's export()).
        $response->assertSee('Ekspor Excel');
    }

    public function test_employees_can_be_filtered_by_rm_level(): void
    {
        $employee = Employee::factory()->create([
            'nama' => 'TESTING RM LEADERSHIP',
            'rm_level' => 'RM-1',
            'level' => 'Karpim',
        ]);

        $response = $this->actingAs($this->user)->get(route('admin.employees.index', [
            'rm_level' => 'RM-1',
        ]));

        $response->assertStatus(200);
        $response->assertSee('TESTING RM LEADERSHIP');
        $response->assertSee('RM Band: <strong>RM-1 (Pimpinan / Senior Management)</strong>', false);
    }

    public function test_employees_can_be_filtered_by_bidang_and_unit_kerja(): void
    {
        Employee::factory()->create([
            'nama' => 'TESTING BIDANG TAN',
            'jabatan' => 'Asisten Tanaman Afdeling I',
            'unit_kerja' => 'Kebun Danau Salak',
        ]);
        Employee::factory()->create([
            'nama' => 'TESTING BIDANG KEU',
            'jabatan' => 'Kepala Sub Bagian Pajak & Asuransi',
            'unit_kerja' => 'Bagian Akuntansi & Keuangan',
        ]);

        $response = $this->actingAs($this->user)->get(route('admin.employees.index', [
            'bidang' => 'TAN',
            'unit_kerja' => 'Kebun Danau Salak',
        ]));

        $response->assertStatus(200);
        $response->assertSee('TESTING BIDANG TAN');
        $response->assertDontSee('TESTING BIDANG KEU');
        $response->assertSee('Bidang: <strong>TAN</strong>', false);
        $response->assertSee('Unit Kerja: <strong>Kebun Danau Salak</strong>', false);

        // The filter and the Bidang column agree (both come from ManPowerPlanningService).
        $keu = $this->actingAs($this->user)->get(route('admin.employees.index', ['bidang' => 'KEU']));
        $keu->assertSee('TESTING BIDANG KEU');
        $keu->assertDontSee('TESTING BIDANG TAN');
    }

    public function test_employees_omnisearch_searches_nik_nama_jabatan_and_unit_kerja(): void
    {
        $employee = Employee::factory()->create([
            'nik' => '99887766',
            'nama' => 'BAMBANG HERMANTO',
            'jabatan' => 'Kepala Tata Usaha (KTU)',
            'unit_kerja' => 'PKS Rimba Belian',
        ]);

        // 1. Search by NIK
        $resNik = $this->actingAs($this->user)->get(route('admin.employees.index', ['search' => '99887766']));
        $resNik->assertStatus(200)->assertSee('BAMBANG HERMANTO');

        // 2. Search by Nama
        $resNama = $this->actingAs($this->user)->get(route('admin.employees.index', ['search' => 'HERMANTO']));
        $resNama->assertStatus(200)->assertSee('BAMBANG HERMANTO');

        // 3. Search by Jabatan
        $resJabatan = $this->actingAs($this->user)->get(route('admin.employees.index', ['search' => 'Tata Usaha']));
        $resJabatan->assertStatus(200)->assertSee('BAMBANG HERMANTO');

        // 4. Search by Unit Kerja
        $resUnit = $this->actingAs($this->user)->get(route('admin.employees.index', ['search' => 'Rimba Belian']));
        $resUnit->assertStatus(200)->assertSee('BAMBANG HERMANTO');
    }

    public function test_employees_can_be_filtered_by_year_and_month(): void
    {
        $employee = Employee::factory()->create([
            'nama' => 'KARYAWAN ANGKATAN TEST',
            'tmt_bekerja' => '2014-03-17',
        ]);
        Employee::factory()->create([
            'nama' => 'KARYAWAN ANGKATAN LAIN',
            'tmt_bekerja' => '2019-11-04',
        ]);

        $tmt = Carbon::parse($employee->tmt_bekerja);
        $year = $tmt->year;
        $month = $tmt->month;

        $response = $this->actingAs($this->user)->get(route('admin.employees.index', [
            'tahun_masuk' => $year,
            'bulan_masuk' => $month,
        ]));

        $response->assertStatus(200);
        $response->assertSee((string) $year);
        $response->assertSee('KARYAWAN ANGKATAN TEST');
        $response->assertDontSee('KARYAWAN ANGKATAN LAIN');
        $response->assertSee('Tahun Masuk (TMT): <strong>Tahun '.$year.'</strong>', false);
        $response->assertSee('Bulan Masuk (TMT): <strong>Maret</strong>', false);
    }

    public function test_legacy_statistics_url_redirects_to_employees_index(): void
    {
        $response = $this->actingAs($this->user)->get('/admin/employees/statistics');

        $response->assertRedirect(route('admin.employees.index'));
    }

    public function test_employees_can_be_filtered_by_status_khusus_sanksi_and_shows_governance_badges(): void
    {
        $sanctionedEmp = Employee::factory()->create([
            'nama' => 'KARYAWAN SANKSI TEST',
            'jabatan' => 'Diperbantukan Bagian Operasional',
            'tanggal_berakhir_sanksi' => Carbon::today()->addDays(30)->toDateString(),
        ]);

        $normalEmp = Employee::factory()->create([
            'nama' => 'KARYAWAN NORMAL TEST',
            'tanggal_berakhir_sanksi' => null,
        ]);

        $response = $this->actingAs($this->user)->get(route('admin.employees.index', [
            'status_khusus' => 'sanksi',
        ]));

        $response->assertStatus(200);
        $response->assertSee('KARYAWAN SANKSI TEST');
        $response->assertDontSee('KARYAWAN NORMAL TEST');
        $response->assertSee('Tata Kelola: <strong>Diperbantukan</strong>', false);
        $response->assertSee('Masa Sanksi s/d');
    }

    public function test_employees_can_be_filtered_by_status_khusus_overflow_and_shows_pool_badges(): void
    {
        $advisorEmp = Employee::factory()->create([
            'nama' => 'KARYAWAN ADVISOR TEST',
            'jabatan' => 'Senior Advisor Agronomi',
        ]);

        $regularEmp = Employee::factory()->create([
            'nama' => 'KARYAWAN REGULAR TEST',
            'jabatan' => 'Mandor Panen',
        ]);

        $response = $this->actingAs($this->user)->get(route('admin.employees.index', [
            'status_khusus' => 'overflow',
        ]));

        $response->assertStatus(200);
        $response->assertSee('KARYAWAN ADVISOR TEST');
        $response->assertDontSee('KARYAWAN REGULAR TEST');
        $response->assertSee('Tata Kelola: <strong>Jabatan Fungsional</strong>', false);
        $response->assertSee('Jabatan Fungsional');
    }

    public function test_employees_can_be_filtered_by_status_khusus_rangkap(): void
    {
        $rangkapEmp = Employee::factory()->create([
            'nama' => 'KARYAWAN RANGKAP TEST',
            'jabatan' => 'Asisten Tanaman',
        ]);
        $rangkapEmp->jobHistories()->create([
            'jabatan' => 'Pj. Kepala Bagian Tanaman',
            'unit_kerja' => 'Kantor Direksi',
            'status_penugasan' => 'Pjs',
            'tmt_awal' => Carbon::today()->subMonths(2),
            'status_riwayat' => 'Aktif',
        ]);

        $singleEmp = Employee::factory()->create([
            'nama' => 'KARYAWAN SINGLE TEST',
            'jabatan' => 'Mandor Panen',
        ]);

        $response = $this->actingAs($this->user)->get(route('admin.employees.index', [
            'status_khusus' => 'rangkap',
        ]));

        $response->assertStatus(200);
        $response->assertSee('KARYAWAN RANGKAP TEST');
        $response->assertDontSee('KARYAWAN SINGLE TEST');
        $response->assertSee('Tata Kelola: <strong>Tugas Rangkap</strong>', false);
    }

    public function test_employee_table_renders_correct_columns_order_and_domain_badges(): void
    {
        $employee = Employee::factory()->create([
            'nama' => 'SURYA AGRO TEST',
            'nik' => '13009988',
            'jabatan' => 'Asisten Tanaman',
            'unit_kerja' => 'Kebun Gunung Emas',
            'level' => 'Karpim',
            'rm_level' => 'RM-3',
            'golongan' => 'IIIB/02',
        ]);

        $response = $this->actingAs($this->user)->get(route('admin.employees.index'));

        $response->assertStatus(200);

        // Verify table header sequence in HTML: Karyawan -> Jabatan & Unit Kerja -> Bidang -> Strata -> RM Band -> Golongan -> Aksi
        $content = $response->getContent();
        $pegawaiPos = strpos($content, "sortBy('nama')");
        $jabatanPos = strpos($content, "sortBy('jabatan')");
        $bidangPos = preg_match('/<th[^>]*>\s*Bidang\s*<\/th>/', $content, $bidangMatch, PREG_OFFSET_CAPTURE) ? $bidangMatch[0][1] : false;
        $strataPos = strpos($content, "sortBy('level')");
        $eselonPos = strpos($content, "sortBy('rm_level')");
        $golonganPos = strpos($content, "sortBy('golongan')");
        $aksiPos = preg_match('/>\s*Aksi\s*<\/th>/', $content, $aksiMatch, PREG_OFFSET_CAPTURE) ? $aksiMatch[0][1] : false;

        $this->assertNotFalse($pegawaiPos, 'Header Karyawan (sort=nama) harus ada');
        $this->assertNotFalse($jabatanPos, 'Header Jabatan & Unit Kerja (sort=jabatan) harus ada');
        $this->assertNotFalse($strataPos, 'Header Strata (sort=level) harus ada');
        $this->assertNotFalse($eselonPos, 'Header RM Band (sort=rm_level) harus ada');
        $this->assertNotFalse($golonganPos, 'Header Golongan (sort=golongan) harus ada');
        $this->assertNotFalse($aksiPos, 'Header Aksi harus ada');

        $this->assertTrue($pegawaiPos < $jabatanPos, 'Karyawan harus sebelum Jabatan & Unit Kerja');
        $this->assertNotFalse($bidangPos, 'Header Bidang harus ada');
        $this->assertTrue($jabatanPos < $bidangPos, 'Jabatan & Unit Kerja harus sebelum Bidang');
        $this->assertTrue($bidangPos < $strataPos, 'Bidang harus sebelum Strata');
        $this->assertTrue($strataPos < $eselonPos, 'Strata harus sebelum RM Band');
        $this->assertTrue($eselonPos < $golonganPos, 'RM Band harus sebelum Golongan');
        $this->assertTrue($golonganPos < $aksiPos, 'Golongan harus sebelum Aksi');

        // Verify row badges
        $response->assertSee('SURYA AGRO TEST');
        $response->assertSee('Kebun Gunung Emas');
        $response->assertSee('TAN'); // Bidang micro-badge
        $response->assertSee('Karpim'); // Strata
        $response->assertSee('RM-3'); // RM Band
        $response->assertSee('IIIB/02'); // Golongan
    }

    public function test_ckp_and_non_sanction_diperbantukan_pool_positions_are_classified_and_counted_accurately(): void
    {
        Position::create(['nama' => 'Advisor', 'level' => 'Karpim', 'rm_level' => 'RM-2', 'is_overflow' => true, 'is_diperban' => false, 'is_ckp' => false]);
        Position::create(['nama' => 'Asisten Diperbantukan', 'level' => 'Karpim', 'rm_level' => 'RM-3', 'is_overflow' => true, 'is_diperban' => true, 'is_ckp' => false]);
        Position::create(['nama' => 'CKP Asisten Afdeling', 'level' => 'Karpim', 'rm_level' => 'RM-3', 'is_overflow' => true, 'is_diperban' => false, 'is_ckp' => true]);

        Employee::factory()->create(['nama' => 'ANDI FUNGSIONAL', 'jabatan' => 'Advisor', 'level' => 'Karpim', 'rm_level' => 'RM-2', 'tanggal_berakhir_sanksi' => null]);
        Employee::factory()->create(['nama' => 'BUDI DIPERBANTUKAN', 'jabatan' => 'Asisten Diperbantukan', 'level' => 'Karpim', 'rm_level' => 'RM-3', 'tanggal_berakhir_sanksi' => null]);
        Employee::factory()->create(['nama' => 'CITRA CKP TRANSISI', 'jabatan' => 'CKP Asisten Afdeling', 'level' => 'Karpim', 'rm_level' => 'RM-3', 'tanggal_berakhir_sanksi' => null]);

        // Unfiltered index shows exact chip KPI counts matching all 3 pool categories
        $index = $this->actingAs($this->user)->get(route('admin.employees.index'))->assertOk();
        $index->assertViewHas('kpi', fn (array $kpi) => $kpi['overflow'] === 1 && $kpi['sanksi'] === 1 && $kpi['ckp'] === 1);

        // CKP filter shows only CKP with CKP (Transisi) badge, and is NOT mixed into Jabatan Fungsional (overflow)
        $ckpResponse = $this->actingAs($this->user)->get(route('admin.employees.index', ['status_khusus' => 'ckp']))->assertOk();
        $ckpResponse->assertSee('CITRA CKP TRANSISI')
            ->assertDontSee('ANDI FUNGSIONAL')
            ->assertDontSee('BUDI DIPERBANTUKAN')
            ->assertSee('Tata Kelola: <strong>CKP (Transisi)</strong>', false);

        $advisorResponse = $this->actingAs($this->user)->get(route('admin.employees.index', ['status_khusus' => 'overflow']))->assertOk();
        $advisorResponse->assertSee('ANDI FUNGSIONAL')
            ->assertDontSee('CITRA CKP TRANSISI')
            ->assertDontSee('BUDI DIPERBANTUKAN');

        // Diperbantukan filter includes pool Diperbantukan even when tanggal_berakhir_sanksi is null
        $diperbanResponse = $this->actingAs($this->user)->get(route('admin.employees.index', ['status_khusus' => 'sanksi']))->assertOk();
        $diperbanResponse->assertSee('BUDI DIPERBANTUKAN')
            ->assertDontSee('ANDI FUNGSIONAL')
            ->assertDontSee('CITRA CKP TRANSISI')
            ->assertSee('Tata Kelola: <strong>Diperbantukan</strong>', false);
    }
}
