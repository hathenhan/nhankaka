<?php

namespace Tests\Feature\Design;

use App\View\Icons;
use App\View\Storefront;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class IconSpriteTest extends TestCase
{
    protected function tearDown(): void
    {
        Icons::flush();

        parent::tearDown();
    }

    public function test_the_committed_sprite_is_up_to_date(): void
    {
        $this->assertSame(
            Icons::buildSprite(),
            (string) file_get_contents(public_path(Icons::SPRITE)),
            'public/images/icons.svg is out of date: php artisan tinker --execute "App\View\Icons::writeSprite()"',
        );
    }

    public function test_every_icon_named_in_the_views_is_in_the_sprite(): void
    {
        $names = Icons::usedNames();

        foreach (['o-scale', 'o-check-circle', 's-bolt', 'm-star', 'o-chevron-down', 'o-squares-2x2', 'o-cog-8-tooth', 'o-heart', 'o-calendar-days'] as $name) {
            $this->assertContains($name, $names);
            $this->assertTrue(Icons::inSprite($name), $name);
        }

        $this->assertMatchesRegularExpression('/^[0-9a-f]{8}$/', Icons::version());
    }

    public function test_the_component_prints_a_use_of_the_versioned_sprite(): void
    {
        $html = Blade::render('<x-ui.icon name="o-scale" class="size-4" x-bind:class="on ? \'text-ok\' : \'\'" />');

        $this->assertSame(
            '<svg class="size-4" x-bind:class="on ? &#039;text-ok&#039; : &#039;&#039;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><use href="/images/icons.svg?v='.Icons::version().'#o-scale"/></svg>',
            $html,
        );

        // Solid and mini icons keep their own viewBox and fill.
        $this->assertStringContainsString('viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><use href="/images/icons.svg?v='.Icons::version().'#s-bolt"/>', Blade::render('<x-ui.icon name="heroicon-s-bolt" />'));
        $this->assertStringContainsString('viewBox="0 0 20 20" fill="currentColor"', Blade::render('<x-ui.icon name="m-star" />'));
    }

    public function test_a_meaningful_icon_gets_a_title_instead_of_aria_hidden(): void
    {
        $html = (string) Icons::svg('o-truck', ['class' => 'size-5', 'title' => 'Giao hàng <nhanh>']);

        $this->assertStringContainsString('role="img"><title>Giao hàng &lt;nhanh&gt;</title><use ', $html);
        $this->assertStringNotContainsString('aria-hidden', $html);
    }

    public function test_an_icon_missing_from_the_sprite_is_rendered_inline_and_an_unknown_one_not_at_all(): void
    {
        $this->assertFalse(Icons::inSprite('o-beaker'));

        $inline = (string) Icons::svg('o-beaker', ['class' => 'size-5']);
        $this->assertStringContainsString('<svg class="size-5"', $inline);
        $this->assertStringContainsString('<path', $inline);
        $this->assertStringNotContainsString('<use', $inline);

        $this->assertSame('', (string) Icons::svg('o-does-not-exist'));
        $this->assertSame('', (string) Icons::svg('not an icon'));
    }

    public function test_storefront_icon_uses_the_sprite_and_falls_back(): void
    {
        $this->assertStringContainsString('#o-heart"/></svg>', (string) Storefront::icon('heroicon-o-heart', 'size-5'));
        // A short or unknown name (category icons are free text) falls back to the default icon.
        $this->assertStringContainsString('#o-squares-2x2"/></svg>', (string) Storefront::icon('heart', 'size-5'));
        $this->assertStringContainsString('#o-squares-2x2"/></svg>', (string) Storefront::icon('heroicon-o-does-not-exist', 'size-5'));
    }

    public function test_the_sprite_holds_bare_symbols(): void
    {
        $sprite = (string) file_get_contents(public_path(Icons::SPRITE));

        $this->assertStringStartsWith('<svg xmlns="http://www.w3.org/2000/svg">', $sprite);
        $this->assertStringContainsString('<symbol id="o-scale" viewBox="0 0 24 24"><path ', $sprite);
        // Presentation attributes live on the referencing <svg>, so utility classes keep working.
        $this->assertDoesNotMatchRegularExpression('/<symbol[^>]*(fill|stroke)=/', $sprite);
    }
}
