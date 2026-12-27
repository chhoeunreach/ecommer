<?php

namespace Tests\Unit\Security;

use App\Services\Performance\PublicCatalogCache;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class PublicCatalogCacheTest extends TestCase
{
    public function test_cache_reuses_public_result_and_invalidation_changes_namespace(): void
    {
        config(['cache.default' => 'array', 'traffic.catalog_cache_enabled' => true]);
        $cache = new PublicCatalogCache;
        $calls = 0;
        $load = function () use (&$calls) { return ++$calls; };
        $this->assertSame(1, $cache->remember('categories', $load));
        $this->assertSame(1, $cache->remember('categories', $load));
        $cache->invalidate();
        $this->assertSame(2, $cache->remember('categories', $load));
    }

    public function test_contention_does_not_run_another_database_loader(): void
    {
        config(['cache.default' => 'array', 'traffic.catalog_cache_enabled' => true]);
        Cache::put('public-catalog:version', 'test', 60);
        $lock = Cache::lock('public-catalog:test:categories:lock', 30);
        $lock->get();
        $this->expectException(\Illuminate\Contracts\Cache\LockTimeoutException::class);
        try {
            (new PublicCatalogCache)->remember('categories', function () {
                $this->fail('A contended cache miss must not issue another database query.');
            });
        } finally {
            $lock->release();
        }
    }
}
