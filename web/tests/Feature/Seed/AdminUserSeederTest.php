<?php

namespace Tests\Feature\Seed;

use App\Enums\UserRole;
use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminUserSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        $this->setEnv('ADMIN_EMAIL', null);
        $this->setEnv('ADMIN_PASSWORD', null);

        parent::tearDown();
    }

    public function test_creates_an_admin_with_the_configured_credentials(): void
    {
        $this->setEnv('ADMIN_EMAIL', 'boss@example.test');
        $this->setEnv('ADMIN_PASSWORD', 'a-long-password-1');

        $this->seed(AdminUserSeeder::class);

        $user = User::query()->where('email', 'boss@example.test')->firstOrFail();
        $this->assertSame(UserRole::Admin, $user->role);
        $this->assertTrue($user->is_active);
        $this->assertTrue(Hash::check('a-long-password-1', $user->password));
    }

    public function test_without_a_password_a_random_one_is_generated_and_printed_once(): void
    {
        $this->setEnv('ADMIN_EMAIL', null);
        $this->setEnv('ADMIN_PASSWORD', '');

        $this->artisan('db:seed', ['--class' => AdminUserSeeder::class])
            ->expectsOutputToContain('admin@toshiko.local')
            ->assertSuccessful();

        $user = User::query()->where('email', 'admin@toshiko.local')->firstOrFail();
        $this->assertSame(UserRole::Admin, $user->role);
        $this->assertNotEmpty($user->password);

        // Second run keeps the account and its password.
        $hash = $user->password;
        $this->seed(AdminUserSeeder::class);

        $this->assertSame(1, User::query()->count());
        $this->assertSame($hash, User::query()->firstOrFail()->password);
    }

    public function test_an_existing_low_privilege_user_is_promoted(): void
    {
        $this->setEnv('ADMIN_EMAIL', 'editor@example.test');
        $this->setEnv('ADMIN_PASSWORD', 'another-long-password-2');
        User::factory()->create(['email' => 'editor@example.test']);

        $this->seed(AdminUserSeeder::class);

        $this->assertSame(UserRole::Admin, User::query()->where('email', 'editor@example.test')->firstOrFail()->role);
    }

    private function setEnv(string $key, ?string $value): void
    {
        if ($value === null) {
            putenv($key);
            unset($_ENV[$key], $_SERVER[$key]);

            return;
        }

        putenv("{$key}={$value}");
        $_ENV[$key] = $_SERVER[$key] = $value;
    }
}
