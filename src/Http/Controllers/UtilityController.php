<?php

declare(strict_types=1);

namespace Mindtwo\Flipbook\Statamic\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Mindtwo\Flipbook\Poppler;
use Mindtwo\Flipbook\Statamic\FlipbookManager;
use Statamic\Assets\Asset;
use Statamic\Facades\Asset as AssetFacade;
use Statamic\Http\Controllers\CP\CpController;

/** CP utility "Flipbooks": overview and regeneration. */
class UtilityController extends CpController
{
    /**
     * @return array<string, mixed>
     */
    public function data(): array
    {
        $manager = app(FlipbookManager::class);

        return [
            'flipbooks' => $manager->allPdfs()->map(function (Asset $asset) use ($manager): array {
                $status = $manager->status($asset);
                $state = $status['state'] ?? null;

                // A run without progress for longer than the timeout is dead; a changed file is
                // only converted again by the frontend (with a worker) or with Regenerate.
                if ($manager->isStale($status)) {
                    $state = 'interrupted';
                } elseif ($state === FlipbookManager::READY && ! $manager->isCurrent($asset, $status)) {
                    $state = 'outdated';
                }

                return [
                    'id' => $asset->id(),
                    'name' => $asset->basename(),
                    'container' => $asset->container()->title(),
                    'edit_url' => $asset->editUrl(),
                    'state' => $state,
                    'progress' => $status['progress'] ?? 0,
                    'total' => $status['total'] ?? null,
                    'pages' => $status['pages'] ?? null,
                    'tagged' => $status['tagged'] ?? null,
                    'error' => $status['error'] ?? null,
                ];
            }),
            'background' => $manager->runsInBackground(),
            'action' => cp_route('utilities.flipbooks.regenerate'),
            'tools_ok' => (new Poppler($manager->options()))->available(),
        ];
    }

    public function regenerate(Request $request): RedirectResponse
    {
        $asset = AssetFacade::find((string) $request->input('asset'));
        if (! $asset instanceof Asset) {
            abort(404);
        }

        app(FlipbookManager::class)->dispatch($asset, force: true);

        return back()->with('success', __('flipbook::messages.started', ['file' => $asset->basename()]));
    }
}
