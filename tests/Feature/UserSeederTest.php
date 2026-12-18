<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * SUT: UserSeeder. Production must never create demo accounts or ship a password from source code (SECURITY.md §3).
 */
class UserSeederTest extends TestCase
{
    use RefreshDatabase;

    private function asProduction(array $admin = []): void
    {
        $this->app['env'] = 'production';

        config(['hris.bootstrap_admin' => array_merge([
            'name' => 'Administrator SDM',
            'username' => 'admin.sdm',
            'email' => 'admin.sdm@ptpn4.co.id',
            'password' => 'Str0ng-Passphrase-2026',
            'min_password_length' => 12,
        ], $admin)]);
    }

    public function test_non_production_seeds_maker_checker_sdm_roles_and_a_user_without_legacy_admin(): void
    {
        (new UserSeeder)->run();

        $this->assertSame(5, User::count());
        $this->assertNull(User::where('username', 'admin')->first());
        $this->assertNull(User::where('username', 'admin2')->first());

        $this->assertSame('kabag_sdm', User::where('username', '99000001')->value('role'));
        $this->assertSame('99000001', User::where('username', '99000001')->value('employee_nik'));
        $this->assertSame('Budi Santoso', User::where('username', '99000001')->value('name'));
        $this->assertTrue(Hash::check('ptpn4reg5', User::where('username', '99000001')->value('password')));

        foreach (['99000002' => 'Rina Wijaya', '99000003' => 'Hendra Pratama', '99000004' => 'Dewi Kartika'] as $nikInt => $name) {
            $nik = (string) $nikInt;
            $this->assertSame('kasubbag_sdm', User::where('username', $nik)->value('role'));
            $this->assertSame($nik, User::where('username', $nik)->value('employee_nik'));
            $this->assertSame($name, User::where('username', $nik)->value('name'));
            $this->assertTrue(Hash::check('ptpn4reg5', User::where('username', $nik)->value('password')));
        }

        $this->assertSame('user', User::where('username', '99000005')->value('role'));
        $this->assertSame('99000005', User::where('username', '99000005')->value('employee_nik'));
        $this->assertSame('Andi Saputra', User::where('username', '99000005')->value('name'));
    }

    public function test_non_production_seeding_twice_does_not_duplicate_accounts(): void
    {
        (new UserSeeder)->run();
        (new UserSeeder)->run();

        $this->assertSame(5, User::count());
    }

    public function test_production_creates_only_the_configured_admin_as_kabag_sdm_and_no_demo_accounts(): void
    {
        $this->asProduction(['nik' => '10000001', 'username' => '10000001']);

        (new UserSeeder)->run();

        $this->assertSame(1, User::count());
        $admin = User::firstOrFail();
        $this->assertSame('kabag_sdm', $admin->role);
        $this->assertSame('10000001', $admin->employee_nik);
        $this->assertSame('admin.sdm@ptpn4.co.id', $admin->email);
        $this->assertTrue(Hash::check('Str0ng-Passphrase-2026', $admin->password));
        $this->assertNull(User::where('username', '99000005')->first());
        $this->assertNull(User::where('email', 'budi.santoso@example.com')->first());
    }

    public function test_production_never_overwrites_an_existing_admin(): void
    {
        $this->asProduction();
        (new UserSeeder)->run();
        $hash = User::firstOrFail()->password;

        $this->asProduction(['username' => 'admin.lain', 'email' => 'lain@ptpn4.co.id', 'password' => 'An0ther-Passphrase-99']);
        (new UserSeeder)->run();

        $this->assertSame(1, User::count());
        $this->assertSame($hash, User::firstOrFail()->password);
    }

    public function test_production_refuses_to_run_without_credentials(): void
    {
        $this->asProduction(['name' => null, 'username' => null, 'email' => null, 'password' => null]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('HRIS_ADMIN_PASSWORD');

        try {
            (new UserSeeder)->run();
        } finally {
            $this->assertSame(0, User::count());
        }
    }

    #[DataProvider('weakPasswords')]
    public function test_production_rejects_weak_or_repository_known_passwords(string $password): void
    {
        $this->asProduction(['password' => $password]);

        $this->expectException(RuntimeException::class);

        try {
            (new UserSeeder)->run();
        } finally {
            $this->assertSame(0, User::count());
        }
    }

    public static function weakPasswords(): array
    {
        return [
            'too short' => ['Ab1'],
            'repository default' => ['ptpn4reg5'],
            'repository default padded to length' => ['PASSWORD'],
            'letters only' => ['abcdefghijklmnop'],
            'digits only' => ['123456789012345'],
        ];
    }

    public function test_production_rejects_a_placeholder_example_email(): void
    {
        $this->asProduction(['email' => 'admin@example.com']);

        $this->expectException(RuntimeException::class);

        try {
            (new UserSeeder)->run();
        } finally {
            $this->assertSame(0, User::count());
        }
    }

    public function test_production_accepts_functional_sdm_bootstrap_role_and_rejects_legacy_admin_or_unknown_role(): void
    {
        $this->asProduction(['username' => 'kasubbag.sdm', 'email' => 'kasubbag.sdm@ptpn4.co.id', 'role' => 'kasubbag_sdm']);
        (new UserSeeder)->run();

        $this->assertSame('kasubbag_sdm', User::firstOrFail()->role);

        foreach (['admin', 'superadmin'] as $rejected) {
            User::query()->delete();
            $this->asProduction(['role' => $rejected]);

            try {
                (new UserSeeder)->run();
                $this->fail("Expected RuntimeException for rejected role '{$rejected}'.");
            } catch (RuntimeException) {
                $this->assertSame(0, User::count());
            }
        }
    }

    public function test_legacy_admin_role_migration_promotes_existing_admin_accounts_to_kabag_sdm(): void
    {
        $legacyAdmin = User::factory()->create(['role' => 'admin']);
        $kasubbag = User::factory()->create(['role' => 'kasubbag_sdm']);
        $staff = User::factory()->create(['role' => 'user']);

        $migration = require database_path('migrations/2026_12_03_000002_migrate_legacy_admin_role_to_kabag_sdm.php');
        $migration->up();

        $this->assertSame('kabag_sdm', $legacyAdmin->fresh()->role);
        $this->assertSame('kasubbag_sdm', $kasubbag->fresh()->role);
        $this->assertSame('user', $staff->fresh()->role);
    }
}
