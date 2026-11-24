<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Base for the seeded lookup tables, which are always resolved by their stable `slug`.
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 */
abstract class LookupModel extends Model
{
    /**
     * In-memory cache of resolved lookups, keyed by model class and slug.
     *
     * @var array<class-string<LookupModel>, array<string, LookupModel>>
     */
    protected static array $slugCache = [];

    /**
     * Resolve the seeded record identified by the given slug, caching it for the rest of the process.
     *
     * @throws ModelNotFoundException<static>
     */
    public static function fromSlug(string $slug): static
    {
        /** @var static */
        return static::$slugCache[static::class][$slug]
            ??= static::query()->where('slug', $slug)->firstOrFail();
    }

    /**
     * Forget every cached lookup (e.g. between tests, when the seeded ids change).
     */
    public static function flushSlugCache(): void
    {
        static::$slugCache = [];
    }
}
