<?php

declare(strict_types=1);

namespace Mindtwo\Flipbook\Statamic\Listeners;

use Mindtwo\Flipbook\Statamic\FlipbookManager;
use Statamic\Assets\Asset;
use Statamic\Events\AssetDeleted;
use Statamic\Events\AssetReuploaded;
use Statamic\Events\AssetSaved;
use Statamic\Events\AssetUploaded;

/**
 * Uploading or reuploading a PDF starts the conversion, deleting it removes the generated pages.
 * "Replace" needs no handling of its own: the replacement was uploaded or saved before, and
 * deleting the original fires AssetDeleted.
 */
class HandleAssetEvents
{
    public function __construct(private FlipbookManager $manager) {}

    public function handle(AssetUploaded|AssetReuploaded|AssetSaved|AssetDeleted $event): void
    {
        if ($event instanceof AssetDeleted) {
            if ($event->asset instanceof Asset && $this->manager->isPdf($event->asset)) {
                $this->manager->delete($event->asset);
            }

            return;
        }

        $asset = $event->asset;

        if (! $asset instanceof Asset) {
            return;
        }

        // Moved or renamed: the flipbook belongs to the old ID. Its pages are removed, the asset is
        // converted again under its new ID.
        if ($event instanceof AssetSaved && $this->manager->isPdf($asset)) {
            $original = $asset->getOriginal('path');

            if (is_string($original) && $original !== $asset->path()) {
                $this->manager->delete($asset->containerHandle().'::'.$original);
            }
        }

        if (! $this->manager->handles($asset)) {
            return;
        }

        // AssetSaved also fires for metadata changes (alt text, title): dispatch() compares the
        // file fingerprint and only queues a conversion when the file itself changed.
        $this->manager->dispatch($asset, force: $event instanceof AssetReuploaded);
    }
}
