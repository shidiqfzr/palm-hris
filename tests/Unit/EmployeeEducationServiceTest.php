<?php

namespace Tests\Unit;

use App\Models\Employee;
use App\Models\EmployeeEducation;
use App\Models\MasterAuditLog;
use App\Models\User;
use App\Services\EmployeeEducationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * SUT: App\Services\EmployeeEducationService (peringkat jenjang, proyeksi ke employees, sync non-destruktif, dan audit).
 */
class EmployeeEducationServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_ranks_and_syncs_highest_education_while_retaining_earlier_degrees(): void
    {
        $actor = User::factory()->create(['role' => 'kasubbag_sdm']);
        $service = new EmployeeEducationService;

        $employee = Employee::factory()->create([
            'pendidikan_terakhir' => null,
            'sekolah' => null,
            'jurusan' => null,
        ]);

        // 1. Add S1 first
        $s1 = $service->create($employee, [
            'jenjang' => 'D4 / S1',
            'institusi' => 'Universitas Tanjungpura',
            'jurusan' => 'Ilmu Hukum',
            'tahun_lulus' => 2002,
            'gelar' => 'S.H.',
        ], $actor);

        $employee->refresh();
        $this->assertSame('D4 / S1', $employee->pendidikan_terakhir);
        $this->assertSame('Universitas Tanjungpura', $employee->sekolah);
        $this->assertSame('Ilmu Hukum', $employee->jurusan);

        // 2. Add S2 — S1 must remain tracked, while employees projection moves to S2
        $s2 = $service->create($employee, [
            'jenjang' => 'S2',
            'institusi' => 'Institut Teknologi Pembangunan Surabaya',
            'jurusan' => 'Magister Kenotariatan',
            'tahun_lulus' => 2010,
            'gelar' => 'M.Kn.',
        ], $actor);

        // 3. Add SMA / SMK out of order — projection must stay S2
        $sma = $service->create($employee, [
            'jenjang' => 'SMA / SMK',
            'institusi' => 'SMAN 1 Pontianak',
            'jurusan' => 'IPS',
            'tahun_lulus' => 1998,
        ], $actor);

        $ordered = $service->listForEmployee($employee);
        $this->assertSame([$s2->id, $s1->id, $sma->id], $ordered->pluck('id')->all());

        $employee->refresh();
        $this->assertSame('S2', $employee->pendidikan_terakhir);
        $this->assertSame('Institut Teknologi Pembangunan Surabaya', $employee->sekolah);
        $this->assertSame('Magister Kenotariatan', $employee->jurusan);

        // 4. Update S2 institution & jurusan -> syncs projection and logs audit
        $service->update($s2, [
            'jenjang' => 'S2',
            'institusi' => 'Universitas Airlangga',
            'jurusan' => 'Kenotariatan',
            'tahun_lulus' => 2011,
            'gelar' => 'M.Kn.',
        ], $actor);

        $employee->refresh();
        $this->assertSame('Universitas Airlangga', $employee->sekolah);
        $this->assertSame('Kenotariatan', $employee->jurusan);

        // 5. Delete S2 -> falls back automatically to D4 / S1
        $service->delete($s2, $actor);

        $employee->refresh();
        $this->assertSame('D4 / S1', $employee->pendidikan_terakhir);
        $this->assertSame('Universitas Tanjungpura', $employee->sekolah);
        $this->assertSame('Ilmu Hukum', $employee->jurusan);

        // 6. Delete remaining entries -> clears projection cleanly
        $service->delete($s1, $actor);
        $service->delete($sma, $actor);

        $employee->refresh();
        $this->assertNull($employee->pendidikan_terakhir);
        $this->assertNull($employee->sekolah);
        $this->assertNull($employee->jurusan);

        $this->assertSame(3, MasterAuditLog::where('entity_type', 'employee_education')->where('action', 'education.created')->count());
        $this->assertSame(1, MasterAuditLog::where('entity_type', 'employee_education')->where('action', 'education.updated')->count());
        $this->assertSame(3, MasterAuditLog::where('entity_type', 'employee_education')->where('action', 'education.deleted')->count());
    }

    public function test_tie_breaks_same_level_by_latest_graduation_year(): void
    {
        $service = new EmployeeEducationService;
        $employee = Employee::factory()->create([
            'pendidikan_terakhir' => null,
            'sekolah' => null,
            'jurusan' => null,
        ]);

        $olderS2 = $service->create($employee, [
            'jenjang' => 'S2',
            'institusi' => 'Universitas A',
            'jurusan' => 'Manajemen',
            'tahun_lulus' => 2014,
        ]);

        $newerS2 = $service->create($employee, [
            'jenjang' => 'S2',
            'institusi' => 'Universitas B',
            'jurusan' => 'Kenotariatan',
            'tahun_lulus' => 2019,
        ]);

        $ordered = $service->listForEmployee($employee);
        $this->assertSame([$newerS2->id, $olderS2->id], $ordered->pluck('id')->all());
        $this->assertSame('Universitas B', $employee->fresh()->sekolah);
    }

    public function test_observer_syncs_from_employee_create_and_update_without_deleting_earlier_degrees(): void
    {
        // Creating employee with S1 automatically seeds employee_educations
        $employee = Employee::factory()->create([
            'pendidikan_terakhir' => 'D4 / S1',
            'sekolah' => 'Universitas Gadjah Mada',
            'jurusan' => 'Agronomi',
        ]);

        $this->assertDatabaseHas('employee_educations', [
            'employee_nik' => $employee->nik,
            'jenjang' => 'D4 / S1',
            'institusi' => 'Universitas Gadjah Mada',
            'jurusan' => 'Agronomi',
        ]);

        // Updating employee master record to S2 upserts S2 while keeping D4 / S1 intact
        $employee->update([
            'pendidikan_terakhir' => 'S2',
            'sekolah' => 'Institut Pertanian Bogor',
            'jurusan' => 'Manajemen Agribisnis',
        ]);

        $this->assertSame(2, EmployeeEducation::where('employee_nik', $employee->nik)->count());
        $this->assertDatabaseHas('employee_educations', [
            'employee_nik' => $employee->nik,
            'jenjang' => 'D4 / S1',
            'institusi' => 'Universitas Gadjah Mada',
        ]);
        $this->assertDatabaseHas('employee_educations', [
            'employee_nik' => $employee->nik,
            'jenjang' => 'S2',
            'institusi' => 'Institut Pertanian Bogor',
        ]);
    }
}
