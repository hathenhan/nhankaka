<?php

namespace App\Models;

use App\Enums\Region;
use App\Enums\StoreType;
use App\Models\Concerns\BustsPageCache;
use App\Models\Concerns\HasSlug;
use App\Models\Concerns\PreparesForSave;
use Database\Factories\StoreFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Showroom or dealer, at "/cua-hang/{slug}".
 *
 * @property-read string $url
 */
class Store extends Model
{
    /** @use HasFactory<StoreFactory> */
    use BustsPageCache, HasFactory, HasSlug, PreparesForSave;

    protected $fillable = [
        'name',
        'slug',
        'type',
        'region',
        'province_code',
        'address',
        'phone',
        'opening_hours',
        'latitude',
        'longitude',
        'map_url',
        'image_path',
        'description',
        'is_active',
        'sort_order',
    ];

    protected $attributes = [
        'type' => 'showroom',
        'is_active' => true,
        'sort_order' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => StoreType::class,
            'region' => Region::class,
            'latitude' => 'float',
            'longitude' => 'float',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    protected function prepareForSave(): void
    {
        $this->fillSlugWhenEmpty();
    }

    /**
     * @return Attribute<string, never>
     */
    protected function url(): Attribute
    {
        return Attribute::get(fn (): string => '/cua-hang/'.$this->slug);
    }

    public function hasCoordinates(): bool
    {
        return $this->latitude !== null && $this->longitude !== null;
    }

    public function scopeActive(Builder $query): void
    {
        $query->where($query->qualifyColumn('is_active'), true);
    }

    public function scopeInRegion(Builder $query, Region $region): void
    {
        $query->where($query->qualifyColumn('region'), $region->value);
    }

    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy($query->qualifyColumn('sort_order'))->orderBy($query->qualifyColumn('name'));
    }
}
