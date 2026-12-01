<?php

declare(strict_types=1);

namespace Mindtwo\Flipbook\Statamic\Tags;

use Mindtwo\Flipbook\Html;
use Mindtwo\Flipbook\Statamic\FlipbookManager;
use Statamic\Assets\Asset;
use Statamic\Facades\Asset as AssetFacade;
use Statamic\Facades\Site;
use Statamic\Fields\Value;
use Statamic\Tags\Tags;

/**
 * {{ flipbook :src="pdf" }}
 * {{ flipbook :src="pdf" title="Magazine 02/26" :download="false" class="my-12" }}
 * {{ flipbook src="assets::downloads/catalogue.pdf" }}
 */
class Flipbook extends Tags
{
    /** @var string */
    protected static $handle = 'flipbook';

    public function __construct(private FlipbookManager $manager) {}

    public function index(): string
    {
        $asset = $this->resolveAsset($this->params->get('src') ?? $this->params->get('pdf') ?? $this->params->get('asset'));

        if (! $asset || ! $this->manager->isPdf($asset)) {
            return '';
        }

        // Self-healing: never converted (e.g. the PDF existed before the addon), status lost or a
        // conversion abandoned. A file replaced on disk keeps its cached meta, so it is noticed only
        // after `php please assets:meta`. Only with a real queue: on "sync" it would run inside this
        // visitor's request; uploads in the CP still convert there. A queue that is down is
        // reported, the visitor still gets the page.
        $status = $this->manager->status($asset);
        if ($this->manager->handles($asset) && $this->manager->runsInBackground() && ! $this->manager->isCurrent($asset, $status)) {
            rescue(fn () => $this->manager->dispatch($asset));
            $status = $this->manager->status($asset);
        }

        $lang = (string) (Site::current()->locale() ?: app()->getLocale());
        $published = $this->manager->published($asset, $status);
        $state = $status['state'] ?? null;
        // The manifest keeps the title of conversion time; title edits do not convert again.
        $title = (string) ($this->params->get('title') ?: $asset->get('title') ?: ($published['manifest']->title ?? null) ?: $asset->filename());
        $download = $this->params->bool('download', true);
        $common = [
            'id' => 'flipbook-'.$this->manager->key($asset),
            'class' => (string) $this->params->get('class', ''),
            'title' => $title,
            'pdf_url' => $download ? (string) $asset->url() : null,
            'pdf_size' => Html::fileSize((int) $asset->size(), $lang),
            'lang' => $lang,
        ];

        if (! $published) {
            // Keeps Statamic's static cache (Statamic 6) from storing the placeholder for good.
            request()->attributes->set('statamic.static_caching.uncacheable', true);
        }

        $html = $published
            ? Html::viewer($published['manifest'], $published['url'], $common + ['hash_key' => $this->params->get('hash_key')])
            : Html::placeholder($common + ['processing' => in_array($state, [FlipbookManager::QUEUED, FlipbookManager::PROCESSING], true)]);

        return $this->assetTags().$html;
    }

    /** Stylesheet and script once per request (request-scoped, safe for Octane and queues). */
    private function assetTags(): string
    {
        $request = request();

        if ($request->attributes->get('mt_flipbook_assets') === true) {
            return '';
        }

        $request->attributes->set('mt_flipbook_assets', true);
        $dir = public_path('vendor/flipbook');
        $version = substr(md5((string) @filemtime($dir.'/flipbook.js').(string) @filemtime($dir.'/flipbook.css')), 0, 10);

        return Html::assets(asset('vendor/flipbook'), $version);
    }

    private function resolveAsset(mixed $value): ?Asset
    {
        if ($value instanceof Value) {
            $value = $value->value();
        }

        // Asset fields return a query builder or a collection, depending on the Statamic version.
        if (is_array($value)) {
            $value = $value[array_key_first($value)] ?? null;
        } elseif (is_object($value) && ! $value instanceof Asset && method_exists($value, 'first')) {
            $value = $value->first();
        }

        if ($value instanceof Asset) {
            return $value;
        }

        if (is_string($value) && $value !== '') {
            $found = AssetFacade::find($value) ?? AssetFacade::findByUrl($value);

            return $found instanceof Asset ? $found : null;
        }

        return null;
    }
}
