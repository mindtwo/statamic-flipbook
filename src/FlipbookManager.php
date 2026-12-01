<?php

declare(strict_types=1);

namespace Mindtwo\Flipbook\Statamic;

use Closure;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Mindtwo\Flipbook\Manifest;
use Mindtwo\Flipbook\Options;
use Mindtwo\Flipbook\Statamic\Jobs\GenerateFlipbook;
use Statamic\Assets\Asset;
use Statamic\Facades\AssetContainer;
use Throwable;

/**
 * Storage and status of the flipbooks.
 *
 *   flipbooks/{key}/status.json            state, progress, current run, active and previous build
 *   flipbooks/{key}/{run}/flipbook.json    every run builds into a directory named after it
 *   flipbooks/{key}/{run}/pages/…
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
     * Merges changes into the stored status, under a lock so a conversion and a new dispatch never
     * overwrite each other. With $run, only while that conversion is still the current one: a run
     * that was superseded (file replaced, regenerated) must not write. A closure receives the
     * stored status and returns the changes, or null to write nothing.
     *
     * @param  array<string, mixed>|Closure(array<string, mixed>): (array<string, mixed>|null)  $changes
     */
    public function writeStatus(Asset|string $asset, array|Closure $changes, ?string $run = null): bool
    {
        return Cache::lock('flipbook:'.$this->key($asset), 10)->block(10, function () use ($asset, $changes, $run): bool {
            $status = $this->status($asset);

            if ($run !== null && ($status['run'] ?? null) !== $run) {
                return false;
            }

            $changes = $changes instanceof Closure ? $changes($status) : $changes;

            if ($changes === null) {
                return false;
            }

            $status = array_merge($status, $changes, [
                'asset' => $asset instanceof Asset ? $asset->id() : $asset,
                'updated_at' => now()->toIso8601String(),
            ]);

            return $this->disk()->put(
                $this->dir($asset).'/status.json',
                (string) json_encode($status, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ) !== false;
        });
    }

    /**
     * Has the current file already been queued or converted? A conversion that stopped reporting
     * progress for longer than the job timeout counts as abandoned (worker killed, request timed
     * out) and may be started again.
     *
     * @param  array<string, mixed>|null  $status  the stored status, if already read
     */
    public function isCurrent(Asset $asset, ?array $status = null): bool
    {
        $status ??= $this->status($asset);

        return ($status['version'] ?? null) === $this->fingerprint($asset) && ! $this->isStale($status);
    }

    /**
     * @param  array<string, mixed>  $status
     */
    public function isStale(array $status): bool
    {
        // A queued conversion waits for the worker, however long the queue is.
        if (($status['state'] ?? null) !== self::PROCESSING) {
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
     * Is the given conversion still the current one for this file? Every dispatch starts a run of
     * its own, older runs stop. Reads the stored status every time, it changes while a run converts.
     *
     * @phpstan-impure
     */
    public function expects(Asset $asset, string $version, string $run): bool
    {
        return ($this->status($asset)['run'] ?? null) === $run && $this->fingerprint($asset) === $version;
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

        $version = $this->fingerprint($asset);
        $run = Str::lower(Str::random(12));

        $this->writeStatus($asset, [
            'state' => self::QUEUED,
            'version' => $version,
            'run' => $run,
            'progress' => 0,
            'total' => null,
            'error' => null,
        ]);

        try {
            GenerateFlipbook::dispatch($asset->id(), $version, $run)
                ->onConnection(config('flipbook.queue_connection'))
                ->onQueue(config('flipbook.queue'));
        } catch (Throwable $e) {
            // Queue unreachable: without a job the status must not claim one, the next try queues again.
            $this->writeStatus($asset, ['state' => self::FAILED, 'version' => null, 'error' => 'The conversion could not be queued.'], $run);

            throw $e;
        }
    }

    /**
     * The active (complete) build for the frontend.
     *
     * @param  array<string, mixed>|null  $status  the stored status, if already read
     * @return array{url: string, manifest: Manifest}|null
     */
    public function published(Asset $asset, ?array $status = null): ?array
    {
        $build = ($status ?? $this->status($asset))['active'] ?? null;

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
     * and visitors who still have the page open keep loading the previous build. The build of the
     * current run (named after it) may still be uploading.
     */
    public function pruneBuilds(Asset $asset): void
    {
        $status = $this->status($asset);
        $keep = array_filter([$status['active'] ?? null, $status['previous'] ?? null, $status['run'] ?? null]);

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
        $containers = (array) config('flipbook.containers', ['*']);
        $pdfs = collect();

        // Queries the PDFs of the handled containers instead of loading every asset.
        foreach (AssetContainer::all() as $container) {
            if (in_array('*', $containers, true) || in_array($container->handle(), $containers, true)) {
                $pdfs = $pdfs->merge($container->queryAssets()->whereIn('extension', ['pdf', 'PDF'])->get());
            }
        }

        return $pdfs
            ->filter(fn (mixed $asset): bool => $asset instanceof Asset && $this->handles($asset))
            ->sortByDesc(fn (Asset $asset): int => $asset->lastModified()->getTimestamp())
            ->values();
    }
}
