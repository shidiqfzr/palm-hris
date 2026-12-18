<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\EmployeeAssessment;
use App\Models\EmployeeDeletionArchive;
use App\Models\Evaluation;
use App\Models\JobHistory;
use App\Models\Position;
use App\Models\Training;
use App\Models\Unit;
use App\Models\User;
use App\Services\Formasi\MasterFormasiService;
use App\Support\HrisPermission;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class EmployeeCrudTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'kabag_sdm']);
    }

    public function test_admin_can_create_employee_with_auto_retirement_and_initial_job_history(): void
    {
        $nik = '88990011';

        // Clean up if already exists from prior run
        Employee::where('nik', $nik)->delete();

        // Ensure the unit and position exist and are linked to satisfy validation
        $unit = Unit::firstOrCreate(['nama' => 'Kebun Inti Gunung Meliau'], ['kode' => 'KIGM', 'wilayah' => 'Lainnya', 'is_active' => true]);
        $pos = Position::firstOrCreate(['nama' => 'Asisten Afdeling', 'level' => 'Karpim'], ['is_active' => true]);
        $unit->positions()->syncWithoutDetaching([$pos->id => ['kuota' => 1]]);

        $postData = [
            'nik' => $nik,
            'nama' => 'Budi Prasetyo Testing',
            'jabatan' => 'Asisten Afdeling',
            'unit_kerja' => 'Kebun Inti Gunung Meliau',
            'level' => 'Karpim',
            'golongan' => 'IIIA/00',
            'tanggal_lahir' => '1988-06-15',
            'tmt_bekerja' => '2015-01-01',
            'tanggal_dalam_jabatan' => '2023-01-01',
            'job_grade' => 11,
            'person_grade' => 11,
            'status_karyawan' => 'Tetap (PKWTT)',
            'pendidikan_terakhir' => 'D4 / S1',
            'sekolah' => 'Universitas Tanjungpura',
            'jurusan' => 'Teknik Informatika',
            // tanggal_pensiun intentionally left empty!
        ];

        $response = $this->actingAs($this->admin)->post(route('admin.employees.store'), $postData);

        $response->assertRedirect(route('admin.employees.index'));
        $response->assertSessionHas('success');

        // 1. Verify Employee created with auto-calculated retirement date & uppercase name
        $employee = Employee::where('nik', $nik)->first();
        $this->assertNotNull($employee);
        $this->assertEquals('BUDI PRASETYO TESTING', $employee->nama);
        $this->assertSame('Universitas Tanjungpura', $employee->sekolah);
        $this->assertSame('Teknik Informatika', $employee->jurusan);
        $this->assertEquals('2044-06-01', $employee->tanggal_pensiun->toDateString()); // 1988 + 56 = 2044, startOfMonth of June

        // 2. Verify initial JobHistory was atomically created
        $history = JobHistory::where('employee_nik', $nik)->first();
        $this->assertNotNull($history);
        $this->assertEquals('Asisten Afdeling', $history->jabatan);
        $this->assertEquals('Kebun Inti Gunung Meliau', $history->unit_kerja);
        $this->assertEquals('PENUGASAN', $history->jenis_mutasi);
        $this->assertNull($history->tmt_akhir);

        // Clean up
        $employee->delete();
    }

    public function test_validation_rejects_invalid_nik(): void
    {
        // Case 1: Short NIK (5 digits)
        $response = $this->actingAs($this->admin)->post(route('admin.employees.store'), [
            'nik' => '12345',
            'nama' => 'Test Invalid',
            'jabatan' => 'Mandor',
            'unit_kerja' => 'Kebun Ngabang',
            'level' => 'Karpel',
        ]);
        $response->assertSessionHasErrors('nik');

        // Case 2: Alphanumeric NIK (contains letters)
        $response2 = $this->actingAs($this->admin)->post(route('admin.employees.store'), [
            'nik' => '1234567A',
            'nama' => 'Test Invalid',
            'jabatan' => 'Mandor',
            'unit_kerja' => 'Kebun Ngabang',
            'level' => 'Karpel',
        ]);
        $response2->assertSessionHasErrors('nik');
    }

    public function test_admin_can_update_employee_data(): void
    {
        $nik = '88990022';
        Employee::where('nik', $nik)->delete();

        $employee = Employee::create([
            'nik' => $nik,
            'nama' => 'SITI AMINAH',
            'jabatan' => 'Kerani Tata Usaha',
            'unit_kerja' => 'Kebun Parindu',
            'level' => 'Karpel',
            'golongan' => 'IIB/02',
            'tanggal_lahir' => '1990-03-10',
            'tanggal_pensiun' => '2046-04-01',
            'tanggal_dalam_jabatan' => '2020-01-01',
            'job_grade' => 4,
            'person_grade' => 4,
        ]);

        $response = $this->actingAs($this->admin)->put(route('admin.employees.update', $nik), [
            'nama' => 'Siti Aminah Updated',
            'jabatan' => 'Kerani Kepala',
            'unit_kerja' => 'Kebun Parindu',
            'level' => 'Karpel',
            'golongan' => 'IIC/00',
            'tanggal_lahir' => '1990-03-10',
            'job_grade' => 5,
            'person_grade' => 5,
            'status_karyawan' => 'Tetap (PKWTT)',
        ]);

        $response->assertRedirect(route('admin.employees.index'));

        $employee->refresh();
        $this->assertEquals('SITI AMINAH UPDATED', $employee->nama);
        // jabatan dan golongan tidak boleh berubah via form edit (SSOT rules)
        $this->assertEquals(5, $employee->job_grade);

        // Clean up
        $employee->delete();
    }

    public function test_directory_selection_uses_real_named_checkboxes_for_keyboard_users(): void
    {
        foreach (['88990041' => 'KARYAWAN SATU', '88990042' => 'KARYAWAN DUA'] as $nik => $nama) {
            Employee::create([
                'nik' => $nik,
                'nama' => $nama,
                'jabatan' => 'Operator Pabrik',
                'unit_kerja' => 'PKS Parindu',
                'level' => 'Karpel',
            ]);
        }

        $response = $this->actingAs($this->admin)->get(route('admin.employees.index'));

        $response->assertOk()
            ->assertSee('type="checkbox"', false)
            ->assertSee('aria-label="Pilih KARYAWAN SATU"', false)
            ->assertSee('aria-label="Pilih KARYAWAN DUA"', false)
            // The row avatar (initials when there is no photo) sits in the selection column and the real checkbox overlays it.
            ->assertSee('role="img" aria-label="KARYAWAN SATU"', false)
            ->assertSee('peer-checked:opacity-100', false)
            ->assertSee('[td:has(:checked)_&]:opacity-0', false)
            // Page selection is the shared table checkbox (with an indeterminate state for a partial page).
            ->assertSee('aria-label="Pilih semua di halaman ini"', false)
            ->assertSee('x-bind:indeterminate=', false)
            ->assertSee('role="status"', false)
            ->assertDontSee('Pilih Semua Karyawan di Halaman Ini (Tips');
    }

    public function test_admin_can_delete_employee(): void
    {
        $nik = '88990033';
        Employee::where('nik', $nik)->delete();

        $employee = Employee::create([
            'nik' => $nik,
            'nama' => 'KARYAWAN DIHAPUS',
            'jabatan' => 'Operator Pabrik',
            'unit_kerja' => 'PKS Parindu',
            'level' => 'Karpel',
        ]);

        JobHistory::create([
            'employee_nik' => $nik,
            'jabatan' => 'Operator Pabrik',
            'unit_kerja' => 'PKS Parindu',
            'tmt_awal' => '2022-01-01',
        ]);

        $response = $this->actingAs($this->admin)->delete(route('admin.employees.destroy', $nik), ['reason' => 'Data ganda hasil impor Excel']);

        $response->assertRedirect(route('admin.employees.index'));
        $this->assertNull(Employee::where('nik', $nik)->first());
        $this->assertEquals(0, JobHistory::where('employee_nik', $nik)->count());

        // The placement history survives in the archive together with the reason.
        $archive = EmployeeDeletionArchive::where('employee_nik', $nik)->sole();
        $this->assertSame('Data ganda hasil impor Excel', $archive->reason);
        $this->assertSame('Operator Pabrik', $archive->job_histories[0]['jabatan']);
    }

    public function test_single_delete_requires_a_reason(): void
    {
        $employee = Employee::factory()->create(['nik' => '77112266']);

        $this->actingAs($this->admin)
            ->delete(route('admin.employees.destroy', $employee->nik), ['reason' => 'singkat'])
            ->assertSessionHasErrors('reason');

        $this->assertDatabaseHas('employees', ['nik' => $employee->nik]);
        $this->assertSame(0, EmployeeDeletionArchive::count());
    }

    public function test_admin_can_access_create_form_with_master_dropdowns(): void
    {
        $response = $this->actingAs($this->admin)->get(route('admin.employees.create'));

        $response->assertOk();
        $response->assertViewHas(['groupedUnits', 'religions', 'genders', 'levels', 'familyStatuses', 'educationLevels']);
        $response->assertSee('name="jenis_kelamin"', false);
        $response->assertSee('name="unit_kerja"', false);
        $response->assertSee('name="agama"', false);
        $response->assertSee('name="susunan_keluarga"', false);
        $response->assertSee('name="pendidikan_terakhir"', false);
        $response->assertSee('name="sekolah"', false);
        $response->assertSee('name="jurusan"', false);
        $response->assertSee('Regional Office (Kantor Direksi Pontianak)');
    }

    public function test_admin_can_access_edit_form_with_master_dropdowns(): void
    {
        $nik = '88990044';
        Employee::where('nik', $nik)->delete();

        $employee = Employee::create([
            'nik' => $nik,
            'nama' => 'TESTING DROPDOWN EDIT',
            'jabatan' => 'Asisten Tanaman',
            'unit_kerja' => 'Kebun Ngabang',
            'level' => 'Karpim',
            'jenis_kelamin' => 'L',
            'agama' => 'Islam',
            'susunan_keluarga' => 'K/2',
            'pendidikan_terakhir' => 'D4 / S1',
            'sekolah' => 'Universitas Tanjungpura',
            'jurusan' => 'Teknik Informatika',
        ]);

        $response = $this->actingAs($this->admin)->get(route('admin.employees.edit', $nik));

        $response->assertOk();
        $response->assertViewHas(['groupedUnits', 'religions', 'genders', 'levels', 'familyStatuses', 'educationLevels']);
        $response->assertSee('name="jenis_kelamin"', false);
        $response->assertSee('name="unit_kerja"', false);
        $response->assertSee('Kebun Ngabang');

        // Also test show view renders gender and education details
        $showResponse = $this->actingAs($this->admin)->get(route('admin.employees.show', $nik));
        $showResponse->assertOk();
        $showResponse->assertSee('Jenis Kelamin');
        $showResponse->assertSee('Laki-laki (L)');
        $showResponse->assertSee('Universitas Tanjungpura');
        $showResponse->assertSee('Teknik Informatika');

        $employee->delete();
    }

    public function test_employee_rm_level_follows_the_formasi_jabatan_and_cannot_be_overridden(): void
    {
        $nik = '88990055';
        Employee::where('nik', $nik)->delete();

        $unit = Unit::firstOrCreate(['nama' => 'Kebun Inti Gunung Meliau'], ['kode' => 'KIGM', 'wilayah' => 'Lainnya', 'is_active' => true]);
        $pos = Position::firstOrCreate(['nama' => 'Asisten Afdeling', 'level' => 'Karpim'], ['is_active' => true]);
        $pos->update(['rm_level' => 'RM-3']);
        $unit->positions()->syncWithoutDetaching([$pos->id => ['kuota' => 1]]);

        $postData = [
            'nik' => $nik,
            'nama' => 'TESTING RM FORMASI',
            'jabatan' => 'Asisten Afdeling',
            'unit_kerja' => 'Kebun Inti Gunung Meliau',
            'level' => 'Karpim',
            'rm_level' => 'RM-2',
            'golongan' => 'IIIA/00',
            'job_grade' => 11,
            'person_grade' => 11,
            'status_karyawan' => 'Tetap (PKWTT)',
        ];

        // 1. RM Band yang berbeda dari formasi jabatan ditolak
        $this->actingAs($this->admin)->post(route('admin.employees.store'), $postData)->assertSessionHasErrors('rm_level');
        $this->assertNull(Employee::where('nik', $nik)->first());

        // 2. RM Band kosong diturunkan dari formasi jabatan
        $this->actingAs($this->admin)->post(route('admin.employees.store'), array_merge($postData, ['rm_level' => '']))
            ->assertRedirect(route('admin.employees.index'));

        $employee = Employee::where('nik', $nik)->firstOrFail();
        $this->assertEquals('RM-3', $employee->rm_level);

        // 3. Form edit menampilkan RM Band hanya-baca
        $this->actingAs($this->admin)->get(route('admin.employees.edit', $nik))
            ->assertOk()
            ->assertViewHas('rmLevels')
            ->assertSee('name="rm_level"', false);

        // 4. Pembaruan tidak dapat mengubah RM Band
        $this->actingAs($this->admin)->put(route('admin.employees.update', $nik), array_merge($postData, ['rm_level' => 'RM-1']))
            ->assertRedirect(route('admin.employees.index'));

        $this->assertEquals('RM-3', $employee->refresh()->rm_level);

        $employee->delete();
    }

    public function test_store_rejects_employee_beyond_the_formasi_quota_and_unseated_positions(): void
    {
        $unit = Unit::firstOrCreate(['nama' => 'Kebun Kuota Form'], ['kode' => 'KKF', 'wilayah' => 'Lainnya', 'is_active' => true]);
        $pos = Position::firstOrCreate(['nama' => 'Manajer Kuota Form', 'level' => 'Karpim'], ['rm_level' => 'RM-1', 'is_active' => true]);
        $unit->positions()->syncWithoutDetaching([$pos->id => ['kuota' => 1, 'bidang' => 'TAN']]);

        $payload = fn (string $nik, string $jabatan = 'Manajer Kuota Form') => [
            'nik' => $nik,
            'nama' => 'KARYAWAN KUOTA',
            'jabatan' => $jabatan,
            'unit_kerja' => 'Kebun Kuota Form',
            'level' => 'Karpim',
            'golongan' => 'IVA/00',
            'job_grade' => 15,
            'person_grade' => 15,
            'status_karyawan' => 'Tetap (PKWTT)',
        ];

        $this->actingAs($this->admin)->post(route('admin.employees.store'), $payload('88770001'))
            ->assertRedirect(route('admin.employees.index'));

        // Kursi kedua melebihi kuota
        $this->actingAs($this->admin)->post(route('admin.employees.store'), $payload('88770002'))
            ->assertSessionHasErrors('jabatan');
        $this->assertDatabaseMissing('employees', ['nik' => '88770002']);

        // Jabatan di luar formasi unit ditolak walaupun unit sudah memiliki formasi lain
        $this->actingAs($this->admin)->post(route('admin.employees.store'), $payload('88770003', 'Jabatan Tanpa Kursi'))
            ->assertSessionHasErrors('jabatan');
        $this->assertDatabaseMissing('employees', ['nik' => '88770003']);
    }

    public function test_store_accepts_an_opened_pool_jabatan_beyond_any_quota_and_rejects_it_where_it_is_not_opened(): void
    {
        $opened = Unit::firstOrCreate(['nama' => 'Group Manager Kalbar Uji'], ['kode' => 'GMK', 'wilayah' => 'Lainnya', 'is_active' => true]);
        $closed = Unit::firstOrCreate(['nama' => 'Group Manager Kalselteng Uji'], ['kode' => 'GMS', 'wilayah' => 'Lainnya', 'is_active' => true]);
        $service = new MasterFormasiService;
        $advisor = $service->createPoolPosition(['nama' => 'Advisor Uji RM-2', 'jenis' => 'advisor', 'rm_level' => 'RM-2'], $this->admin);
        $service->openPoolPosition($opened, $advisor, $this->admin);

        $payload = fn (string $nik, string $unitName) => [
            'nik' => $nik,
            'nama' => 'ADVISOR UJI',
            'jabatan' => 'Advisor Uji RM-2',
            'unit_kerja' => $unitName,
            'level' => 'Karpim',
            'golongan' => 'IVA/00',
            'job_grade' => 15,
            'person_grade' => 15,
            'status_karyawan' => 'Tetap (PKWTT)',
        ];

        // A pool Jabatan has no quota: two Advisors fit in the unit where it is opened.
        $this->actingAs($this->admin)->post(route('admin.employees.store'), $payload('88780001', $opened->nama))->assertRedirect(route('admin.employees.index'));
        $this->actingAs($this->admin)->post(route('admin.employees.store'), $payload('88780002', $opened->nama))->assertRedirect(route('admin.employees.index'));
        $this->assertDatabaseHas('employees', ['nik' => '88780002', 'jabatan' => 'Advisor Uji RM-2']);

        // Not opened in this unit: rejected like any Jabatan outside the unit's Master Formasi.
        $this->actingAs($this->admin)->post(route('admin.employees.store'), $payload('88780003', $closed->nama))->assertSessionHasErrors('jabatan');
        $this->assertDatabaseMissing('employees', ['nik' => '88780003']);
    }

    public function test_create_form_follows_position_control_and_form_accessibility_rules(): void
    {
        $html = $this->actingAs($this->admin)->get(route('admin.employees.create'))->assertOk()->getContent();

        // Master formasi hanya diubah melalui Master Data, tidak dari form karyawan
        $this->assertStringNotContainsString('Unit Baru', $html);
        $this->assertStringNotContainsString('Jabatan Baru', $html);
        $this->assertStringNotContainsString('Tambah Unit Baru', $html);

        // Label terhubung ke kontrol, tanda wajib, dan perlindungan klik ganda
        $this->assertStringContainsString('for="nikInput"', $html);
        $this->assertStringContainsString('id="nikInput"', $html);
        $this->assertStringContainsString('for="jabatanInput"', $html);
        $this->assertStringContainsString('role="radiogroup"', $html);
        $this->assertStringContainsString('wajib diisi', $html);
        $this->assertStringContainsString("addEventListener('submit'", $html);
        $this->assertMatchesRegularExpression('/<input[^>]*id="rmLevelInput"[^>]*readonly/', $html);
        $this->assertStringContainsString('for="bidangInput"', $html);
        $this->assertMatchesRegularExpression('/<input[^>]*id="bidangInput"[^>]*readonly/', $html);
        $this->assertStringContainsString('bidangLabels: initialData.bidangLabels', $html);
        $this->assertStringContainsString('bupTahun: initialData.bupTahun', $html);

        // Jalur masuk hanya berisi jalur baku, tanpa pilihan di luar pedoman
        foreach (['value="CKP"', 'value="Talent Scouting"', 'value="RBB"', 'value="Reguler"'] as $option) {
            $this->assertStringContainsString($option, $html);
        }
        $this->assertDoesNotMatchRegularExpression('/<select[^>]*id="jalur_masuk".*?<option value="">/s', $html, 'Jalur masuk wajib diisi dan tidak boleh punya opsi kosong.');
        $this->assertStringNotContainsString('Pro Hire', $html);
        $this->assertStringNotContainsString('value="Lainnya"', $html);

        // Foto bersifat opsional tanpa label tambahan
        $this->assertStringNotContainsString('>Opsional<', $html);

        // Semua dropdown formulir memakai custom listbox hijau perkebunan (tanpa popup OS biru)
        $this->assertStringContainsString('data-form-select="agama"', $html);
        $this->assertStringContainsString('data-form-select="status_karyawan"', $html);
        $this->assertStringContainsString('data-form-select="jabatan"', $html);
        $this->assertStringContainsString('role="listbox"', $html);
        $this->assertStringContainsString('bg-primary-50 text-primary-800', $html);
    }

    public function test_check_nik_reports_availability_without_exposing_personal_data(): void
    {
        Employee::factory()->create(['nik' => '88550001', 'nama' => 'RAHASIA KARYAWAN']);

        $taken = $this->actingAs($this->admin)->getJson(route('admin.employees.checkNik', ['nik' => '88550001']));
        $taken->assertOk()->assertJson(['valid' => true, 'exists' => true]);
        $this->assertStringNotContainsString('RAHASIA', $taken->getContent());

        $this->actingAs($this->admin)->getJson(route('admin.employees.checkNik', ['nik' => '88550002']))
            ->assertOk()->assertJson(['valid' => true, 'exists' => false, 'url' => null]);

        $this->actingAs($this->admin)->getJson(route('admin.employees.checkNik', ['nik' => '123']))
            ->assertStatus(422)->assertJson(['valid' => false]);

        Auth::guard('web')->logout();
        $this->getJson(route('admin.employees.checkNik', ['nik' => '88550001']))->assertUnauthorized();
    }

    public function test_failed_submission_shows_error_summary_and_inline_error_state(): void
    {
        $html = $this->actingAs($this->admin)->from(route('admin.employees.create'))
            ->followingRedirects()
            ->post(route('admin.employees.store'), ['nik' => '12', 'nama' => ''])
            ->assertOk()->getContent();

        $this->assertStringContainsString('id="errorSummary"', $html);
        $this->assertStringContainsString('isian perlu diperbaiki', $html);
        $this->assertStringContainsString('aria-invalid="true"', $html);
        $this->assertStringContainsString('border-danger', $html);
        $this->assertStringContainsString('href="#nikInput"', $html);
    }

    public function test_store_accepts_each_standard_entry_channel_and_rejects_others(): void
    {
        $unit = Unit::firstOrCreate(['nama' => 'Kebun Jalur Form'], ['kode' => 'KJF', 'wilayah' => 'Lainnya', 'is_active' => true]);
        $pos = Position::firstOrCreate(['nama' => 'Asisten Jalur Form', 'level' => 'Karpim'], ['rm_level' => 'RM-3', 'is_active' => true]);
        $unit->positions()->syncWithoutDetaching([$pos->id => ['kuota' => 5, 'bidang' => 'TAN']]);

        $payload = fn (string $nik, string $jalur) => [
            'nik' => $nik,
            'nama' => 'KARYAWAN JALUR',
            'jabatan' => 'Asisten Jalur Form',
            'unit_kerja' => 'Kebun Jalur Form',
            'level' => 'Karpim',
            'golongan' => 'IIIA/00',
            'job_grade' => 12,
            'person_grade' => 12,
            'status_karyawan' => 'Tetap (PKWTT)',
            'jalur_masuk' => $jalur,
        ];

        foreach (['CKP' => '88660001', 'Talent Scouting' => '88660002', 'RBB' => '88660003', 'Reguler' => '88660004'] as $jalur => $nik) {
            $this->actingAs($this->admin)->post(route('admin.employees.store'), $payload($nik, $jalur))
                ->assertRedirect(route('admin.employees.index'));
            $this->assertDatabaseHas('employees', ['nik' => $nik, 'jalur_masuk' => $jalur]);
        }

        $this->actingAs($this->admin)->post(route('admin.employees.store'), $payload('88660005', 'Pro Hire'))
            ->assertSessionHasErrors('jalur_masuk');
    }

    public function test_api_unit_positions_returns_filtered_positions_by_level(): void
    {
        // 1. Setup a specific Unit and Positions
        $unitName = 'Testing Unit API';
        $unit = Unit::create([
            'nama' => $unitName,
            'kode' => 'TUA',
            'wilayah' => 'Lainnya',
            'is_active' => true,
        ]);

        $posKarpim = Position::create([
            'nama' => 'Manajer Testing',
            'level' => 'Karpim',
            'is_active' => true,
        ]);

        $posKarpel = Position::create([
            'nama' => 'Kerani Testing',
            'level' => 'Karpel',
            'is_active' => true,
        ]);

        $unit->positions()->attach([
            $posKarpim->id => ['kuota' => 1],
            $posKarpel->id => ['kuota' => 2],
        ]);

        // 2. Request without level should return all
        $responseAll = $this->actingAs($this->admin)->getJson(route('admin.api.unit-positions', [
            'unit_name' => $unitName,
        ]));
        $responseAll->assertOk();
        $responseAll->assertJsonFragment(['positions' => ['Manajer Testing', 'Kerani Testing']]);

        // 3. Request with Karpim level should return only Karpim position
        $responseKarpim = $this->actingAs($this->admin)->getJson(route('admin.api.unit-positions', [
            'unit_name' => $unitName,
            'level' => 'Karpim',
        ]));
        $responseKarpim->assertOk();
        $responseKarpim->assertJsonFragment(['positions' => ['Manajer Testing']]);
        $responseKarpim->assertJsonMissing(['Kerani Testing']);

        // 4. Request with Karpel level should return only Karpel position
        $responseKarpel = $this->actingAs($this->admin)->getJson(route('admin.api.unit-positions', [
            'unit_name' => $unitName,
            'level' => 'Karpel',
        ]));
        $responseKarpel->assertOk();
        $responseKarpel->assertJsonFragment(['positions' => ['Kerani Testing']]);
        $responseKarpel->assertJsonMissing(['Manajer Testing']);

        // Clean up
        $unit->positions()->detach();
        $unit->delete();
        $posKarpim->delete();
        $posKarpel->delete();
    }

    public function test_api_classify_position_returns_formasi_bidang_and_rm_band(): void
    {
        $unit = Unit::create([
            'nama' => 'Kebun Classify Test',
            'kode' => 'KCT',
            'wilayah' => 'Kalimantan Barat',
            'is_active' => true,
        ]);

        $position = Position::create([
            'nama' => 'Asisten Tanaman Classify',
            'level' => 'Karpim',
            'rm_level' => 'RM-3',
            'bidang' => 'TAN',
            'is_active' => true,
        ]);

        $unit->positions()->attach($position->id, [
            'kuota' => 1,
            'bidang' => 'TAN',
        ]);

        $response = $this->actingAs($this->admin)->getJson(route('admin.api.classify-position', [
            'jabatan' => 'Asisten Tanaman Classify',
            'unit_kerja' => 'Kebun Classify Test',
            'level' => 'Karpim',
        ]));

        $response->assertOk()
            ->assertExactJson([
                'bidang' => 'TAN',
                'rm_band' => 'RM-3',
                'bidang_from_formasi' => true,
                'rm_from_formasi' => true,
            ]);
    }

    public function test_employee_creation_fails_if_position_invalid_for_unit(): void
    {
        // Setup a unit and a specific position
        $unitName = 'Validation Test Unit';
        $unit = Unit::create([
            'nama' => $unitName,
            'kode' => 'VTU',
            'wilayah' => 'Lainnya',
            'is_active' => true,
        ]);

        $posValid = Position::create([
            'nama' => 'Posisi Valid Karpim',
            'level' => 'Karpim',
            'is_active' => true,
        ]);

        $unit->positions()->attach($posValid->id, ['kuota' => 1]);

        $nik = '88990099';
        Employee::where('nik', $nik)->delete();

        $postData = [
            'nik' => $nik,
            'nama' => 'Testing Validation',
            'jabatan' => 'Posisi Tidak Valid', // Not attached to unit!
            'unit_kerja' => $unitName,
            'level' => 'Karpim',
            'golongan' => 'IIIA/00',
            'tanggal_lahir' => '1990-01-01',
            'tmt_bekerja' => '2015-01-01',
            'status_karyawan' => 'Tetap (PKWTT)',
        ];

        $response = $this->actingAs($this->admin)->post(route('admin.employees.store'), $postData);

        // Should be redirected back with errors for 'jabatan'
        $response->assertSessionHasErrors('jabatan');
        $this->assertNull(Employee::where('nik', $nik)->first());

        // Now test with valid position
        $postData['jabatan'] = 'Posisi Valid Karpim';
        $responseValid = $this->actingAs($this->admin)->post(route('admin.employees.store'), $postData);
        $responseValid->assertRedirect(route('admin.employees.index'));
        $this->assertNotNull(Employee::where('nik', $nik)->first());

        // Clean up
        $unit->positions()->detach();
        $unit->delete();
        $posValid->delete();
        Employee::where('nik', $nik)->first()->delete();
    }

    public function test_admin_can_bulk_delete_employees(): void
    {
        Employee::whereIn('nik', ['77112233', '77112244'])->delete();

        Employee::create([
            'nik' => '77112233',
            'nama' => 'KARYAWAN BULK SATU',
            'jabatan' => 'Asisten Afdeling',
            'unit_kerja' => 'Kebun Parindu',
            'level' => 'Karpim',
            'golongan' => 'IIIA/00',
            'tanggal_lahir' => '1990-01-01',
            'tmt_bekerja' => '2015-01-01',
        ]);

        Employee::create([
            'nik' => '77112244',
            'nama' => 'KARYAWAN BULK DUA',
            'jabatan' => 'Asisten Afdeling',
            'unit_kerja' => 'Kebun Parindu',
            'level' => 'Karpim',
            'golongan' => 'IIIA/00',
            'tanggal_lahir' => '1992-01-01',
            'tmt_bekerja' => '2016-01-01',
        ]);

        $response = $this->actingAs($this->admin)->post(route('admin.employees.bulkDestroy'), [
            'niks' => ['77112233', '77112244'],
            'reason' => 'Pembersihan data ganda hasil impor',
        ]);

        $response->assertRedirect(route('admin.employees.index'));
        $response->assertSessionHas('success');
        $this->assertSame(2, EmployeeDeletionArchive::count());

        $this->assertDatabaseMissing('employees', ['nik' => '77112233']);
        $this->assertDatabaseMissing('employees', ['nik' => '77112244']);
    }

    public function test_legacy_bulk_delete_route_requires_the_delete_ability(): void
    {
        $employee = Employee::factory()->create(['nik' => '77112255']);

        Gate::define('delete-employee', fn () => false);

        $this->actingAs($this->admin)
            ->post(route('admin.employees.bulkDestroy'), ['niks' => [$employee->nik], 'reason' => 'Pembersihan data ganda'])
            ->assertForbidden();

        $this->assertDatabaseHas('employees', ['nik' => $employee->nik]);
    }

    public function test_employee_pension_lifecycle_helpers(): void
    {
        // Not yet approaching: BUP is more than 6 months away (age 54.5)
        $farDate = Carbon::today()->subYears(54)->subMonths(6)->toDateString();
        $this->assertFalse((new Employee(['tanggal_lahir' => $farDate]))->isApproachingPension());

        // Approaching pension: within 6 months of BUP (age 55 years and 9 months)
        $approachingDate = Carbon::today()->subYears(55)->subMonths(9)->toDateString();
        $empApproaching = new Employee(['tanggal_lahir' => $approachingDate]);
        $this->assertTrue($empApproaching->isApproachingPension());
        $this->assertFalse($empApproaching->isPensionReached());
        $this->assertNotNull($empApproaching->pension_countdown);

        // Pension Reached (age 56.5)
        $pensionDate = Carbon::today()->subYears(56)->subMonths(6)->toDateString();
        $empPension = new Employee(['tanggal_lahir' => $pensionDate]);
        $this->assertFalse($empPension->isApproachingPension());
        $this->assertTrue($empPension->isPensionReached());
    }

    public function test_karpel_can_be_stored_with_the_rm_5_band_of_its_position(): void
    {
        $nik = '88990066';
        Employee::where('nik', $nik)->delete();

        $unit = Unit::firstOrCreate(['nama' => 'Bagian Sekretariat & Hukum'], ['kode' => 'Bagian', 'wilayah' => 'Lainnya', 'is_active' => true]);
        $pos = Position::firstOrCreate(['nama' => 'Satpam'], ['level' => 'Karpel', 'rm_level' => 'RM-5', 'is_active' => true]);
        $unit->positions()->syncWithoutDetaching([$pos->id => ['kuota' => 1]]);

        $response = $this->actingAs($this->admin)->post(route('admin.employees.store'), [
            'nik' => $nik,
            'nama' => 'Karpel Testing',
            'jabatan' => 'Satpam',
            'unit_kerja' => 'Bagian Sekretariat & Hukum',
            'level' => 'Karpel',
            'rm_level' => 'RM-5',
            'golongan' => 'IIA/00',
            'tanggal_lahir' => '1990-06-15',
            'tmt_bekerja' => '2015-01-01',
            'tanggal_dalam_jabatan' => '2023-01-01',
            'job_grade' => 5,
            'person_grade' => 5,
            'status_karyawan' => 'Tetap (PKWTT)',
        ]);

        $response->assertSessionHasNoErrors();
        $this->assertSame('RM-5', Employee::where('nik', $nik)->value('rm_level'));

        Employee::where('nik', $nik)->delete();
    }

    public function test_profile_renders_three_history_tables_with_separate_pagination(): void
    {
        $employee = Employee::factory()->create();

        // One row more than the shared page size, so every table has a second page.
        for ($i = 1; $i <= (int) config('hris.pagination.default') + 1; $i++) {
            JobHistory::create([
                'employee_nik' => $employee->nik,
                'jabatan' => 'Jabatan Riwayat '.$i,
                'unit_kerja' => 'Kebun Riwayat',
                'tmt_awal' => sprintf('2019-%02d-01', $i),
            ]);
            Evaluation::create([
                'employee_nik' => $employee->nik,
                'tahun' => 2000 + $i,
                'sistem_kinerja' => 'SMKBK',
                'bidang_tugas' => 'Bidang Evaluasi '.$i,
            ]);
            Training::create([
                'judul' => 'Pelatihan Profil '.$i,
                'jenis' => 'Teknis',
                'metode' => 'Luring',
                'tanggal_mulai' => sprintf('2024-%02d-01', $i),
                'tanggal_akhir' => sprintf('2024-%02d-02', $i),
                'biaya_tiket_peserta' => 0,
                'biaya_pelatihan' => 0,
                'penyelenggara' => 'Lembaga Profil',
                'nomor_surat' => 'NS/'.$i,
                'tanggal_surat' => '2024-01-01',
                'keterangan' => '-',
                'bidang_pelatihan' => 'Tanaman',
                'jam_belajar_per_hari' => 8,
            ])->employees()->attach($employee->nik);
        }

        $maker = User::factory()->create(['role' => 'kasubbag_sdm']);

        $response = $this->actingAs($maker)->get(route('admin.employees.show', $employee->nik));

        $response->assertOk()
            ->assertSee('aria-label="Halaman pelatihan"', false)
            ->assertSee('aria-label="Halaman evaluasi"', false)
            ->assertSee('aria-label="Halaman riwayat jabatan"', false)
            ->assertSee("gotoPage(2, 'pelatihan_page')", false)
            ->assertSee("gotoPage(2, 'evaluasi_page')", false)
            ->assertSee("gotoPage(2, 'riwayat_jabatan_page')", false)
            ->assertSee('id="per-page-pelatihan_page"', false)
            ->assertSee('id="per-page-evaluasi_page"', false)
            ->assertSee('id="per-page-riwayat_jabatan_page"', false);

        // The four tables (job history, evaluations, assessments, trainings) share one page, so their per-page control ids must not collide.
        preg_match_all('/\sid="(per-page-[^"-]+)"/', $response->getContent(), $matches);
        $this->assertSame(array_unique($matches[1]), $matches[1]);
        $this->assertCount(4, $matches[1]);
    }

    public function test_profile_separates_penilaian_and_pelatihan_tabs_and_respects_permission_gate(): void
    {
        $employee = Employee::factory()->create();

        Evaluation::create([
            'employee_nik' => $employee->nik,
            'tahun' => 2025,
            'sistem_kinerja' => 'APMS',
            'skor_smkbk_9box' => 73.19,
            'performance_rating' => 'Poor',
            'bidang_tugas' => 'TAN',
        ]);

        EmployeeAssessment::create([
            'employee_nik' => $employee->nik,
            'tanggal_pelaksanaan' => '2025-05-01',
            'expired_at' => '2028-05-01',
            'skor' => 4.10,
            'kategori_hasil' => 'Disarankan',
        ]);

        $maker = User::factory()->create(['role' => 'kasubbag_sdm']);

        $response = $this->actingAs($maker)->get(route('admin.employees.show', $employee->nik));

        $response->assertOk()
            ->assertSee('id="tab-penilaian"', false)
            ->assertSee('id="panel-penilaian"', false)
            ->assertSee('id="tab-pelatihan"', false)
            ->assertSee('id="panel-pelatihan"', false)
            ->assertDontSee('Pelatihan &amp; Kinerja', false)
            ->assertDontSee('Pelatihan & Kinerja')
            ->assertDontSee('&amp;amp;', false)
            ->assertDontSee('&AMP;')
            ->assertSee('Skor CLI &amp; 9-Box', false)
            ->assertSee('73,19')
            ->assertSee('text-danger-700', false)
            ->assertSee('Evaluasi Kinerja &amp; 9-Box Tahunan', false);

        // When penilaian.view permission is revoked, Penilaian tab and confidential data are omitted while Pelatihan remains visible.
        Gate::define(HrisPermission::PENILAIAN_VIEW, fn () => false);

        $restricted = $this->actingAs($this->admin)->get(route('admin.employees.show', $employee->nik));

        $restricted->assertOk()
            ->assertDontSee('id="tab-penilaian"', false)
            ->assertDontSee('id="panel-penilaian"', false)
            ->assertDontSee('73,19')
            ->assertSee('id="tab-pelatihan"', false)
            ->assertSee('id="panel-pelatihan"', false);
    }

    public function test_profile_shows_empty_evaluation_cta_and_personal_learning_summary(): void
    {
        $employee = Employee::factory()->create();
        $other = Employee::factory()->create();

        $training1 = Training::create([
            'judul' => 'Pelatihan Agronomi',
            'jenis' => 'Teknis Kelapa Sawit',
            'metode' => 'Klasikal (Tatap Muka)',
            'tanggal_mulai' => '2026-01-10',
            'tanggal_akhir' => '2026-01-12', // 3 days * 8 jam = 24 JPL
            'biaya_tiket_peserta' => 0,
            'biaya_pelatihan' => 0,
            'penyelenggara' => 'Pusat Riset',
            'nomor_surat' => 'ST/01/2026',
            'tanggal_surat' => '2026-01-02',
            'keterangan' => '',
            'bidang_pelatihan' => 'TAN',
            'jam_belajar_per_hari' => 8,
            'jumlah_man_hours' => 48, // 2 participants total
        ]);
        $training1->employees()->attach($employee->nik, ['sertifikat' => 'sertifikat/agronomi.pdf']);
        $training1->employees()->attach($other->nik);

        $training2 = Training::create([
            'judul' => 'Pelatihan K3',
            'jenis' => 'K3 & Sustainability',
            'metode' => 'In-House Training',
            'tanggal_mulai' => '2026-02-05',
            'tanggal_akhir' => '2026-02-06', // 2 days * 6 jam = 12 JPL
            'biaya_tiket_peserta' => 0,
            'biaya_pelatihan' => 0,
            'penyelenggara' => 'Internal',
            'nomor_surat' => 'ST/02/2026',
            'tanggal_surat' => '2026-02-01',
            'keterangan' => '',
            'bidang_pelatihan' => 'UMU',
            'jam_belajar_per_hari' => 6,
            'jumlah_man_hours' => 12,
        ]);
        $training2->employees()->attach($employee->nik);

        $maker = User::factory()->create(['role' => 'kasubbag_sdm']);

        $response = $this->actingAs($maker)->get(route('admin.employees.show', $employee->nik));

        $response->assertOk()
            ->assertSee('Tambah Evaluasi')
            ->assertSee(route('admin.evaluations.create', $employee->nik), false)
            ->assertSee('Belum ada riwayat evaluasi tahunan.')
            ->assertSee('Total Jam Pembelajaran (JPL)')
            ->assertSee('36') // 24 + 12 personal JPL (not 48 + 12 aggregate)
            ->assertSee('Sertifikat Terunggah')
            ->assertSee('50%')
            ->assertSee('dari 2 pelatihan')
            ->assertSee('Kelola Pelatihan');

        $html = $response->getContent();
        $pelatihanPanel = strstr($html, 'id="panel-pelatihan"');
        $this->assertNotFalse($pelatihanPanel);
        $this->assertStringNotContainsString('text-teal-700', $pelatihanPanel);
        $this->assertStringNotContainsString('text-earth-700', $pelatihanPanel);
        $this->assertStringNotContainsString('text-info-700', $pelatihanPanel);
    }

    public function test_penilaian_summary_falls_back_to_latest_calibrated_9box_and_surfaces_expired_assessment(): void
    {
        $employee = Employee::factory()->create([
            'level' => Employee::LEVEL_KARPEL,
            'rm_level' => 'RM-4',
        ]);

        // Newest year (2025) has APMS score only, CLI and 9-Box not calibrated yet.
        Evaluation::create([
            'employee_nik' => $employee->nik,
            'tahun' => 2025,
            'sistem_kinerja' => 'APMS',
            'skor_smkbk_9box' => 100.25,
            'performance_rating' => 'Above Target',
            'bidang_tugas' => 'UMU',
        ]);

        // Prior year (2024) carries the latest calibrated CLI & 9-Box.
        Evaluation::create([
            'employee_nik' => $employee->nik,
            'tahun' => 2024,
            'sistem_kinerja' => 'SMKBK',
            'skor_smkbk_9box' => 101.56,
            'performance_rating' => 'Outstanding',
            'skor_cli_9box' => 88.34,
            'kategori_9box' => 'Promotable 3',
            'bidang_tugas' => 'UMU',
        ]);

        // Expired competency assessment.
        EmployeeAssessment::create([
            'employee_nik' => $employee->nik,
            'tanggal_pelaksanaan' => '2023-05-15',
            'expired_at' => '2026-05-15',
            'skor' => 2.78,
            'kategori_hasil' => 'Masih Dapat Disarankan',
            'keterangan_kompetensi' => '14 Kompetensi',
        ]);

        $maker = User::factory()->create(['role' => 'kasubbag_sdm']);

        $response = $this->actingAs($maker)->get(route('admin.employees.show', $employee->nik));

        $response->assertOk()
            ->assertDontSee('&amp;amp;', false)
            ->assertSee('Skor APMS (2025)')
            ->assertSee('100,25')
            ->assertSee('Above Target')
            ->assertSee('Skor CLI &amp; 9-Box (2024)', false)
            ->assertSee('88,34')
            ->assertSee('Promotable 3')
            ->assertSee('Periode 2025 belum dikategorikan')
            ->assertSee('Asesmen Kompetensi')
            ->assertSee('2,78')
            ->assertSee('Kedaluwarsa')
            ->assertSee('15 Mei 2026')
            ->assertSee('border-danger-200/80', false);
    }

    public function test_profile_hero_follows_ssot_hierarchy_and_exception_driven_status(): void
    {
        $employee = Employee::factory()->create([
            'nama' => 'ADHITYA YUDA ANGGARA',
            'jabatan' => 'Asisten Personalia & Manajemen Kinerja',
            'unit_kerja' => 'Bagian Sumber Daya Manusia',
            'level' => 'Karpim',
            'rm_level' => 'RM-3',
            'golongan' => 'IIIC/04',
            'jalur_masuk' => 'Reguler',
            'tmt_bekerja' => '2012-06-01',
            'tanggal_berakhir_sanksi' => now()->addMonths(3)->toDateString(),
        ]);

        $maker = User::factory()->create(['role' => 'kasubbag_sdm']);

        $response = $this->actingAs($maker)->get(route('admin.employees.show', $employee->nik));

        $response->assertOk()
            // Avatar 80px rounded-full without unconditional "Karyawan Aktif" dot.
            ->assertSee('w-20 h-20 rounded-full', false)
            ->assertDontSee('title="Karyawan Aktif"', false)
            // Tier 2 RM Band chip + Tier 1 active sanction exception, no "Jalur: Reguler" or warning golongan soup.
            ->assertSee('RM-3')
            ->assertSee('Masa Sanksi')
            ->assertDontSee('Jalur: Reguler')
            ->assertDontSee('bg-warning-50 text-warning-800 border border-warning-200">Gol.', false)
            // Tier 4 neutral Bidang micro-chip + neutral Golongan + Indonesian TMT date.
            ->assertSee('UMU')
            ->assertSee('Gol. IIIC/04')
            ->assertSee('TMT 01 Jun 2012')
            // Hero overflow menu ("Aksi Profil") with Edit & Berhentikan + primary Ajukan Mutasi.
            ->assertSee('Aksi Profil')
            ->assertSee('Edit Profil')
            ->assertSee('Berhentikan Karyawan')
            ->assertSee('Ajukan Mutasi')
            // Tab Penilaian creation buttons use soft variant with sm size.
            ->assertSee('bg-primary-50 hover:bg-primary-100', false);
    }

    public function test_profile_tabs_biodata_kepegawaian_and_pelatihan_follow_ssot_standards(): void
    {
        Carbon::setTestNow('2026-12-01');

        try {
            // Active employee far from BUP: birth 1985-05-15 -> BUP 2041-05-01 (computed even if stored date is null).
            $activeEmployee = Employee::factory()->create([
                'jabatan' => 'Asisten Personalia & Manajemen Kinerja',
                'unit_kerja' => 'Bagian Sumber Daya Manusia',
                'level' => 'Karpim',
                'rm_level' => 'RM-3',
                'status_karyawan' => 'Tetap (PKWTT)',
                'status_penugasan' => 'Definitif',
                'jalur_masuk' => 'Reguler',
                'golongan' => 'IIIC/04',
                'job_grade' => '13',
                'person_grade' => '13',
                'tanggal_lahir' => '1985-05-15',
                'tmt_bekerja' => '2012-06-01',
                'tmt_unit_kerja' => '2024-06-01',
                'tanggal_pensiun' => null,
            ]);

            $response = $this->actingAs($this->admin)->get(route('admin.employees.show', $activeEmployee->nik));

            $response->assertOk()
                // Tab 1: Indonesian birth date + tabular-nums + UU PDP confidentiality footer.
                ->assertSee('15 Mei 1985')
                ->assertSee('Data identitas kependudukan dan susunan keluarga (PTKP) bersifat rahasia sesuai pedoman perlindungan data kepegawaian.')
                // Tab 2: Bidang Fungsional, RM Band chip, employment/assignment status, neutral recruitment channel (no text-teal-800).
                ->assertSee('UMU (Umum &amp; SDM)', false)
                ->assertSee('RM-3')
                ->assertSee('Tetap (PKWTT)')
                ->assertSee('Definitif')
                ->assertDontSee('text-teal-800', false)
                ->assertDontSee('fa-route', false)
                // Tab 2: monospaced grade/golongan & effective computed BUP date (1st of birth month + 56y) with neutral color when far in future.
                ->assertSee('font-mono tabular-nums">IIIC/04', false)
                ->assertSee('01 Mei 2041')
                ->assertDontSee('text-warning-700 tabular-nums', false)
                // Tab 2: Tenure badges (Masa Kerja & Masa Dinas Unit).
                ->assertSee('14 th 6 bln')
                ->assertSee('2 th 6 bln')
                // Tab 3: Unified p-6 sm:p-8 section card shell & shared callout for Jabatan Definitif Saat Ini.
                ->assertSee('Jabatan Definitif Saat Ini')
                // Tab 5: No redundant fa-certificate pill header while summary strip remains intact.
                ->assertDontSee('fa-certificate', false)
                ->assertSee('Total Jam Pembelajaran (JPL)');

            // Verify unified tab bar count pills (no info/surface-200 badge soup) and unified Tab 3 card padding.
            $html = $response->getContent();
            $tabListStart = strpos($html, 'role="tablist"');
            $tabListEnd = strpos($html, '<!-- TAB 1: BIODATA PRIBADI -->');
            $this->assertNotFalse($tabListStart);
            $this->assertNotFalse($tabListEnd);
            $tabListHtml = substr($html, $tabListStart, $tabListEnd - $tabListStart);
            $this->assertStringNotContainsString('bg-info-100', $tabListHtml);
            $this->assertStringNotContainsString('bg-surface-200', $tabListHtml);

            $riwayatStart = strpos($html, 'id="panel-riwayat"');
            $riwayatEnd = strpos($html, '<!-- TAB 4: PENILAIAN');
            $this->assertNotFalse($riwayatStart);
            $this->assertNotFalse($riwayatEnd);
            $riwayatHtml = substr($html, $riwayatStart, $riwayatEnd - $riwayatStart);
            $this->assertStringContainsString('p-6 sm:p-8 space-y-5', $riwayatHtml);
            $this->assertStringContainsString('role="status"', $riwayatHtml);

            // Verify fallback computation when stored tanggal_pensiun is NULL in DB.
            Employee::where('nik', $activeEmployee->nik)->update(['tanggal_pensiun' => null]);
            $this->actingAs($this->admin)->get(route('admin.employees.show', $activeEmployee->nik))
                ->assertOk()
                ->assertSee('01 Mei 2041');

            // Approaching pension + sanction + separation archive edge cases.
            $separatedEmployee = Employee::factory()->create([
                'jabatan' => 'Staf Sumber Daya Manusia',
                'unit_kerja' => 'Bagian Sumber Daya Manusia',
                'level' => 'Karpel',
                'rm_level' => 'RM-5',
                'status_karyawan' => 'Kontrak (PKWT)',
                'tanggal_berakhir_kontrak' => '2027-03-31',
                'tanggal_lahir' => '1971-04-15',
                'tanggal_pensiun' => '2027-04-15',
                'tanggal_berakhir_sanksi' => '2026-12-31',
            ]);

            $pensionWarningResponse = $this->actingAs($this->admin)->get(route('admin.employees.show', $separatedEmployee->nik));
            $pensionWarningResponse->assertOk()
                ->assertSee('text-warning-700 tabular-nums', false)
                ->assertSee('Menjelang Pensiun')
                ->assertSee('Kontrak s.d. 31 Mar 2027')
                ->assertSee('Masa Sanksi Indisipliner')
                ->assertSee('Masa Sanksi');

            $separatedEmployee->update([
                'tanggal_berhenti' => '2026-11-30',
                'alasan_berhenti' => 'Pensiun Dini',
                'nomor_sk_berhenti' => 'SK-99/SDM/2026',
                'tanggal_sk_berhenti' => '2026-11-25',
            ]);

            $archiveResponse = $this->actingAs($this->admin)->get(route('admin.employees.show', $separatedEmployee->nik));
            $archiveResponse->assertOk()
                ->assertSee('Catatan Sanksi &amp; Pemberhentian', false)
                ->assertSee('Pensiun Dini')
                ->assertSee('30 November 2026')
                ->assertSee('SK-99/SDM/2026')
                ->assertSee('Tgl. SK 25 Nov 2026')
                // Separated employees no longer trigger active Menjelang Pensiun/BUP exception badges.
                ->assertDontSee('Menjelang Pensiun');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_pelatihan_tab_displays_karpim_pldp_compliance_status(): void
    {
        $karpim = Employee::factory()->create([
            'jabatan' => 'Kepala Sub Bagian Pajak & Asuransi',
            'unit_kerja' => 'Bagian Akuntansi & Keuangan',
            'level' => Employee::LEVEL_KARPIM,
            'rm_level' => 'RM-2',
        ]);

        $maker = User::factory()->create(['role' => 'kasubbag_sdm']);

        $pendingResponse = $this->actingAs($maker)->get(route('admin.employees.show', $karpim->nik));
        $pendingResponse->assertOk()
            ->assertSee('Kepatuhan Kepemimpinan (PLDP II)')
            ->assertSee('Belum tercatat PLDP II pada riwayat pelatihan untuk jenjang jabatan RM-2.');

        $pldpTraining = Training::create([
            'judul' => 'Plantation Leadership Development Program II',
            'jenis' => 'Kepemimpinan',
            'metode' => 'Klasikal (Tatap Muka)',
            'klasifikasi_sertifikasi' => 'PLDP 2',
            'tanggal_mulai' => '2025-07-01',
            'tanggal_akhir' => '2025-07-05',
            'biaya_tiket_peserta' => 0,
            'biaya_pelatihan' => 0,
            'penyelenggara' => 'LPP Agro Nusantara',
            'nomor_surat' => 'ST/PLDP/2025',
            'tanggal_surat' => '2025-06-20',
            'keterangan' => '',
            'bidang_pelatihan' => 'UMU',
            'jam_belajar_per_hari' => 8,
            'jumlah_man_hours' => 40,
        ]);
        $pldpTraining->employees()->attach($karpim->nik);

        $compliantResponse = $this->actingAs($maker)->get(route('admin.employees.show', $karpim->nik));
        $compliantResponse->assertOk()
            ->assertSee('Kepatuhan Kepemimpinan (PLDP II)')
            ->assertSee('Telah memenuhi PLDP II (2025) untuk jenjang jabatan RM-2.');
    }

    public function test_penilaian_tab_caps_danger_kpi_cards_to_at_most_one_per_row(): void
    {
        $karpim = Employee::factory()->create([
            'level' => Employee::LEVEL_KARPIM,
            'rm_level' => 'RM-2',
        ]);

        Evaluation::create([
            'employee_nik' => $karpim->nik,
            'tahun' => 2025,
            'sistem_kinerja' => 'APMS',
            'skor_smkbk_9box' => 55.00,
            'performance_rating' => 'Poor',
            'skor_cli_9box' => 58.00,
            'kategori_9box' => 'Unfit',
            'bidang_tugas' => 'KEU',
        ]);

        EmployeeAssessment::create([
            'employee_nik' => $karpim->nik,
            'tanggal_pelaksanaan' => '2022-04-01',
            'expired_at' => '2025-04-01',
            'skor' => 2.10,
            'kategori_hasil' => 'Belum Disarankan',
        ]);

        $maker = User::factory()->create(['role' => 'kasubbag_sdm']);

        $response = $this->actingAs($maker)->get(route('admin.employees.show', $karpim->nik));
        $response->assertOk()
            ->assertSee('Poor')
            ->assertSee('Unfit')
            ->assertSee('Kedaluwarsa');

        $html = $response->getContent();
        $start = strpos($html, 'aria-label="Ringkasan penilaian karyawan"');
        $end = strpos($html, 'Evaluasi Kinerja &amp; 9-Box Tahunan');
        $this->assertNotFalse($start);
        $this->assertNotFalse($end);

        $kpiGroupHtml = substr($html, $start, $end - $start);
        $this->assertSame(1, substr_count($kpiGroupHtml, 'tracking-wide truncate leading-tight text-danger-700'));
        $this->assertSame(2, substr_count($kpiGroupHtml, 'tracking-wide truncate leading-tight text-warning-700'));
    }
}
