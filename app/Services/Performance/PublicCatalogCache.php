<?php

namespace App\Services\Performance;

use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** Only explicitly selected public catalog queries may use this cache. */
class PublicCatalogCache
{
    public function remember(string $name, Closure $load)
    {
        if (! config('traffic.catalog_cache_enabled', false)) {
            return $load();
        }
        Cache::add('public-catalog:version', (string) Str::uuid(), 86400);
        $key = 'public-catalog:'.Cache::get('public-catalog:version').':'.$name;
        if (($value = Cache::get($key)) !== null) {
            return $value;
        }

        // A bounded wait prevents every worker querying the DB on a cold miss.
        return Cache::lock($key.':lock', 30)->block(2, function () use ($key, $load) {
            return Cache::remember($key, 300 + random_int(0, 60), $load);
        });
    }

    public function invalidate(): void
    {
        // New readers use a new namespace. An old in-flight fill cannot revive it.
        Cache::put('public-catalog:version', (string) Str::uuid(), 86400);
    }
}
