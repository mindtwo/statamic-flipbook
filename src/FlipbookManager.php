<?php

declare(strict_types=1);

namespace Mindtwo\Flipbook\Statamic;

use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Mindtwo\Flipbook\Manifest;
use Mindtwo\Flipbook\Options;
use Mindtwo\Flipbook\Statamic\Jobs\GenerateFlipbook;
use Statamic\Assets\Asset;
use Statamic\Facades\Asset as AssetFacade;

/**
 * Storage and status of the flipbooks.
 *
 *   flipbooks/{key}/status.json            state, progress, the active and the previous build
 *   flipbooks/{key}/{build}/flipbook.json
 *   flipbooks/{key}/{build}/pages/…
 *
 * A new build only becomes active once it is complete; the previous edition stays online until then
 * and is kept for one more edition, so cached pages that still point at it keep working.
 */
class FlipbookManager
{
    public const QUEUED = 'queued';

    public const PROCESSING = 'processing';

    public const READY = 'ready';

    public const FAILED = 'failed';

    public function disk(): FilesystemAdapter
    {
        $disk = Storage::disk((string) config('flipbook.disk', 'public'));

        if (! $disk instanceof FilesystemAdapter) {
            throw new \RuntimeException('The flipbook disk must be a Laravel filesystem disk.');
        }

        return $disk;
    }

    public function options(): Options
    {
        return Options::fromArray((array) config('flipbook', []));
    }

    public function isPdf(Asset $asset): bool
    {
        return strtolower((string) $asset->extension()) === 'pdf';
    }

    public function handles(Asset $asset): bool
    {
        if (! $this->isPdf($asset)) {
            return false;
        }

        $containers = (array) config('flipbook.containers', ['*']);

        return in_array('*', $containers, true) || in_array($asset->container()->handle(), $containers, true);
    }

    public function key(Asset|string $asset): string
    {
        return substr(sha1($asset instanceof Asset ? $asset->id() : $asset), 0, 16);
    }

    public function dir(Asset|string $asset): string
    {
        return trim((string) config('flipbook.path', 'flipbooks'), '/').'/'.$this->key($asset);
    }

    /** Changes whenever the file is replaced. */
    public function fingerprint(Asset $asset): string
    {
        return substr(sha1($asset->id().'|'.$asset->size().'|'.$asset->lastModified()->getTimestamp()), 0, 10);
    }

    /**
     * @return array<string, mixed>
     */
    public function status(Asset|string $asset): array
    {
        $file = $this->dir($asset).'/status.json';

        if (! $this->disk()->exists($file)) {
            return [];
        }

        $status = json_decode((string) $this->disk()->get($file), true);

        return is_array($status) ? $status : [];
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    public function writeStatus(Asset|string $asset, array $changes): array
    {
        $status = array_merge($this->status($asset), $changes, [
            'asset' => $asset instanceof Asset ? $asset->id() : $asset,
            'updated_at' => now()->toIso8601String(),
        ]);

        $this->disk()->put(
            $this->dir($asset).'/status.json',
            (string) json_encode($status, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        );

        return $status;
    }

    /**
     * Has the current file already been queued or converted? A queued or running conversion that
     * has not reported progress for longer than the job timeout counts as abandoned (worker killed,
     * request timed out) and may be started again.
     */
    public function isCurrent(Asset $asset): bool
    {
        $status = $this->status($asset);

        return ($status['version'] ?? null) === $this->fingerprint($asset) && ! $this->isStale($status);
    }

    /**
     * @param  array<string, mixed>  $status
     */
    public function isStale(array $status): bool
    {
        if (! in_array($status['state'] ?? null, [self::QUEUED, self::PROCESSING], true)) {
            return false;
        }

        $updated = strtotime((string) ($status['updated_at'] ?? ''));

        return $updated === false || $updated < now()->getTimestamp() - $this->staleAfter();
    }

    /** Seconds without progress after which a pending conversion counts as abandoned. */
    public function staleAfter(): int
    {
        return max(60, (int) config('flipbook.timeout', 900));
    }

    /**
     * Is the given conversion still the one the status expects? Outdated runs must not write.
     * Reads the stored status every time, the answer changes while a conversion runs.
     *
     * @phpstan-impure
     */
    public function expects(Asset $asset, string $version): bool
    {
        return ($this->status($asset)['version'] ?? null) === $version && $this->fingerprint($asset) === $version;
    }

    /** Conversions on the "sync" driver run in the current request. */
    public function runsInBackground(): bool
    {
        $connection = config('flipbook.queue_connection') ?: config('queue.default');

        return config("queue.connections.{$connection}.driver") !== 'sync';
    }

    public function dispatch(Asset $asset, bool $force = false): void
    {
        if (! $force && $this->isCurrent($asset)) {
            return;
        }

        $this->writeStatus($asset, [
            'state' => self::QUEUED,
            'version' => $this->fingerprint($asset),
            'progress' => 0,
            'total' => null,
            'error' => null,
        ]);

        GenerateFlipbook::dispatch($asset->id(), $this->fingerprint($asset))
            ->onConnection(config('flipbook.queue_connection'))
            ->onQueue(config('flipbook.queue'));
    }

    /**
     * The active (complete) build for the frontend.
     *
     * @return array{url: string, manifest: Manifest}|null
     */
    public function published(Asset $asset): ?array
    {
        $build = $this->status($asset)['active'] ?? null;

        if (! is_string($build) || $build === '') {
            return null;
        }

        $json = $this->dir($asset).'/'.$build.'/'.Manifest::FILENAME;
        $manifest = $this->disk()->exists($json) ? Manifest::fromJson((string) $this->disk()->get($json)) : null;

        return $manifest ? ['url' => $this->disk()->url($json), 'manifest' => $manifest] : null;
    }

    public function delete(Asset|string $asset): void
    {
        $this->disk()->deleteDirectory($this->dir($asset));
    }

    /**
     * Removes every build except the active and the previous one. Pages cached before the switch
     * and visitors who still have the page open keep loading the previous build.
     */
    public function pruneBuilds(Asset $asset): void
    {
        $status = $this->status($asset);
        $keep = array_filter([$status['active'] ?? null, $status['previous'] ?? null]);

        foreach ($this->disk()->directories($this->dir($asset)) as $dir) {
            if (! in_array(basename($dir), $keep, true)) {
                $this->disk()->deleteDirectory($dir);
            }
        }
    }

    /**
     * PDFs of the configured containers, newest first.
     *
     * @return Collection<int, Asset>
     */
    public function allPdfs(): Collection
    {
        return AssetFacade::all()
            ->filter(fn (Asset $asset): bool => $this->handles($asset))
            ->sortByDesc(fn (Asset $asset): int => $asset->lastModified()->getTimestamp())
            ->values();
    }
}
