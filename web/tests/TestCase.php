<?php

namespace Tests;

use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

/**
 * Base of every test. Vite is disabled (no manifest needed) and Eloquent runs
 * strict: App\Providers\AppServiceProvider enables it for every environment but
 * production, so a lazy load or a missing attribute fails the test.
 */
abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    /**
     * Log in a storefront customer (guard `customer`). Needs a database
     * (RefreshDatabase) unless a non-persisted customer is passed.
     */
    protected function actingAsCustomer(?Customer $customer = null): Customer
    {
        $customer ??= Customer::factory()->create();

        $this->actingAs($customer, 'customer');

        return $customer;
    }

    /**
     * Log in a back-office user with the admin role (guard `web`).
     */
    protected function actingAsAdmin(?User $user = null): User
    {
        $user ??= User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);

        $this->actingAs($user, 'web');

        return $user;
    }
}
