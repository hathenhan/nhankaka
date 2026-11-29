<?php

namespace App\Models;

use App\Models\Concerns\BustsPageCache;
use Database\Factories\RedirectFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Admin-managed redirect from an old path to a new URL.
 */
class Redirect extends Model
{
    /** @use HasFactory<RedirectFactory> */
    use BustsPageCache, HasFactory;

    protected $fillable = [
        'from_path',
        'to_url',
        'status_code',
        'hits',
        'is_active',
    ];

    protected $attributes = [
        'status_code' => 301,
        'hits' => 0,
        'is_active' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status_code' => 'integer',
            'hits' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return list<string>
     */
    protected function pageCacheIgnoredAttributes(): array
    {
        return ['hits'];
    }

    /**
     * @return Attribute<string, string>
     */
    protected function fromPath(): Attribute
    {
        return Attribute::set(static fn (string $value): string => self::normalizePath($value));
    }

    /**
     * Canonical form used for storage and lookup: path only (no scheme, host,
     * query string or fragment), leading slash, no trailing slash except for "/".
     */
    public static function normalizePath(string $path): string
    {
        $path = trim($path);

        if (preg_match('#^https?://[^/]+(.*)$#i', $path, $matches) === 1) {
            $path = $matches[1];
        }

        $path = (string) preg_replace('/[?#].*$/s', '', $path);
        $path = '/'.trim($path, '/');

        return $path;
    }

    /**
     * The active redirect for a request path, if any.
     */
    public static function findForPath(string $path): ?self
    {
        return static::query()->active()->where('from_path', self::normalizePath($path))->first();
    }

    public function scopeActive(Builder $query): void
    {
        $query->where($query->qualifyColumn('is_active'), true);
    }
}
