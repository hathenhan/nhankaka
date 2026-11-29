<?php

namespace Tests\Feature\Models;

use App\Enums\CouponScope;
use App\Enums\CouponType;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Product;

class CouponTest extends ModelTestCase
{
    public function test_fixed_discount_never_exceeds_the_eligible_subtotal(): void
    {
        $coupon = Coupon::factory()->fixed(200_000)->create();

        $this->assertSame(200_000, $coupon->discountFor(5_000_000));
        $this->assertSame(200_000, $coupon->discountFor(200_000));
        $this->assertSame(150_000, $coupon->discountFor(150_000));
        $this->assertSame(0, $coupon->discountFor(0));
        $this->assertSame(0, $coupon->discountFor(-1));
    }

    public function test_percent_discount_is_rounded_down_and_capped(): void
    {
        $uncapped = Coupon::factory()->percent(10)->create();
        $capped = Coupon::factory()->percent(10, 500_000)->create();

        $this->assertSame(2_799_000, $uncapped->discountFor(27_990_000));
        $this->assertSame(500_000, $capped->discountFor(27_990_000));
        $this->assertSame(300_000, $capped->discountFor(3_000_000));
        $this->assertSame(33, Coupon::factory()->percent(1)->create()->discountFor(3_399), 'Rounded down to the đồng.');
        $this->assertSame(0, $uncapped->discountFor(0));
    }

    public function test_percent_above_one_hundred_cannot_make_the_total_negative(): void
    {
        $coupon = Coupon::factory()->percent(150)->create();

        $this->assertSame(1_000_000, $coupon->discountFor(1_000_000));
    }

    public function test_max_discount_only_applies_to_percent_coupons(): void
    {
        $coupon = Coupon::factory()->create(['type' => CouponType::Fixed, 'value' => 800_000, 'max_discount' => 100_000]);

        $this->assertSame(800_000, $coupon->discountFor(5_000_000));
    }

    public function test_is_valid_for_checks_flag_window_usage_and_minimum(): void
    {
        // Stored date-times have second precision.
        $now = now()->startOfSecond();

        $this->assertTrue(Coupon::factory()->create()->isValidFor(1_000_000));
        $this->assertFalse(Coupon::factory()->inactive()->create()->isValidFor(1_000_000));
        $this->assertFalse(Coupon::factory()->expired()->create()->isValidFor(1_000_000));
        $this->assertFalse(Coupon::factory()->upcoming()->create()->isValidFor(1_000_000));
        $this->assertFalse(Coupon::factory()->usedUp()->create()->isValidFor(1_000_000));
        $this->assertFalse(Coupon::factory()->create()->isValidFor(0), 'Nothing eligible to discount.');

        $minimum = Coupon::factory()->minOrder(5_000_000)->create();
        $this->assertFalse($minimum->isValidFor(4_999_999));
        $this->assertTrue($minimum->isValidFor(5_000_000));

        $limited = Coupon::factory()->create(['usage_limit' => 3, 'used_count' => 2]);
        $this->assertTrue($limited->isValidFor(1_000_000));
        $limited->used_count = 3;
        $this->assertFalse($limited->isValidFor(1_000_000));

        // The window is inclusive on both ends and can be evaluated at any moment.
        $window = Coupon::factory()->create(['starts_at' => $now->copy()->addDay(), 'ends_at' => $now->copy()->addDays(3)]);
        $this->assertFalse($window->isValidFor(1_000_000, $now));
        $this->assertTrue($window->isValidFor(1_000_000, $now->copy()->addDay()));
        $this->assertTrue($window->isValidFor(1_000_000, $now->copy()->addDays(3)));
        $this->assertFalse($window->isValidFor(1_000_000, $now->copy()->addDays(3)->addSecond()));
    }

    public function test_usable_scope_matches_is_valid_for(): void
    {
        $valid = Coupon::factory()->create();
        $limited = Coupon::factory()->create(['usage_limit' => 3, 'used_count' => 2]);
        Coupon::factory()->inactive()->create();
        Coupon::factory()->expired()->create();
        Coupon::factory()->upcoming()->create();
        Coupon::factory()->usedUp()->create();

        $this->assertEqualsCanonicalizing([$valid->id, $limited->id], Coupon::query()->usable()->pluck('id')->all());
    }

    public function test_code_is_stored_upper_case_and_found_case_insensitively(): void
    {
        $coupon = Coupon::factory()->create(['code' => '  toshiko10 ']);

        $this->assertSame('TOSHIKO10', $coupon->code);
        $this->assertTrue(Coupon::findByCode('Toshiko10')->is($coupon));
        $this->assertTrue(Coupon::findByCode(' TOSHIKO10 ')->is($coupon));
        $this->assertNull(Coupon::findByCode('TOSHIKO11'));
        $this->assertNull(Coupon::findByCode(''));
        $this->assertNull(Coupon::findByCode(null));
    }

    public function test_applies_to_respects_the_scope(): void
    {
        $root = Category::factory()->create();
        $child = Category::factory()->childOf($root)->create();
        $grandchild = Category::factory()->childOf($child)->create();
        $otherCategory = Category::factory()->create();

        $inRoot = Product::factory()->for($root)->create();
        $inGrandchild = Product::factory()->for($grandchild)->create();
        $elsewhere = Product::factory()->for($otherCategory)->create();

        $all = Coupon::factory()->create();
        $byProduct = Coupon::factory()->forProducts([$inRoot->id])->create();
        $byCategory = Coupon::factory()->forCategories([$root->id])->create();
        $byLeaf = Coupon::factory()->forCategories([$grandchild->id])->create();
        $stringIds = Coupon::factory()->create(['scope' => CouponScope::Products, 'scope_ids' => [(string) $elsewhere->id]]);

        $this->assertTrue($all->appliesTo($elsewhere));

        $this->assertTrue($byProduct->appliesTo($inRoot));
        $this->assertFalse($byProduct->appliesTo($inGrandchild));

        $this->assertTrue($byCategory->appliesTo($inRoot));
        $this->assertTrue($byCategory->appliesTo($inGrandchild), 'A category coupon covers the whole sub-tree.');
        $this->assertFalse($byCategory->appliesTo($elsewhere));

        $this->assertTrue($byLeaf->appliesTo($inGrandchild));
        $this->assertFalse($byLeaf->appliesTo($inRoot));

        $this->assertTrue($stringIds->appliesTo($elsewhere), 'Ids saved as strings by a form still match.');
    }

    public function test_casts_and_defaults(): void
    {
        $coupon = Coupon::create(['code' => 'new5', 'type' => CouponType::Percent, 'value' => 5])->fresh();

        $this->assertSame('NEW5', $coupon->code);
        $this->assertSame(CouponType::Percent, $coupon->type);
        $this->assertSame(CouponScope::All, $coupon->scope);
        $this->assertSame(0, $coupon->min_order_amount);
        $this->assertSame(0, $coupon->used_count);
        $this->assertTrue($coupon->is_active);
        $this->assertNull($coupon->scope_ids);
        $this->assertNull($coupon->max_discount);
    }
}
