<?php

namespace Tests\Feature\Models;

use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\ProductQuestion;
use App\Models\Review;
use App\Models\User;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

class CustomerAndUserTest extends ModelTestCase
{
    // -----------------------------------------------------------------
    // Customer
    // -----------------------------------------------------------------

    public function test_customer_is_authenticatable_with_a_hashed_hidden_password(): void
    {
        $customer = Customer::create([
            'name' => 'Nguyễn Văn An',
            'phone' => '0981580000',
            'email' => 'an@example.com',
            'password' => 'bi-mat-123',
        ]);

        $this->assertInstanceOf(Authenticatable::class, $customer);
        $this->assertInstanceOf(CanResetPassword::class, $customer);
        $this->assertNotSame('bi-mat-123', $customer->password);
        $this->assertTrue(Hash::check('bi-mat-123', $customer->password));
        $this->assertArrayNotHasKey('password', $customer->toArray());
        $this->assertArrayNotHasKey('remember_token', $customer->toArray());
        $this->assertTrue($customer->fresh()->is_active);
        $this->assertNull($customer->fresh()->last_login_at);
    }

    public function test_customer_phone_and_email_are_normalised_on_set(): void
    {
        $customer = Customer::factory()->create(['phone' => '+84 981.580.000', 'email' => '  An.Nguyen@Example.COM ']);

        $this->assertSame('0981580000', $customer->phone);
        $this->assertSame('an.nguyen@example.com', $customer->email);
        $this->assertDatabaseHas('customers', ['phone' => '0981580000', 'email' => 'an.nguyen@example.com']);

        $customer->update(['phone' => '', 'email' => '']);
        $this->assertNull($customer->fresh()->phone);
        $this->assertNull($customer->fresh()->email);

        // Several customers without phone / e-mail do not trip the unique indexes.
        $this->assertTrue(Customer::factory()->create(['phone' => null, 'email' => null])->exists);
    }

    public function test_customer_phone_is_unique_whatever_the_typed_format(): void
    {
        Customer::factory()->create(['phone' => '0981580000']);

        $this->expectException(UniqueConstraintViolationException::class);

        Customer::factory()->create(['phone' => '+84 981 580 000']);
    }

    public function test_find_by_login_accepts_phone_or_email(): void
    {
        $customer = Customer::factory()->create(['phone' => '0981580000', 'email' => 'an@example.com']);

        $this->assertTrue(Customer::findByLogin('0981.580.000')->is($customer));
        $this->assertTrue(Customer::findByLogin('+84981580000')->is($customer));
        $this->assertTrue(Customer::findByLogin(' AN@example.com ')->is($customer));
        $this->assertNull(Customer::findByLogin('0912345678'));
        $this->assertNull(Customer::findByLogin(''));
        $this->assertNull(Customer::findByLogin(null));
    }

    public function test_customer_relationships_and_display_name(): void
    {
        $customer = Customer::factory()->create(['name' => 'Trần Thị Bình']);
        $second = CustomerAddress::factory()->for($customer)->create(['phone' => '098 158 0000']);
        $default = CustomerAddress::factory()->for($customer)->default()->create();
        $review = Review::factory()->byCustomer($customer)->create();
        $question = ProductQuestion::factory()->create(['customer_id' => $customer->id]);

        $this->assertSame([$default->id, $second->id], $customer->addresses->pluck('id')->all(), 'Default address first.');
        $this->assertTrue($customer->defaultAddress->is($default));
        $this->assertTrue($default->customer->is($customer));
        $this->assertSame('0981580000', $second->phone);
        $this->assertTrue($customer->reviews->first()->is($review));
        $this->assertTrue($review->customer->is($customer));
        $this->assertTrue($customer->questions->first()->is($question));
        $this->assertTrue($question->customer->is($customer));

        $this->assertSame('Trần Thị Bình', $customer->display_name);
        $this->assertSame('0981580000', (new Customer(['name' => '', 'phone' => '0981580000']))->display_name);
        $this->assertSame('Khách hàng', (new Customer)->display_name);

        $second->markAsDefault();
        $this->assertTrue($customer->fresh()->defaultAddress->is($second));
        $this->assertSame(1, $customer->addresses()->where('is_default', true)->count());

        $this->assertSame(1, Customer::query()->active()->count());
        Customer::factory()->inactive()->create();
        $this->assertSame(1, Customer::query()->active()->count());

        // Reviews and questions outlive the account; addresses do not.
        $customer->delete();
        $this->assertNull($review->fresh()->customer_id);
        $this->assertNull($question->fresh()->customer_id);
        $this->assertDatabaseMissing('customer_addresses', ['customer_id' => $customer->id]);
    }

