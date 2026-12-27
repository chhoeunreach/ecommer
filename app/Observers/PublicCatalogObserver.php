<?php

namespace App\Observers;

use App\Services\Performance\PublicCatalogCache;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

class PublicCatalogObserver implements ShouldHandleEventsAfterCommit
{
    public function saved($model): void
    {
        app(PublicCatalogCache::class)->invalidate();
    }

    public function deleted($model): void
    {
        app(PublicCatalogCache::class)->invalidate();
    }
}
