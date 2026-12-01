<?php

declare(strict_types=1);

namespace Mindtwo\Flipbook\Statamic;

use Mindtwo\Flipbook\Assets;
use Mindtwo\Flipbook\Statamic\Events\FlipbookPublished;
use Mindtwo\Flipbook\Statamic\Http\Controllers\UtilityController;
use Mindtwo\Flipbook\Statamic\Listeners\HandleAssetEvents;
use Mindtwo\Flipbook\Statamic\Listeners\InvalidateStaticCache;
use Mindtwo\Flipbook\Statamic\Tags\Flipbook;
use Statamic\Events\AssetDeleted;
use Statamic\Events\AssetReuploaded;
use Statamic\Events\AssetSaved;
use Statamic\Events\AssetUploaded;
use Statamic\Facades\Utility;
use Statamic\Providers\AddonServiceProvider;
use Statamic\Statamic;

class ServiceProvider extends AddonServiceProvider
{
    /** An open book; Statamic 5 and 6 ship different icon sets, so it is inline. */
    private const ICON = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M12 6.5C10 5 7.5 4.5 3.5 4.5v14c4 0 6.5.5 8.5 2 2-1.5 4.5-2 8.5-2v-14c-4 0-6.5.5-8.5 2Z"/><path d="M12 6.5v14"/></svg>';

    /** Registered under "flipbook" below instead of the addon slug. */
    protected $config = false;

    protected $translations = false;

    protected $viewNamespace = 'flipbook';

    protected $fieldsetNamespace = 'flipbook';

    protected $tags = [
        Flipbook::class,
    ];

    protected $listen = [
        AssetUploaded::class => [HandleAssetEvents::class],
        AssetReuploaded::class => [HandleAssetEvents::class],
        AssetSaved::class => [HandleAssetEvents::class],
        AssetDeleted::class => [HandleAssetEvents::class],
        FlipbookPublished::class => [InvalidateStaticCache::class],
    ];

    public function register(): void
    {
        parent::register();

        $this->mergeConfigFrom(__DIR__.'/../config/flipbook.php', 'flipbook');
        $this->app->singleton(FlipbookManager::class);
    }

    public function bootAddon(): void
    {
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'flipbook');
        $this->loadJsonTranslationsFrom(__DIR__.'/../lang');

        $this->publishes([__DIR__.'/../config/flipbook.php' => config_path('flipbook.php')], 'flipbook-config');
        $this->publishes([Assets::directory() => public_path('vendor/flipbook')], 'flipbook-assets');

        // Statamic sites run statamic:install after every composer install and update, so the
        // viewer assets always match the installed version of the core.
        Statamic::afterInstalled(function ($command): void {
            $command->call('vendor:publish', ['--tag' => 'flipbook-assets', '--force' => true]);
        });

        Utility::extend(function (): void {
            Utility::register('flipbooks')
                ->title(__('flipbook::messages.title'))
                ->navTitle(__('flipbook::messages.title'))
                ->icon(self::ICON)
                ->description(__('flipbook::messages.description'))
                ->view('flipbook::utility', fn ($request) => app(UtilityController::class)->data())
                ->routes(function ($router): void {
                    $router->post('regenerate', [UtilityController::class, 'regenerate'])->name('regenerate');
                });
        });
    }
}
