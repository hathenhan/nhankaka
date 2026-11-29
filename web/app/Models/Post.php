<?php

namespace App\Models;

use App\Models\Concerns\BustsPageCache;
use App\Models\Concerns\HasSlug;
use App\Models\Concerns\PreparesForSave;
use Carbon\CarbonInterface;
use Database\Factories\PostFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Blog article at "/tin-tuc/{slug}".
 *
 * @property-read string $url
 */
class Post extends Model
{
    /** @use HasFactory<PostFactory> */
    use BustsPageCache, HasFactory, HasSlug, PreparesForSave;

    protected $fillable = [
        'post_category_id',
        'title',
        'slug',
        'excerpt',
        'content',
        'image_path',
        'author_name',
        'faqs',
        'is_published',
        'published_at',
        'view_count',
        'meta_title',
        'meta_description',
        'source_url',
    ];

    protected $attributes = [
        'is_published' => false,
        'view_count' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'faqs' => 'array',
            'is_published' => 'boolean',
            'published_at' => 'datetime',
            'view_count' => 'integer',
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
     * @return list<string>
     */
    protected function pageCacheIgnoredAttributes(): array
    {
        return ['view_count'];
    }

    /**
     * @return BelongsTo<PostCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(PostCategory::class, 'post_category_id');
    }

    /**
     * @return Attribute<string, never>
     */
    protected function url(): Attribute
    {
        return Attribute::get(fn (): string => '/tin-tuc/'.$this->slug);
    }

    /**
     * Published and not scheduled for later.
     */
    public function scopePublished(Builder $query, ?CarbonInterface $now = null): void
    {
        $publishedAt = $query->qualifyColumn('published_at');

        $query->where($query->qualifyColumn('is_published'), true)
            ->where(static function (Builder $query) use ($publishedAt, $now): void {
                $query->whereNull($publishedAt)->orWhere($publishedAt, '<=', $now ?? now());
            });
    }

    /**
     * Newest first by publication date; undated posts come last.
     */
    public function scopeLatestPublished(Builder $query): void
    {
        $query->orderByDesc($query->qualifyColumn('published_at'))->orderByDesc($query->qualifyColumn('id'));
    }

    public function isPublished(?CarbonInterface $now = null): bool
    {
        return $this->is_published
            && ($this->published_at === null || $this->published_at->lte($now ?? now()));
    }
}
