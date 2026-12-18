<?php

namespace App\Console\Commands;

use App\Models\Employee;
use App\Models\MasterAuditLog;
use App\Models\User;
use App\Services\Auth\HrAccountLifecycleService;
use App\Support\HrisPermission;
use Database\Seeders\UserSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Provision or update an employee-linked account (username = 8-digit NIK) in production/staging without
 * hardcoding real employee PII in source code (SECURITY.md §3, AGENTS.md rule 9).
 */
class ProvisionHrisUserCommand extends Command
{
    protected $signature = 'hris:user-provision
        {nik : NIK karyawan 8 digit}
        {--role=kasubbag_sdm : Peran sistem (kabag_sdm, kasubbag_sdm, atau user)}
        {--name= : Nama tampilan (opsional; otomatis dari data karyawan bila tersedia)}
        {--email= : Alamat surel akun (opsional)}
        {--password= : Kata sandi minimal 12 karakter dengan huruf dan angka}
        {--force-unit : Izinkan peran portal SDM untuk karyawan di luar Bagian SDM}
        {--reason= : Alasan audit (wajib minimal 10 karakter saat memakai --force-unit)}';

    protected $description = 'Buat atau perbarui akun pengguna berbasis NIK karyawan 8 digit dengan tata kelola RBAC SDM.';

    public function handle(HrAccountLifecycleService $lifecycle): int
    {
        $nik = trim((string) $this->argument('nik'));
        if (! preg_match('/^\d{8}$/', $nik)) {
            $this->error('NIK wajib berupa 8 digit angka.');

            return self::FAILURE;
        }

        $role = trim((string) $this->option('role'));
        $allowedRoles = array_values(array_unique([...HrisPermission::hrPortalRoles(), HrisPermission::ROLE_USER]));
        if (! in_array($role, $allowedRoles, true)) {
            $this->error('Peran tidak dikenali. Gunakan salah satu dari: '.implode(', ', $allowedRoles).'.');

            return self::FAILURE;
        }

        $employee = Employee::find($nik);
        if ($employee !== null && $employee->isSeparated()) {
            $this->error('Karyawan berstatus berhenti/pensiun tidak dapat diberi akses akun.');

            return self::FAILURE;
        }

        $isHrRole = in_array($role, HrisPermission::hrPortalRoles(), true);
        $forceUnit = (bool) $this->option('force-unit');
        $reason = trim((string) ($this->option('reason') ?? ''));

        if ($isHrRole && $employee !== null && ! $lifecycle->holdsHrAssignment($employee)) {
            if (! $forceUnit) {
                $this->error('Karyawan berada di luar Bagian Sumber Daya Manusia. Gunakan --force-unit dan --reason="..." bila ada penugasan khusus yang sah.');

                return self::FAILURE;
            }
            if (mb_strlen($reason) < 10) {
                $this->error('Penggunaan --force-unit wajib disertai --reason minimal 10 karakter untuk jejak audit.');

                return self::FAILURE;
            }
        }

        $existing = User::query()
            ->where('employee_nik', $nik)
            ->orWhere('username', $nik)
            ->first();

        $name = trim((string) ($this->option('name') ?? ''));
        if ($name === '') {
            $name = $employee?->nama ?? $existing?->name ?? '';
        }
        if ($name === '') {
            $this->error('Nama tampilan wajib diisi (--name) karena data karyawan untuk NIK tersebut belum tersedia.');

            return self::FAILURE;
        }

        if ($employee === null && $isHrRole) {
            $this->warn('NIK belum terdaftar pada tabel employees; tautan jabatan akan aktif otomatis setelah data karyawan diimpor.');
        }

        $password = $this->option('password');
        if ($password === null && $existing === null) {
            $password = (string) $this->secret('Masukkan kata sandi baru (minimal 12 karakter, huruf & angka)');
        }

        if ($password !== null && ! $this->validatePassword((string) $password)) {
            return self::FAILURE;
        }

        $email = trim((string) ($this->option('email') ?? ''));
        if ($email === '') {
            $email = $existing?->email ?? "{$nik}@ptpn4reg5.local";
        }

        if (! $this->validateEmail($email, $existing)) {
            return self::FAILURE;
        }

        $saved = DB::transaction(function () use ($existing, $nik, $name, $email, $password, $role, $reason): User {
            $user = $existing ?? new User;
            $oldValues = $existing !== null ? [
                'role' => $existing->role,
                'employee_nik' => $existing->employee_nik,
            ] : null;

            $user->fill([
                'name' => $name,
                'username' => $nik,
                'employee_nik' => $nik,
                'email' => $email,
            ]);

            if ($password !== null) {
                $user->password = (string) $password;
            }

            // role is intentionally not mass-assignable (SECURITY.md §4.5).
            $user->role = $role;
            $user->save();

            MasterAuditLog::record(
                null,
                'user.provisioned',
                'user',
                $user->id,
                $user->displayName(),
                $oldValues,
                ['role' => $role, 'username' => $nik],
                $reason !== '' ? $reason : 'Penyediaan akun pengguna berbasis NIK melalui Artisan CLI.',
            );

            return $user;
        });

        $this->info("Akun {$saved->displayName()} ({$saved->roleLabel()}) siap dengan username {$saved->username}.");

        return self::SUCCESS;
    }

    private function validatePassword(string $password): bool
    {
        $min = (int) config('hris.bootstrap_admin.min_password_length', 12);

        $validator = Validator::make(['password' => $password], [
            'password' => [
                'required',
                'string',
                'min:'.$min,
                'regex:/[A-Za-z]/',
                'regex:/\d/',
                fn (string $attribute, mixed $value, \Closure $fail) => in_array(strtolower((string) $value), UserSeeder::FORBIDDEN_PASSWORDS, true)
                    ? $fail('Kata sandi termasuk daftar kata sandi lemah atau bawaan repositori.')
                    : null,
            ],
        ]);

        if ($validator->fails()) {
            $this->error($validator->errors()->first('password'));

            return false;
        }

        return true;
    }

    private function validateEmail(string $email, ?User $existing): bool
    {
        $uniqueRule = $existing !== null ? 'unique:users,email,'.$existing->id : 'unique:users,email';
        $rules = ['required', 'email:rfc', 'max:255', $uniqueRule];
        if (app()->environment('production')) {
            $rules[] = 'not_regex:/@example\.(com|org|net)$/i';
        }

        $validator = Validator::make(['email' => $email], ['email' => $rules]);
        if ($validator->fails()) {
            $this->error($validator->errors()->first('email'));

            return false;
        }

        return true;
    }
}
