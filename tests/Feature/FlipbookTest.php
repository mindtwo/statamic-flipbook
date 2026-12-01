<?php

declare(strict_types=1);

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Mindtwo\Flipbook\Options;
use Mindtwo\Flipbook\Poppler;
use Mindtwo\Flipbook\Statamic\Events\FlipbookPublished;
use Mindtwo\Flipbook\Statamic\FlipbookManager;
use Mindtwo\Flipbook\Statamic\Http\Controllers\UtilityController;
use Mindtwo\Flipbook\Statamic\Jobs\GenerateFlipbook;
use Statamic\Assets\ReplacementFile;
use Statamic\StaticCaching\Invalidator;

function manager(): FlipbookManager
{
    return app(FlipbookManager::class);
}

function requirePoppler(): void
{
    if (! (new Poppler)->available()) {
        test()->markTestSkipped('poppler-utils are not installed.');
    }
}

it('queues a conversion when a pdf is uploaded', function () {
    Queue::fake();

    $asset = uploadPdf();

    Queue::assertPushed(GenerateFlipbook::class, fn (GenerateFlipbook $job) => $job->assetId === 'uploads::magazine.pdf');
    expect(manager()->status($asset)['state'])->toBe(FlipbookManager::QUEUED);
});

it('ignores containers that are not configured', function () {
    Queue::fake();
    config(['flipbook.containers' => ['downloads']]);

    uploadPdf();

    Queue::assertNotPushed(GenerateFlipbook::class);
});

it('ignores files that are not pdfs', function () {
    Queue::fake();

    $asset = uploadFile('notes.txt', 'Not a PDF');

    expect(renderFlipbook(['src' => $asset->id()]))->toBe('');
    Queue::assertNotPushed(GenerateFlipbook::class);
});

it('converts a pdf replaced on disk once its metadata is regenerated', function () {
    Queue::fake();
    $asset = uploadPdf();
    Storage::disk('uploads')->put('magazine.pdf', (string) file_get_contents(__DIR__.'/../__fixtures__/sample.pdf').'%%');

    $this->artisan('statamic:assets:meta', ['container' => 'uploads'])->assertSuccessful();

    Queue::assertPushed(GenerateFlipbook::class, 2);
    expect(manager()->isCurrent(Statamic\Facades\Asset::find($asset->id())))->toBeTrue();
});

it('does not convert again when only metadata changes', function () {
    Queue::fake();
    $asset = uploadPdf();

    $asset->set('alt', 'Magazin')->save();

    Queue::assertPushed(GenerateFlipbook::class, 1);
});

it('converts the pdf and publishes the build', function () {
    requirePoppler();

    $asset = uploadPdf();
    $status = manager()->status($asset);
    $published = manager()->published($asset);

    expect($status['state'])->toBe(FlipbookManager::READY)
        ->and($status['pages'])->toBe(3)
        ->and($status['tagged'])->toBeFalse()
        ->and($published['manifest']->pageCount())->toBe(3)
        ->and($published['manifest']->title)->toBe('magazine')
        ->and(Storage::disk('public')->allFiles(manager()->dir($asset)))->toHaveCount(3 * 2 + 2);
});

it('keeps the previous build for cached pages and removes older ones', function () {
    requirePoppler();

    $asset = uploadPdf();
    $first = manager()->status($asset)['active'];

    manager()->dispatch($asset, force: true);
    $second = manager()->status($asset);

    expect($second['active'])->not->toBe($first)
        ->and($second['previous'])->toBe($first)
        ->and(Storage::disk('public')->directories(manager()->dir($asset)))
        ->toEqualCanonicalizing([manager()->dir($asset).'/'.$first, manager()->dir($asset).'/'.$second['active']]);

    manager()->dispatch($asset, force: true);
    $third = manager()->status($asset);

    expect($third['previous'])->toBe($second['active'])
        ->and(Storage::disk('public')->directories(manager()->dir($asset)))
        ->toEqualCanonicalizing([manager()->dir($asset).'/'.$second['active'], manager()->dir($asset).'/'.$third['active']]);
});

it('announces a published build', function () {
    requirePoppler();
    Event::fake([FlipbookPublished::class]);

    $asset = uploadPdf();

    Event::assertDispatched(FlipbookPublished::class, fn (FlipbookPublished $event) => $event->asset->id() === $asset->id());
});

