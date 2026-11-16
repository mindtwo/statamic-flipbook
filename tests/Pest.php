<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Mindtwo\Flipbook\Statamic\Tests\TestCase;
use Statamic\Contracts\Assets\Asset;
use Statamic\Facades\Asset as AssetFacade;

uses(TestCase::class)->in('Feature');

function uploadPdf(string $path = 'magazine.pdf', ?string $source = null): Asset
{
    $tmp = tempnam(sys_get_temp_dir(), 'pdf').'.pdf';
    copy($source ?? __DIR__.'/__fixtures__/sample.pdf', $tmp);

    $asset = AssetFacade::make()->container('uploads')->path($path);
    $asset->upload(new UploadedFile($tmp, basename($path), 'application/pdf', null, true));

    return AssetFacade::find('uploads::'.$path);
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
