<?php

namespace Tests\Feature\Kernel;

use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Vite;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class TestCaseHelpersTest extends TestCase
{
    use RefreshDatabase;

    public function test_vite_is_disabled(): void
    {
        $this->assertSame('', (string) app(Vite::class)(['resources/css/app.css', 'resources/js/app.js']));
    }

    public function test_crm_is_disabled_in_tests(): void
    {
        $this->assertStringContainsString('<env name="CRM_ENABLED" value="false"/>', (string) file_get_contents(base_path('phpunit.xml')));
        $this->assertFalse(filter_var(env('CRM_ENABLED', true), FILTER_VALIDATE_BOOLEAN));
    }

    public function test_acting_as_customer_uses_the_customer_guard(): void
    {
        $customer = $this->actingAsCustomer();

        $this->assertTrue($customer->exists);
        $this->assertTrue(Auth::guard('customer')->check());
        $this->assertTrue(Auth::guard('customer')->user()->is($customer));
        $this->assertFalse(Auth::guard('web')->check());

        $given = Customer::factory()->create(['name' => 'Nguyễn Văn An']);
        $this->assertSame($given, $this->actingAsCustomer($given));
        $this->assertSame('Nguyễn Văn An', Auth::guard('customer')->user()->name);
    }

    public function test_acting_as_admin_uses_the_web_guard_with_the_admin_role(): void
    {
        $admin = $this->actingAsAdmin();

        $this->assertSame(UserRole::Admin, $admin->role);
        $this->assertTrue($admin->is_active);
        $this->assertTrue(Auth::guard('web')->user()->is($admin));
        $this->assertFalse(Auth::guard('customer')->check());

        $manager = User::factory()->manager()->create();
        $this->assertSame($manager, $this->actingAsAdmin($manager));
        $this->assertSame(UserRole::Manager, Auth::guard('web')->user()->role);
    }
}