it('invalidates the static cache once a build is published', function () {
    requirePoppler();
    config(['statamic.static_caching.strategy' => 'half']);

    $this->mock(Invalidator::class)
        ->shouldReceive('invalidate')
        ->once()
        ->withArgs(fn ($asset) => $asset->id() === 'uploads::magazine.pdf');

    uploadPdf();
});

it('keeps pages with a placeholder out of the static cache', function () {
    Queue::fake();
    uploadPdf();

    renderFlipbook(['src' => 'uploads::magazine.pdf']);

    expect(request()->attributes->get('statamic.static_caching.uncacheable'))->toBeTrue();
});

it('keeps the published edition when a conversion fails', function () {
    requirePoppler();

    $asset = uploadPdf();
    $active = manager()->status($asset)['active'];

    config(['flipbook.max_pages' => 1]);
    manager()->dispatch($asset, force: true);
    $status = manager()->status($asset);

    expect($status['state'])->toBe(FlipbookManager::FAILED)
        ->and($status['error'])->toContain('limit is 1')
        ->and($status['active'])->toBe($active)
        ->and(manager()->published($asset))->not->toBeNull();
});

it('keeps the previous edition online while a reuploaded pdf converts', function () {
    requirePoppler();
    $asset = uploadPdf();
    $first = manager()->status($asset)['active'];

    Queue::fake();
    Storage::fake('local');
    Storage::disk('local')->put('reupload/magazine.pdf', (string) file_get_contents(__DIR__.'/../__fixtures__/sample.pdf'));
    $asset->reupload(new ReplacementFile('reupload/magazine.pdf'));

    expect(manager()->status($asset)['state'])->toBe(FlipbookManager::QUEUED)
        ->and(manager()->published($asset)['url'])->toContain('/'.$first.'/');

    Queue::pushed(GenerateFlipbook::class)->sole()->handle(manager());

    expect(manager()->status($asset))->toMatchArray(['state' => FlipbookManager::READY, 'previous' => $first])
        ->and(manager()->published($asset)['url'])->not->toContain('/'.$first.'/');
});

it('keeps the flipbook of the original when an asset is replaced', function () {
    Queue::fake();
    $original = uploadPdf('magazine.pdf');
    $replacement = uploadPdf('magazine-02.pdf');

    $replacement->replace($original);

    expect(manager()->status($original)['state'])->toBe(FlipbookManager::QUEUED)
        ->and(manager()->status($replacement)['state'])->toBe(FlipbookManager::QUEUED);
    Queue::assertPushed(GenerateFlipbook::class, 2);
});

it('removes the flipbook of the original when it is deleted on replace', function () {
    Queue::fake();
    $original = uploadPdf('magazine.pdf');
    $replacement = uploadPdf('magazine-02.pdf');

    $replacement->replace($original, true);

    expect(Storage::disk('public')->exists(manager()->dir($original)))->toBeFalse()
        ->and(manager()->status($replacement)['state'])->toBe(FlipbookManager::QUEUED);
    Queue::assertPushed(GenerateFlipbook::class, 2);
});

it('converts a moved or renamed pdf again and removes the old pages', function (Closure $move, string $path) {
    Queue::fake();
    $asset = uploadPdf();
    $old = manager()->dir($asset);

    $move($asset);
    $moved = Statamic\Facades\Asset::find('uploads::'.$path);

    expect(Storage::disk('public')->exists($old))->toBeFalse()
        ->and(manager()->status($moved)['state'])->toBe(FlipbookManager::QUEUED);
    Queue::assertPushed(GenerateFlipbook::class, fn (GenerateFlipbook $job) => $job->assetId === 'uploads::'.$path);
})->with([
    'renamed' => [fn ($asset) => $asset->rename('magazine-renamed'), 'magazine-renamed.pdf'],
    'moved' => [fn ($asset) => $asset->move('archive'), 'archive/magazine.pdf'],
]);

it('keeps the new build live when removing old builds fails', function () {
    requirePoppler();
    Queue::fake();
    $asset = uploadPdf();
    $job = Queue::pushed(GenerateFlipbook::class)->sole();

    $job->handle(new class extends FlipbookManager
    {
        public function pruneBuilds(Statamic\Assets\Asset $asset): void
        {
            throw new RuntimeException('Disk unavailable');
        }
    });

    expect(manager()->status($asset))->toMatchArray(['state' => FlipbookManager::READY, 'active' => $job->run])
        ->and(manager()->published($asset))->not->toBeNull();
});

