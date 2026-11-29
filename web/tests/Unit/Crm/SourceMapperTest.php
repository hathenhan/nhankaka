<?php

namespace Tests\Unit\Crm;

use App\Models\Lead;
use App\Services\Crm\SourceMapper;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SourceMapperTest extends TestCase
{
    /**
     * @return array<string, array{array<string, ?string>, string}>
     */
    public static function cases(): array
    {
        return [
            'default web' => [['source' => 'web'], 'WEB'],
            'generic page source ignored' => [['source' => 'product-page'], 'WEB'],
            'explicit channel' => [['source' => 'zalo'], 'ZALO'],
            'explicit code' => [['source' => 'TIKTOK'], 'TIKTOK'],
            'explicit beats utm' => [['source' => 'email', 'utm_source' => 'google'], 'EMAIL'],
            'utm facebook' => [['utm_source' => 'Facebook'], 'FB'],
            'utm contains' => [['utm_source' => 'google_search_brand'], 'GG'],
            'utm youtube' => [['utm_source' => 'youtube'], 'YT'],
            'utm unknown falls to default' => [['utm_source' => 'baomoi'], 'WEB'],
            'fbclid' => [['fbclid' => 'abc'], 'FB'],
            'gclid' => [['gclid' => 'abc'], 'GG'],
            'utm beats click id' => [['utm_source' => 'tiktok', 'gclid' => 'abc'], 'TIKTOK'],
            'blank values ignored' => [['source' => ' ', 'utm_source' => '', 'gclid' => ''], 'WEB'],
        ];
    }

    /**
     * @param  array<string, ?string>  $attributes
     */
    #[DataProvider('cases')]
    public function test_maps_source(array $attributes, string $expected): void
    {
        $this->assertSame($expected, (new SourceMapper)->for((new Lead)->forceFill($attributes)));
    }

    public function test_default_comes_from_config(): void
    {
        config(['crm.source' => 'SITE']);

        $this->assertSame('SITE', (new SourceMapper)->for(new Lead));
    }
}
