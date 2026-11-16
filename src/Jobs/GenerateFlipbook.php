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
use Mindtwo\Flipbook\Statamic\FlipbookManager;
use Statamic\Assets\Asset;
use Statamic\Facades\Asset as AssetFacade;
use Throwable;

class GenerateFlipbook implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout;

    public function __construct(public string $assetId, public string $version)
    {
        $this->timeout = (int) config('flipbook.timeout', 900);
    }

    public function uniqueId(): string
    {
        return $this->assetId.'|'.$this->version;
    }

    public function handle(FlipbookManager $manager): void
    {
        $asset = AssetFacade::find($this->assetId);

        // Deleted or replaced again in the meantime: this run is outdated.
        if (! $asset instanceof Asset || $manager->fingerprint($asset) !== $this->version) {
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
                    $manager->writeStatus($asset, ['progress' => $done, 'total' => $total]);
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

            $manager->writeStatus($asset, [
                'state' => FlipbookManager::READY,
                'active' => $build,
                'pages' => $manifest->pageCount(),
                'tagged' => $manifest->tagged,
                'error' => null,
            ]);
            $manager->pruneBuilds($asset, $build);
        } catch (Throwable $e) {
            $manager->writeStatus($asset, ['state' => FlipbookManager::FAILED, 'error' => $e->getMessage()]);
            $manager->disk()->deleteDirectory($target);
            report($e);
        } finally {
            File::deleteDirectory($tmp);
        }
    }
}