it('removes the generated pages when the pdf is deleted', function () {
    requirePoppler();

    $asset = uploadPdf();
    expect(Storage::disk('public')->exists(manager()->dir($asset).'/status.json'))->toBeTrue();

    $asset->delete();

    expect(Storage::disk('public')->exists(manager()->dir($asset)))->toBeFalse();
});

it('renders the viewer with text version and download', function () {
    requirePoppler();

    uploadPdf();
    $html = renderFlipbook(['src' => 'uploads::magazine.pdf', 'title' => 'Ausgabe 01']);

    expect($html)
        ->toContain('class="mt-flipbook"')
        ->toContain('data-title="Ausgabe 01"')
        ->toContain('data-pdf="/uploads/magazine.pdf"')
        ->toContain('<article data-page="2">')
        ->toContain('Zweiter Absatz')
        ->toContain('vendor/flipbook/flipbook.js');
});

it('shows the current title of the asset', function () {
    requirePoppler();

    $asset = uploadPdf();
    expect(renderFlipbook(['src' => 'uploads::magazine.pdf']))->toContain('data-title="magazine"');

    $asset->set('title', 'Spring 2026')->save();

    expect(renderFlipbook(['src' => 'uploads::magazine.pdf']))->toContain('data-title="Spring 2026"')
        ->and(renderFlipbook(['src' => 'uploads::magazine.pdf', 'title' => 'Issue 1']))->toContain('data-title="Issue 1"');
});

it('renders without download link when disabled', function () {
    requirePoppler();

    uploadPdf();
    $html = renderFlipbook(['src' => 'uploads::magazine.pdf', 'download' => false]);

    expect($html)->toContain('data-flipbook-src')->not->toContain('data-pdf=');
});

it('shows a placeholder with the pdf link while the conversion is queued', function () {
    Queue::fake();

    uploadPdf();
    $html = renderFlipbook(['src' => 'uploads::magazine.pdf']);

    expect($html)->toContain('mt-flipbook--placeholder')
        ->toContain('href="/uploads/magazine.pdf"')
        ->not->toContain('data-flipbook-src');
});

it('renders nothing for missing or non-pdf assets', function () {
    expect(renderFlipbook(['src' => 'uploads::missing.pdf']))->toBe('');
});

it('provides the flipbook fieldset', function () {
    $fieldset = Statamic\Facades\Fieldset::find('flipbook::flipbook');

    expect($fieldset)->not->toBeNull()
        ->and($fieldset->fields()->all()->keys()->all())->toBe(['pdf', 'title', 'show_download']);
});

it('adds the viewer assets only once per request', function () {
    Queue::fake();
    uploadPdf();

    $first = renderFlipbook(['src' => 'uploads::magazine.pdf']);
    $second = renderFlipbook(['src' => 'uploads::magazine.pdf']);

    expect($first)->toContain('flipbook.css')
        ->and($second)->not->toContain('flipbook.css');
});

it('accepts the value of an assets field', function () {
    Queue::fake();
    $asset = uploadPdf();

    expect(renderFlipbook(['src' => collect([$asset])]))->toContain('mt-flipbook')
        ->and(renderFlipbook(['src' => [$asset]]))->toContain('mt-flipbook');
});

it('marks a killed conversion as failed', function () {
    Queue::fake();
    $asset = uploadPdf();

    Queue::pushed(GenerateFlipbook::class)->first()->failed(null);

    expect(manager()->status($asset)['state'])->toBe(FlipbookManager::FAILED)
        ->and(manager()->status($asset)['error'])->toBe('The conversion was aborted.');
});

it('removes temporary files and the unfinished build of a killed conversion', function () {
    Queue::fake();
    $asset = uploadPdf();
    $job = Queue::pushed(GenerateFlipbook::class)->first();
    $tmp = storage_path('app/flipbook-tmp/'.manager()->key($asset).'-'.$job->run);
    $build = manager()->dir($asset).'/'.$job->run;
    File::ensureDirectoryExists($tmp);
    File::put($tmp.'/source.pdf', '%PDF');
    Storage::disk('public')->put($build.'/pages/page-001-200.webp', 'webp');

    $job->failed(null);

    expect(File::exists($tmp))->toBeFalse()
        ->and(Storage::disk('public')->exists($build))->toBeFalse()
        ->and(manager()->status($asset)['state'])->toBe(FlipbookManager::FAILED);
});

