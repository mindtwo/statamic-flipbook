<?php

declare(strict_types=1);

namespace Mindtwo\Flipbook\Statamic\Listeners;

use Mindtwo\Flipbook\Statamic\Events\FlipbookPublished;
use Statamic\StaticCaching\Invalidator;

/**
 * Pages cached while the conversion ran still show the placeholder or the previous build. Applies
 * the static caching rules of the asset's container, as Statamic does when an asset is saved.
 */
class InvalidateStaticCache
{
    public function handle(FlipbookPublished $event): void
    {
        if (config('statamic.static_caching.strategy')) {
            app(Invalidator::class)->invalidate($event->asset);
        }
    }
}
