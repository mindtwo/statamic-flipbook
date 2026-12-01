<?php

declare(strict_types=1);

namespace Mindtwo\Flipbook\Statamic\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Support\Facades\File;
use Mindtwo\Flipbook\Builder;
use Mindtwo\Flipbook\Exceptions\ConversionFailed;
use Mindtwo\Flipbook\Statamic\Events\FlipbookPublished;
use Mindtwo\Flipbook\Statamic\FlipbookManager;
use Statamic\Assets\Asset;
use Statamic\Facades\Asset as AssetFacade;
use Throwable;

/**
 * One run converts one version of a file. Every dispatch starts a run of its own (see
 * FlipbookManager::dispatch()); a run that was superseded in the meantime stops writing.
 */
class GenerateFlipbook implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout;

    public function __construct(public string $assetId, public string $version, public string $run)
    {
        $this->timeout = (int) config('flipbook.timeout', 900);
    }

    public function handle(FlipbookManager $manager): void
    {
        $asset = AssetFacade::find($this->assetId);

        // Deleted, replaced or regenerated in the meantime: this run is outdated.
        if (! $asset instanceof Asset || ! $manager->expects($asset, $this->version, $this->run)) {
            return;
        }

        if (! $manager->writeStatus($asset, ['state' => FlipbookManager::PROCESSING, 'progress' => 0], $this->run)) {
            return;
        }

        $this->raiseTimeLimitOnSync();

        $tmp = $this->tmpDir($manager);
        $build = $this->run;
        $target = $manager->dir($asset).'/'.$build;

        try {
            File::ensureDirectoryExists($tmp);
            $pdf = $tmp.'/source.pdf';
            $source = $asset->stream();
            try {
                file_put_contents($pdf, $source);
            } finally {
                fclose($source);
            }

            $title = (string) ($asset->get('title') ?: pathinfo((string) $asset->basename(), PATHINFO_FILENAME));
            $manifest = (new Builder($manager->options()))->build(
                $pdf,
                $tmp.'/out',
                $title,
                function (int $done, int $total) use ($manager, $asset): void {
                    // Replaced or regenerated meanwhile: stop rendering, a newer run owns the status.
                    if (! $manager->writeStatus($asset, ['progress' => $done, 'total' => $total], $this->run)) {
                        throw new RunSuperseded;
                    }
                },
            );

            // Upload into a build directory of its own; the active build stays untouched.
            $disk = $manager->disk();
            foreach (File::allFiles($tmp.'/out') as $file) {
                $stream = fopen($file->getPathname(), 'r');
                if ($stream === false) {
                    throw new \RuntimeException('Generated file could not be read: '.$file->getRelativePathname());
                }
                $disk->put($target.'/'.$file->getRelativePathname(), $stream);
                fclose($stream);
            }

            // Switches only while this run is still the current one, so an older run never
            // replaces a newer edition.
            $live = $manager->writeStatus($asset, fn (array $status): array => [
                'state' => FlipbookManager::READY,
                'active' => $build,
                'previous' => $status['active'] ?? null,
                'pages' => $manifest->pageCount(),
                'tagged' => $manifest->tagged,
                'error' => null,
            ], $this->run);

            if (! $live) {
                $disk->deleteDirectory($target);

                return;
            }
        } catch (RunSuperseded) {
            return;
        } catch (Throwable $e) {
            $manager->disk()->deleteDirectory($target);

            // Expected failures (page limit, unreadable PDF, poppler missing) are shown in the
            // utility; only unexpected ones go to the error tracker.
            if ($e instanceof ConversionFailed) {
                $this->markFailed($manager, $e->getMessage());
            } else {
                $this->markFailed($manager, 'The conversion failed unexpectedly. Details are in the application log.');
                report($e);
            }

            return;
        } finally {
            File::deleteDirectory($tmp);
        }

        // The new build is live: a failing clean-up is reported, it must not take the build down.
        rescue(fn () => $manager->pruneBuilds($asset));

        FlipbookPublished::dispatch($asset);
    }

    /**
     * Called by the queue when the job was killed (timeout, worker crash) or could not run. A killed
     * run skips its own clean-up, so the temporary files and the unfinished build go here.
     */
    public function failed(?Throwable $exception): void
    {
        $manager = app(FlipbookManager::class);
        $this->markFailed($manager, 'The conversion was aborted.');

        File::deleteDirectory($this->tmpDir($manager));

        if (($manager->status($this->assetId)['active'] ?? null) !== $this->run) {
            $manager->disk()->deleteDirectory($manager->dir($this->assetId).'/'.$this->run);
        }
    }

    /**
     * On the "sync" queue the conversion runs inside the upload request, whose max_execution_time
     * (often 30 seconds) is far below what a long PDF takes. Workers enforce $timeout themselves.
     */
    private function raiseTimeLimitOnSync(): void
    {
        $limit = (int) ini_get('max_execution_time');

        if ($this->job instanceof SyncJob && $limit > 0 && $limit < $this->timeout && function_exists('set_time_limit')) {
            set_time_limit($this->timeout);
        }
    }

    /** Named after the run, so failed() finds it after the job was killed. */
    private function tmpDir(FlipbookManager $manager): string
    {
        return storage_path('app/flipbook-tmp/'.$manager->key($this->assetId).'-'.$this->run);
    }

    /** Only for the current run, and never once this run has published its build. */
    private function markFailed(FlipbookManager $manager, string $error): void
    {
        $manager->writeStatus($this->assetId, fn (array $status): ?array => ($status['state'] ?? null) === FlipbookManager::READY ? null : [
            'state' => FlipbookManager::FAILED,
            'error' => $error,
        ], $this->run);
    }
}