it('starts an abandoned conversion again', function () {
    Queue::fake();
    config(['queue.default' => 'database']);
    $asset = uploadPdf();
    manager()->writeStatus($asset, ['state' => FlipbookManager::PROCESSING]);

    expect(manager()->isCurrent($asset))->toBeTrue();

    $this->travel(manager()->staleAfter() + 1)->seconds();
    renderFlipbook(['src' => 'uploads::magazine.pdf']);

    expect(manager()->isCurrent($asset))->toBeTrue();
    Queue::assertPushed(GenerateFlipbook::class, 2);
});

it('does not queue a waiting conversion again', function () {
    Queue::fake();
    config(['queue.default' => 'database']);
    $asset = uploadPdf();

    $this->travel(manager()->staleAfter() + 1)->seconds();
    renderFlipbook(['src' => 'uploads::magazine.pdf']);

    expect(manager()->status($asset)['state'])->toBe(FlipbookManager::QUEUED);
    Queue::assertPushed(GenerateFlipbook::class, 1);
});

it('lets only the newest run publish when regenerated during a conversion', function () {
    requirePoppler();
    Queue::fake();
    $asset = uploadPdf();
    manager()->dispatch($asset, force: true);
    [$first, $second] = Queue::pushed(GenerateFlipbook::class)->all();

    $first->handle(manager());
    $first->failed(new RuntimeException('late'));

    expect(manager()->status($asset))->toMatchArray(['state' => FlipbookManager::QUEUED, 'run' => $second->run])
        ->and(Storage::disk('public')->directories(manager()->dir($asset)))->toBe([]);

    $second->handle(manager());

    expect(manager()->status($asset))->toMatchArray(['state' => FlipbookManager::READY, 'active' => $second->run]);
});

it('stops a run that was superseded while converting', function () {
    requirePoppler();
    Queue::fake();
    $asset = uploadPdf();
    $outdated = Queue::pushed(GenerateFlipbook::class)->first();

    // Regenerate is clicked while the first page is being converted.
    $manager = new class extends FlipbookManager
    {
        public ?Closure $onProgress = null;

        public int $pages = 0;

        public function writeStatus(Statamic\Assets\Asset|string $asset, array|Closure $changes, ?string $run = null): bool
        {
            if (is_array($changes) && isset($changes['total'])) {
                $this->pages++;
                if ($this->onProgress) {
                    ($this->onProgress)();
                    $this->onProgress = null;
                }
            }

            return parent::writeStatus($asset, $changes, $run);
        }
    };
    $manager->onProgress = fn () => manager()->dispatch($asset, force: true);

    $outdated->handle($manager);

    expect($manager->pages)->toBe(1)
        ->and(manager()->status($asset))->toMatchArray(['state' => FlipbookManager::QUEUED, 'run' => Queue::pushed(GenerateFlipbook::class)->last()->run])
        ->and(Storage::disk('public')->directories(manager()->dir($asset)))->toBe([]);
});

it('keeps a published edition when its run is reported as failed afterwards', function () {
    requirePoppler();
    $asset = uploadPdf();
    $status = manager()->status($asset);

    (new GenerateFlipbook($asset->id(), $status['version'], $status['run']))->failed(new RuntimeException('late'));

    expect(manager()->status($asset)['state'])->toBe(FlipbookManager::READY)
        ->and(manager()->published($asset))->not->toBeNull();
});

it('raises the time limit for conversions on the sync queue', function () {
    set_time_limit(30);

    try {
        uploadPdf();

        expect(ini_get('max_execution_time'))->toBe('900');
    } finally {
        set_time_limit(0);
    }
});

it('still renders the page when the queue is down', function () {
    config([
        'flipbook.queue_connection' => 'flipbooks',
        'queue.connections.flipbooks' => ['driver' => 'database', 'table' => 'missing_jobs', 'queue' => 'default'],
    ]);

    expect(fn () => uploadPdf())->toThrow(Exception::class);
    $asset = Statamic\Facades\Asset::find('uploads::magazine.pdf');

    expect(manager()->status($asset))->toMatchArray(['state' => FlipbookManager::FAILED, 'error' => 'The conversion could not be queued.'])
        ->and(manager()->isCurrent($asset))->toBeFalse()
        ->and(renderFlipbook(['src' => $asset->id()]))->toContain('mt-flipbook--placeholder');
});

