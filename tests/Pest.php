<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Mindtwo\Flipbook\Statamic\Tests\TestCase;
use Statamic\Contracts\Assets\Asset;
use Statamic\Contracts\Auth\User;
use Statamic\Facades\Asset as AssetFacade;
use Statamic\Facades\User as UserFacade;

uses(TestCase::class)->in('Feature');

function uploadPdf(string $path = 'magazine.pdf', ?string $source = null): Asset
{
    return uploadFile($path, (string) file_get_contents($source ?? __DIR__.'/__fixtures__/sample.pdf'));
}

function uploadFile(string $path, string $contents): Asset
{
    $tmp = tempnam(sys_get_temp_dir(), 'upload').'.'.pathinfo($path, PATHINFO_EXTENSION);
    file_put_contents($tmp, $contents);

    $asset = AssetFacade::make()->container('uploads')->path($path);
    $asset->upload(new UploadedFile($tmp, basename($path), null, null, true));

    return AssetFacade::find('uploads::'.$path);
}

function superUser(): User
{
    $user = UserFacade::make()->email('editor@example.com')->makeSuper();
    $user->save();

    return $user;
}

/**
 * Renders the {{ flipbook }} tag with the given parameters.
 *
 * @param  array<string, mixed>  $params
 */
function renderFlipbook(array $params): string
{
    return (string) app(Statamic\Tags\Loader::class)->load('flipbook', [
        'parser' => null,
        'params' => $params,
        'content' => '',
        'context' => [],
        'tag' => 'flipbook',
        'tag_method' => 'index',
    ])->index();
}