    // -----------------------------------------------------------------
    // Auth configuration
    // -----------------------------------------------------------------

    public function test_auth_config_keeps_web_for_staff_and_adds_the_customer_guard(): void
    {
        $this->assertSame('web', config('auth.defaults.guard'));
        $this->assertSame('users', config('auth.guards.web.provider'));
        $this->assertSame(User::class, config('auth.providers.users.model'));

        $this->assertSame(['driver' => 'session', 'provider' => 'customers'], config('auth.guards.customer'));
        $this->assertSame(['driver' => 'eloquent', 'model' => Customer::class], config('auth.providers.customers'));
        $this->assertSame('customers', config('auth.passwords.customers.provider'));
        $this->assertSame('customer_password_reset_tokens', config('auth.passwords.customers.table'));
    }

    public function test_customer_guard_authenticates_customers_and_is_separate_from_staff(): void
    {
        $customer = Customer::factory()->create(['email' => 'an@example.com', 'phone' => '0981580000']);
        $staff = User::factory()->create(['email' => 'an@example.com']);

        $this->assertTrue(Auth::guard('customer')->attempt(['phone' => '0981580000', 'password' => 'password']));
        $this->assertTrue(Auth::guard('customer')->user()->is($customer));
        $this->assertNull(Auth::guard('web')->user(), 'Logging in as a customer must not log into the back office.');

        Auth::guard('customer')->logout();
        $this->assertFalse(Auth::guard('customer')->attempt(['phone' => '0981580000', 'password' => 'wrong']));

        $this->assertTrue(Auth::guard('web')->attempt(['email' => 'an@example.com', 'password' => 'password']));
        $this->assertTrue(Auth::guard('web')->user()->is($staff));
        $this->assertNull(Auth::guard('customer')->user());
    }

    public function test_customer_password_broker_stores_tokens_in_its_own_table(): void
    {
        Notification::fake();
        $customer = Customer::factory()->create(['email' => 'an@example.com']);

        $token = Password::broker('customers')->createToken($customer);

        $this->assertSame(1, DB::table('customer_password_reset_tokens')->where('email', 'an@example.com')->count());
        $this->assertSame(0, DB::table('password_reset_tokens')->count());
        $this->assertTrue(Password::broker('customers')->tokenExists($customer, $token));
        $this->assertTrue(Password::broker('customers')->getUser(['email' => 'an@example.com'])->is($customer));
    }

    // -----------------------------------------------------------------
    // User (back office)
    // -----------------------------------------------------------------

    public function test_user_role_is_cast_and_defaults_are_applied(): void
    {
        $user = User::create(['name' => 'Quản trị', 'email' => 'admin@example.com', 'password' => 'secret-123']);

        $fresh = $user->fresh();
        // Least privilege: no role given means the weakest role, never admin.
        $this->assertSame(UserRole::Content, $fresh->role);
        $this->assertFalse($fresh->isAdmin());
        $this->assertTrue($fresh->is_active);
        $this->assertTrue(Hash::check('secret-123', $fresh->password));
        $this->assertArrayNotHasKey('password', $fresh->toArray());

        $sales = User::factory()->create(['role' => 'sales']);
        $this->assertSame(UserRole::Sales, $sales->role);
    }

    public function test_user_role_helpers(): void
    {
        $admin = User::factory()->admin()->create();
        $manager = User::factory()->manager()->create();
        $content = User::factory()->content()->create();

        $this->assertTrue($admin->isAdmin());
        $this->assertFalse(User::factory()->create()->isAdmin());
        $this->assertFalse($manager->isAdmin());

        $this->assertTrue($manager->hasRole(UserRole::Manager));
        $this->assertTrue($manager->hasRole(UserRole::Admin, UserRole::Manager));
        $this->assertFalse($content->hasRole(UserRole::Admin, UserRole::Manager, UserRole::Sales));
        $this->assertFalse($content->hasRole());
    }

    public function test_only_active_users_can_access_the_filament_panel(): void
    {
        $panel = Panel::make()->id('backend');

        $active = User::factory()->sales()->create();
        $inactive = User::factory()->inactive()->create();

        $this->assertInstanceOf(FilamentUser::class, $active);
        $this->assertTrue($active->canAccessPanel($panel));
        $this->assertFalse($inactive->canAccessPanel($panel));
        $this->assertFalse((new User(['is_active' => false]))->canAccessPanel($panel));

        $this->assertSame([$active->id], User::query()->active()->pluck('id')->all());
    }
}