it('reports only unexpected conversion errors', function () {
    $reported = [];
    app(ExceptionHandler::class)->reportable(function (Throwable $e) use (&$reported): void {
        $reported[] = $e->getMessage();
    });

    config(['flipbook.max_pages' => 1]);
    $asset = uploadPdf();

    expect(manager()->status($asset)['state'])->toBe(FlipbookManager::FAILED)
        ->and($reported)->toBe([]);

    Queue::fake();
    manager()->dispatch($asset, force: true);
    Queue::pushed(GenerateFlipbook::class)->sole()->handle(new class extends FlipbookManager
    {
        public function options(): Options
        {
            throw new RuntimeException('Broken configuration');
        }
    });

    expect($reported)->toBe(['Broken configuration'])
        ->and(manager()->status($asset)['error'])->toBe('The conversion failed unexpectedly. Details are in the application log.');
});

it('does not start conversions from the frontend on the sync queue', function () {
    Queue::fake();
    $asset = uploadPdf();
    Storage::disk('public')->deleteDirectory(manager()->dir($asset));

    renderFlipbook(['src' => 'uploads::magazine.pdf']);

    Queue::assertPushed(GenerateFlipbook::class, 1);
});

it('never lets an outdated run replace a newer edition', function () {
    requirePoppler();
    $asset = uploadPdf();
    $active = manager()->status($asset)['active'];

    // A run for an older version of the file finishes after the current one.
    (new GenerateFlipbook($asset->id(), 'outdated00', 'outdatedrun0'))->handle(manager());

    expect(manager()->status($asset)['active'])->toBe($active)
        ->and(Storage::disk('public')->directories(manager()->dir($asset)))->toBe([manager()->dir($asset).'/'.$active]);
});

it('lists the flipbooks with their state in the utility', function () {
    Queue::fake();
    $current = uploadPdf('magazine.pdf');
    manager()->writeStatus($current, ['state' => FlipbookManager::READY, 'pages' => 3]);
    $changed = uploadPdf('catalogue.pdf');
    manager()->writeStatus($changed, ['state' => FlipbookManager::READY, 'version' => 'changed000']);
    uploadFile('notes.txt', 'Not a PDF');

    $flipbooks = collect(app(UtilityController::class)->data()['flipbooks'])->keyBy('name');

    expect($flipbooks->keys()->sort()->values()->all())->toBe(['catalogue.pdf', 'magazine.pdf'])
        ->and($flipbooks['magazine.pdf'])->toMatchArray(['state' => 'ready', 'pages' => 3])
        ->and($flipbooks['catalogue.pdf']['state'])->toBe('outdated');

    $this->actingAs(superUser())
        ->get(cp_route('utilities.flipbooks'))
        ->assertOk()
        ->assertSee('catalogue.pdf');
});

it('shows interrupted conversions in the utility', function () {
    Queue::fake();
    $asset = uploadPdf();
    manager()->writeStatus($asset, ['state' => FlipbookManager::PROCESSING]);
    $this->travel(manager()->staleAfter() + 1)->seconds();

    expect(app(UtilityController::class)->data()['flipbooks']->first()['state'])->toBe('interrupted');

    $this->actingAs(superUser())
        ->get(cp_route('utilities.flipbooks'))
        ->assertOk()
        ->assertSee(__('flipbook::messages.interrupted'))
        ->assertSee(__('flipbook::messages.update_manually'));
});

it('registers the utility with an icon on every Statamic version', function () {
    expect(Statamic\Facades\Utility::find('flipbooks')?->icon())->toStartWith('<svg');
});

it('regenerates a flipbook from the utility', function () {
    Queue::fake();
    $asset = uploadPdf();
    $user = superUser();

    $this->actingAs($user)
        ->post(cp_route('utilities.flipbooks.regenerate'), ['asset' => $asset->id()])
        ->assertRedirect()
        ->assertSessionHas('success');

    Queue::assertPushed(GenerateFlipbook::class, 2);

    $this->actingAs($user)
        ->post(cp_route('utilities.flipbooks.regenerate'), ['asset' => 'uploads::missing.pdf'])
        ->assertNotFound();
});

it('republishes the viewer assets when composer runs statamic:install', function () {
    $command = new class
    {
        /** @var list<array{string, array<string, mixed>}> */
        public array $calls = [];

        /** @param  array<string, mixed>  $arguments */
        public function call(string $name, array $arguments = []): int
        {
            $this->calls[] = [$name, $arguments];

            return 0;
        }
    };

    Statamic\Statamic::runAfterInstalledCallbacks($command);

    expect($command->calls)->toContain(['vendor:publish', ['--tag' => 'flipbook-assets', '--force' => true]]);
});
