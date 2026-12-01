<?php

declare(strict_types=1);

namespace Mindtwo\Flipbook\Statamic\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Statamic\Assets\Asset;

/**
 * A new build of the asset's flipbook went live. Listen to it to purge caches that Statamic's
 * static caching does not cover (CDN, {{ cache }} tags).
 */
class FlipbookPublished
{
    use Dispatchable;

    public function __construct(public Asset $asset) {}
}
