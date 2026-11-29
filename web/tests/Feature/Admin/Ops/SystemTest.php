<?php

namespace Tests\Feature\Admin\Ops;

use App\Enums\UserRole;
use App\Filament\Pages\Settings\CrmSettings;
use App\Filament\Pages\Settings\GeneralSettings;
use App\Filament\Pages\Settings\PaymentSettings;
use App\Filament\Pages\Settings\SeoSettings;
use App\Filament\Pages\Settings\ShippingSettings;
use App\Filament\Pages\Settings\TrackingSettings;
use App\Filament\Resources\System\InstallmentPlans\Pages\ManageInstallmentPlans;
use App\Filament\Resources\System\Users\Pages\ManageUsers;
use App\Filament\Resources\System\Users\UserGuard;
use App\Models\InstallmentPlan;
use App\Models\Setting;
use App\Models\User;
use App\Services\Payment\PaymentConfig;
use App\Support\Settings;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class SystemTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'S3cr3t-VNPAY-hash-value-9981';

    public function test_every_settings_page_and_system_list_renders_for_admin(): void
    {
        $this->actingAsAdmin();
        InstallmentPlan::factory()->create();

        foreach (['general', 'seo', 'tracking', 'shipping', 'payments', 'crm'] as $page) {
            $this->get('/backend/settings/'.$page)->assertOk();
        }

        $this->get('/backend/users')->assertOk();
        $this->get('/backend/installment-plans')->assertOk();
    }

    public function test_sales_and_content_cannot_open_configuration(): void
    {
        foreach ([User::factory()->sales()->create(), User::factory()->content()->create()] as $user) {
            $this->actingAs($user);

            foreach (['settings/general', 'settings/seo', 'settings/tracking', 'settings/shipping', 'settings/payments', 'settings/crm', 'users'] as $path) {
                $this->get('/backend/'.$path)->assertForbidden();
            }
        }

        $this->actingAs(User::factory()->sales()->create());
        $this->get('/backend/installment-plans')->assertOk();
    }

    public function test_manager_gets_general_seo_shipping_but_not_secrets_or_users(): void
    {
        $this->actingAs(User::factory()->manager()->create());

        foreach (['settings/general', 'settings/seo', 'settings/shipping', 'installment-plans'] as $path) {
            $this->get('/backend/'.$path)->assertOk();
        }

        foreach (['settings/tracking', 'settings/payments', 'settings/crm', 'users'] as $path) {
            $this->get('/backend/'.$path)->assertForbidden();
        }
    }

    public function test_general_settings_persist_and_load_current_values(): void
    {
        $this->actingAsAdmin();

        Livewire::test(GeneralSettings::class)
            ->assertFormSet(['site.name' => 'Toshiko'])
            ->fillForm([
                'site.name' => 'Toshiko Việt Nam',
                'site.hotline_sales' => '0901 234 567',
                'site.promo_bar_text' => 'Giảm 10% tháng 12',
                'site.founding_year' => 2015,
            ])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified('Đã lưu cấu hình');

        $this->assertSame('Toshiko Việt Nam', Settings::get('site.name'));
        $this->assertSame('0901 234 567', Settings::get('site.hotline_sales'));
        $this->assertSame(2015, Settings::int('site.founding_year'));

        // The storefront reads the new name straight away.
        $this->get('/backend')->assertSee('Toshiko Việt Nam Admin');

        Livewire::test(GeneralSettings::class)->assertFormSet(['site.name' => 'Toshiko Việt Nam']);
    }

    public function test_general_settings_validate_input(): void
    {
        $this->actingAsAdmin();

        Livewire::test(GeneralSettings::class)
            ->fillForm(['site.name' => '', 'site.email' => 'khong-hop-le', 'site.promo_bar_url' => 'javascript:alert(1)'])
            ->call('save')
            ->assertHasFormErrors(['site.name', 'site.email', 'site.promo_bar_url']);
    }

    public function test_seo_settings_can_block_indexing(): void
    {
        $this->actingAsAdmin();

        Livewire::test(SeoSettings::class)
            ->assertFormSet(['seo.index_site' => true])
            ->fillForm(['seo.index_site' => false, 'seo.title_suffix' => '| Toshiko'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertFalse(Settings::bool('seo.index_site', true));
        $this->assertSame('| Toshiko', Settings::get('seo.title_suffix'));
    }

    public function test_tracking_ids_are_validated_and_saved(): void
    {
        $this->actingAsAdmin();

        Livewire::test(TrackingSettings::class)
            ->fillForm(['tracking.gtm_id' => 'abc', 'tracking.ga4_id' => 'G-1', 'tracking.meta_pixel_id' => 'x'])
            ->call('save')
            ->assertHasFormErrors(['tracking.gtm_id', 'tracking.ga4_id', 'tracking.meta_pixel_id']);

        Livewire::test(TrackingSettings::class)
            ->fillForm(['tracking.gtm_id' => 'GTM-ABC123', 'tracking.ga4_id' => 'G-ABCD1234', 'tracking.meta_pixel_id' => '123456789012345', 'tracking.head_html' => '<meta name="x" content="y">'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('GTM-ABC123', Settings::get('tracking.gtm_id'));
        $this->assertSame('<meta name="x" content="y">', Settings::get('tracking.head_html'));
    }

    public function test_shipping_and_deposit_settings_are_saved_as_integers(): void
    {
        $this->actingAsAdmin();

        Livewire::test(ShippingSettings::class)
            ->fillForm([
                'shipping.flat_fee' => '30000', 'shipping.free_threshold' => '5000000', 'checkout.deposit_enabled' => true,
                'checkout.deposit_percent' => 30, 'checkout.deposit_min_order' => '20000000',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(30_000, Settings::get('shipping.flat_fee'));
        $this->assertSame(30, Settings::get('checkout.deposit_percent'));
        $this->assertSame(20_000_000, Settings::get('checkout.deposit_min_order'));

        Livewire::test(ShippingSettings::class)
            ->fillForm(['checkout.deposit_percent' => 150])
            ->call('save')
            ->assertHasFormErrors(['checkout.deposit_percent']);
    }

    public function test_payment_secrets_are_encrypted_never_echoed_and_kept_when_blank(): void
    {
        $this->actingAsAdmin();

        $page = Livewire::test(PaymentSettings::class)
            ->fillForm([
                'payment.vnpay.enabled' => true,
                'payment.vnpay.tmn_code' => 'TOSHIKO01',
                'payment.vnpay.hash_secret' => self::SECRET,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $row = Setting::query()->where('key', 'payment.vnpay.hash_secret')->firstOrFail();
        $this->assertTrue($row->is_encrypted);
        $this->assertStringNotContainsString(self::SECRET, (string) $row->getRawOriginal('value'));
        $this->assertSame(self::SECRET, Settings::get('payment.vnpay.hash_secret'));
        $this->assertSame(self::SECRET, app(PaymentConfig::class)->string('vnpay', 'hash_secret'));
        $this->assertTrue(app(PaymentConfig::class)->enabled('vnpay'));

        // Neither the component state nor the rendered page carries the secret back.
        $this->assertNull(data_get($page->get('data'), 'payment.vnpay.hash_secret'));
        $page->assertDontSee(self::SECRET)->assertSee('đã lưu');
        $this->get('/backend/settings/payments')->assertOk()->assertDontSee(self::SECRET)->assertSee('TOSHIKO01');

        // Saving again with the secret input left blank keeps the stored value.
        Livewire::test(PaymentSettings::class)
            ->fillForm(['payment.vnpay.tmn_code' => 'TOSHIKO02', 'payment.vnpay.hash_secret' => ''])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(self::SECRET, Settings::get('payment.vnpay.hash_secret'));
        $this->assertSame('TOSHIKO02', Settings::get('payment.vnpay.tmn_code'));
    }

    public function test_payment_page_reflects_env_switches_and_validates_bank_details(): void
    {
        config(['payment.momo.enabled' => true]);
        $this->actingAsAdmin();

        Livewire::test(PaymentSettings::class)
            ->assertFormSet(['payment.momo.enabled' => true, 'payment.vnpay.enabled' => false])
            ->fillForm(['bank.bin' => '12', 'bank.account_number' => 'abc', 'payment.payos.endpoint' => 'http://insecure.example'])
            ->call('save')
            ->assertHasFormErrors(['bank.bin', 'bank.account_number', 'payment.payos.endpoint']);

        Livewire::test(PaymentSettings::class)
            ->fillForm(['bank.bin' => '970422', 'bank.account_number' => '0123456789', 'bank.name' => 'MB Bank', 'bank.account_name' => 'CONG TY TOSHIKO'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('970422', Settings::get('bank.bin'));
    }

    public function test_crm_page_shows_state_hides_the_password_and_pings(): void
    {
        config(['crm.enabled' => false]);
        $this->actingAsAdmin();
        Settings::set('crm.password', 'crm-pass-12345', encrypted: true);

        $this->get('/backend/settings/crm')->assertOk()->assertSee('CRM đang TẮT')->assertDontSee('crm-pass-12345');

        Livewire::test(CrmSettings::class)
            ->fillForm(['crm.email' => 'crm@toshiko.vn'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('crm@toshiko.vn', Settings::get('crm.email'));
        $this->assertSame('crm-pass-12345', Settings::get('crm.password'));

        Http::fake(['*' => Http::response(['message' => 'denied'], 401)]);

        Livewire::test(CrmSettings::class)->callAction('ping')->assertNotified('Kết nối CRM thất bại');
    }

    public function test_an_admin_cannot_demote_or_deactivate_themselves(): void
    {
        $admin = User::factory()->admin()->create();
        $other = User::factory()->admin()->create();
        $this->actingAs($admin);

        Livewire::test(ManageUsers::class)
            ->callAction(TestAction::make('edit')->table($admin), ['name' => $admin->name, 'email' => $admin->email, 'role' => 'sales', 'is_active' => true])
            ->assertHasActionErrors(['role']);

        Livewire::test(ManageUsers::class)
            ->callAction(TestAction::make('edit')->table($admin), ['name' => $admin->name, 'email' => $admin->email, 'role' => 'admin', 'is_active' => false])
            ->assertHasActionErrors(['is_active']);

        Livewire::test(ManageUsers::class)->callAction(TestAction::make('toggleActive')->table($admin));

        $admin->refresh();
        $this->assertSame('admin', $admin->role->value);
        $this->assertTrue($admin->is_active);

        // Another admin may be demoted while one active admin remains.
        Livewire::test(ManageUsers::class)
            ->callAction(TestAction::make('edit')->table($other), ['name' => $other->name, 'email' => $other->email, 'role' => 'manager', 'is_active' => true])
            ->assertHasNoActionErrors();
        $this->assertSame('manager', $other->fresh()->role->value);
    }

    public function test_the_last_active_admin_cannot_be_removed_by_someone_else(): void
    {
        $manager = User::factory()->admin()->create();
        $lone = $manager;
        // An admin (the actor) edits another admin who is the only OTHER active admin: allowed while the actor stays.
        $this->actingAs($manager);
        $inactiveAdmin = User::factory()->admin()->inactive()->create();

        $this->assertNull(UserGuard::check($manager, $inactiveAdmin, UserRole::Sales, true));

        // Simulate the actor being someone else entirely (a console job) and only one admin left.
        $this->assertSame(
            'Phải còn ít nhất một quản trị viên đang hoạt động.',
            UserGuard::check(null, $lone, UserRole::Manager, true),
        );
    }

    public function test_user_create_and_password_reset(): void
    {
        $this->actingAsAdmin();

        Livewire::test(ManageUsers::class)
            ->callAction(TestAction::make('create'), ['name' => 'Lan Kinh doanh', 'email' => 'lan@toshiko.vn', 'role' => 'sales', 'is_active' => true, 'password' => 'mat-khau-1', 'password_confirmation' => 'khac-nhau'])
            ->assertHasActionErrors(['password']);

        Livewire::test(ManageUsers::class)
            ->callAction(TestAction::make('create'), ['name' => 'Lan Kinh doanh', 'email' => 'lan@toshiko.vn', 'role' => 'sales', 'is_active' => true, 'password' => 'mat-khau-1', 'password_confirmation' => 'mat-khau-1'])
            ->assertHasNoActionErrors();

        $user = User::query()->where('email', 'lan@toshiko.vn')->firstOrFail();
        $this->assertTrue(Hash::check('mat-khau-1', $user->password));
        $this->assertNotSame('mat-khau-1', $user->password);

        Livewire::test(ManageUsers::class)
            ->callAction(TestAction::make('resetPassword')->table($user), ['password' => 'mat-khau-2', 'password_confirmation' => 'mat-khau-2'])
            ->assertHasNoActionErrors();
        $this->assertTrue(Hash::check('mat-khau-2', $user->fresh()->password));

        // Editing without a password keeps the old one.
        Livewire::test(ManageUsers::class)
            ->callAction(TestAction::make('edit')->table($user), ['name' => 'Lan KD', 'email' => 'lan@toshiko.vn', 'role' => 'sales', 'is_active' => true, 'password' => '', 'password_confirmation' => ''])
            ->assertHasNoActionErrors();
        $this->assertTrue(Hash::check('mat-khau-2', $user->fresh()->password));
        $this->assertFalse(Gate::forUser(User::factory()->admin()->create())->allows('delete', $user));
    }

    public function test_installment_plan_crud_and_validation(): void
    {
        $this->actingAsAdmin();

        Livewire::test(ManageInstallmentPlans::class)
            ->callAction(TestAction::make('create'), [
                'provider' => 'HD SAISON', 'type' => 'finance_company', 'tenor_months' => 12, 'interest_rate_percent' => 1.5, 'fee_percent' => 0,
                'min_down_payment_percent' => 20, 'min_amount' => '3000000', 'max_amount' => '1000', 'sort_order' => 0, 'is_active' => true,
            ])
            ->assertHasActionErrors(['max_amount']);

        Livewire::test(ManageInstallmentPlans::class)
            ->callAction(TestAction::make('create'), [
                'provider' => 'HD SAISON', 'type' => 'finance_company', 'tenor_months' => 12, 'interest_rate_percent' => 1.5, 'fee_percent' => 0,
                'min_down_payment_percent' => 20, 'min_amount' => '3000000', 'max_amount' => '200000000', 'sort_order' => 0, 'is_active' => true,
            ])
            ->assertHasNoActionErrors();

        $plan = InstallmentPlan::query()->where('provider', 'HD SAISON')->firstOrFail();
        $this->assertSame(3_000_000, $plan->min_amount);
        $this->assertSame(12, $plan->tenor_months);

        // Sales can read the plans but not change them.
        $this->actingAs(User::factory()->sales()->create());
        Livewire::test(ManageInstallmentPlans::class)->assertTableActionHidden('edit', $plan);
    }
}
