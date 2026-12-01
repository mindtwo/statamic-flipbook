<?php

declare(strict_types=1);

namespace Mindtwo\Flipbook\Statamic\Tests;

use Illuminate\Support\Facades\Storage;
use Mindtwo\Flipbook\Statamic\ServiceProvider;
use Statamic\Facades\AssetContainer;
use Statamic\Testing\AddonTestCase;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;

abstract class TestCase extends AddonTestCase
{
    use PreventsSavingStacheItemsToDisk;

    protected string $addonServiceProvider = ServiceProvider::class;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('uploads', ['url' => '/uploads']);
        Storage::fake('public');
        AssetContainer::make('uploads')->disk('uploads')->title('Uploads')->save();
    }

    protected function getEnvironmentSetUp($app): void
    {
        parent::getEnvironmentSetUp($app);

        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('k', 32)));
        $app['config']->set('statamic.editions.pro', true);
        $app['config']->set('flipbook.widths', [200, 400]);
        $app['config']->set('queue.default', 'sync');
    }
}
