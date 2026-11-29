<?php

namespace App\Models;

use App\Models\Concerns\BustsPageCache;
use Database\Factories\FilterGroupFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A listing filter ("Con lăn massage"). `code` is the query-string key; a group
 * without a category is global.
 */
class FilterGroup extends Model
{
    /** @use HasFactory<FilterGroupFactory> */
    use BustsPageCache, HasFactory;

    protected $fillable = [
        'category_id',
        'name',
        'code',
        'sort_order',
        'is_active',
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
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return HasMany<FilterOption, $this>
     */
    public function options(): HasMany
    {
        return $this->hasMany(FilterOption::class)->orderBy('sort_order')->orderBy('id');
    }

    public function scopeActive(Builder $query): void
    {
        $query->where($query->qualifyColumn('is_active'), true);
    }

    /**
     * Groups of the given categories plus the global ones.
     *
     * @param  int|list<int>  $categoryIds
     */
    public function scopeForCategories(Builder $query, int|array $categoryIds): void
    {
        $column = $query->qualifyColumn('category_id');

        $query->where(static function (Builder $query) use ($column, $categoryIds): void {
            $query->whereNull($column)->orWhereIn($column, (array) $categoryIds);
        });
    }

    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy($query->qualifyColumn('sort_order'))->orderBy($query->qualifyColumn('id'));
    }
}
