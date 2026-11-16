<?php

declare(strict_types=1);

namespace Mindtwo\Flipbook\Statamic\Listeners;

use Mindtwo\Flipbook\Statamic\FlipbookManager;
use Statamic\Assets\Asset;
use Statamic\Events\AssetDeleted;
use Statamic\Events\AssetReplaced;
use Statamic\Events\AssetReuploaded;
use Statamic\Events\AssetSaved;
use Statamic\Events\AssetUploaded;

/**
 * Uploading or replacing a PDF starts the conversion, deleting it removes the generated pages.
 */
class HandleAssetEvents
{
    public function __construct(private FlipbookManager $manager) {}

    public function handle(AssetUploaded|AssetReuploaded|AssetReplaced|AssetSaved|AssetDeleted $event): void
    {
        if ($event instanceof AssetDeleted) {
            if ($event->asset instanceof Asset && $this->manager->isPdf($event->asset)) {
                $this->manager->delete($event->asset);
            }

            return;
        }

        if ($event instanceof AssetReplaced) {
            if ($event->originalAsset instanceof Asset && $this->manager->isPdf($event->originalAsset)) {
                $this->manager->delete($event->originalAsset);
            }
            $asset = $event->newAsset;
        } else {
            $asset = $event->asset;
        }

        if (! $asset instanceof Asset || ! $this->manager->handles($asset)) {
            return;
        }

        // AssetSaved also fires for metadata changes (alt text, title): dispatch() compares the
        // file fingerprint and only queues a conversion when the file itself changed.
        $this->manager->dispatch($asset, force: $event instanceof AssetReuploaded);
    }
}
