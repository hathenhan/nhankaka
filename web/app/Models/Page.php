<?php

namespace App\Models;

use App\Enums\FooterGroup;
use App\Models\Concerns\BustsPageCache;
use App\Models\Concerns\HasSlug;
use App\Models\Concerns\PreparesForSave;
use Database\Factories\PageFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * CMS page (policy, guide, about) served at the root level: "/{slug}".
 *
 * @property-read string $url
 */
class Page extends Model
{
    /** @use HasFactory<PageFactory> */
    use BustsPageCache, HasFactory, HasSlug, PreparesForSave;

    protected $fillable = [
        'title',
        'slug',
        'content',
        'footer_group',
        'meta_title',
        'meta_description',
        'is_active',
        'sort_order',
    ];

    protected $attributes = [
        'is_active' => true,
        'sort_order' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'footer_group' => FooterGroup::class,
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    protected function prepareForSave(): void
    {
        $this->fillSlugWhenEmpty();
    }

    protected function slugSource(): string
    {
        return 'title';
    }

    /**
     * @return Attribute<string, never>
     */
    protected function url(): Attribute
    {
        return Attribute::get(fn (): string => '/'.$this->slug);
    }

    public function scopeActive(Builder $query): void
    {
        $query->where($query->qualifyColumn('is_active'), true);
    }

    public function scopeInFooterGroup(Builder $query, FooterGroup $group): void
    {
        $query->where($query->qualifyColumn('footer_group'), $group->value);
    }

    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy($query->qualifyColumn('sort_order'))->orderBy($query->qualifyColumn('title'));
    }
}
