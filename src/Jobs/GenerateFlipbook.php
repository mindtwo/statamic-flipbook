<?php

declare(strict_types=1);

namespace Mindtwo\Flipbook\Statamic\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Mindtwo\Flipbook\Builder;
use Mindtwo\Flipbook\Statamic\Events\FlipbookPublished;
use Mindtwo\Flipbook\Statamic\FlipbookManager;
use Statamic\Assets\Asset;
use Statamic\Facades\Asset as AssetFacade;
use Throwable;

class GenerateFlipbook implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout;

    /** The uniqueness lock expires, so an abandoned run can be started again. */
    public int $uniqueFor;

    public function __construct(public string $assetId, public string $version)
    {
        $this->timeout = (int) config('flipbook.timeout', 900);
        $this->uniqueFor = $this->timeout;
    }

    public function uniqueId(): string
    {
        return $this->assetId.'|'.$this->version;
    }

    public function handle(FlipbookManager $manager): void
    {
        $asset = AssetFacade::find($this->assetId);

        // Deleted or replaced again in the meantime: this run is outdated.
        if (! $asset instanceof Asset || ! $manager->expects($asset, $this->version)) {
            return;
        }

        $tmp = storage_path('app/flipbook-tmp/'.Str::random(12));
        $build = $this->version.'-'.Str::lower(Str::random(6));
        $target = $manager->dir($asset).'/'.$build;

        try {
            File::ensureDirectoryExists($tmp);
            $pdf = $tmp.'/source.pdf';
            file_put_contents($pdf, $asset->stream());

            $manager->writeStatus($asset, ['state' => FlipbookManager::PROCESSING, 'progress' => 0]);

            $title = (string) ($asset->get('title') ?: pathinfo((string) $asset->basename(), PATHINFO_FILENAME));
            $manifest = (new Builder($manager->options()))->build(
                $pdf,
                $tmp.'/out',
                $title,
                function (int $done, int $total) use ($manager, $asset): void {
                    if ($manager->expects($asset, $this->version)) {
                        $manager->writeStatus($asset, ['progress' => $done, 'total' => $total]);
                    }
                },
            );

            // The file was replaced while this run was converting: a newer run owns the status.
            if (! $manager->expects($asset, $this->version)) {
                return;
            }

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

            // Checked again right before switching, so an older run never replaces a newer edition.
            if (! $manager->expects($asset, $this->version)) {
                $disk->deleteDirectory($target);

                return;
            }

            $manager->writeStatus($asset, [
                'state' => FlipbookManager::READY,
                'active' => $build,
                'previous' => $manager->status($asset)['active'] ?? null,
                'pages' => $manifest->pageCount(),
                'tagged' => $manifest->tagged,
                'error' => null,
            ]);
            $manager->pruneBuilds($asset);
        } catch (Throwable $e) {
            $manager->disk()->deleteDirectory($target);
            $this->markFailed($manager, $e);
            report($e);

            return;
        } finally {
            File::deleteDirectory($tmp);
        }

        FlipbookPublished::dispatch($asset);
    }

    /** Called by the queue when the job was killed (timeout, worker crash) or could not run. */
    public function failed(?Throwable $exception): void
    {
        $this->markFailed(app(FlipbookManager::class), $exception);
    }

    private function markFailed(FlipbookManager $manager, ?Throwable $exception): void
    {
        $asset = AssetFacade::find($this->assetId);

        if ($asset instanceof Asset && $manager->expects($asset, $this->version)) {
            $manager->writeStatus($asset, [
                'state' => FlipbookManager::FAILED,
                'error' => $exception?->getMessage() ?: 'The conversion was aborted.',
            ]);
        }
    }
}
