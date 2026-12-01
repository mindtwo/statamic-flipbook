# mindtwo/statamic-flipbook

[![Tests](https://github.com/mindtwo/statamic-flipbook/actions/workflows/tests.yml/badge.svg)](https://github.com/mindtwo/statamic-flipbook/actions/workflows/tests.yml)
[![PHPStan Level 8](https://img.shields.io/badge/PHPStan-level%208-brightgreen)](phpstan.neon.dist)
[![Statamic 5 and 6](https://img.shields.io/badge/statamic-5%20%7C%206-ff269e)](composer.json)
[![License: MIT](https://img.shields.io/badge/license-MIT-lightgrey)](LICENSE.md)

Statamic addon that turns uploaded PDFs into self-hosted page-flip flipbooks — a replacement for
Yumpu or Issuu without ads, third-party trackers or a foreign domain. Built on
[`mindtwo/base-flipbook`](https://github.com/mindtwo/base-flipbook).

- **No code for editors** — add the *Flipbook* set, upload a PDF, save. The conversion runs in
  the background.
- **New editions without downtime** — *Reupload* the PDF in the asset browser: URL and references
  stay the same, visitors see the previous edition until the new one is complete. *Replace* or
  selecting another PDF points the content at a different file, which shows a placeholder with
  the PDF link until its own conversion is done.
- **CP utility** — **Utilities → Flipbooks** shows status, progress, errors and whether a PDF is
  tagged, and restarts a conversion.
- **Accessible viewer** — keyboard control, live announcements, server-side text version (also for
  search engines), optional PDF download, `prefers-reduced-motion`.
- **Neutral design** adapted through CSS custom properties; light and dark variant.
- English and German interface.

## Installation

Requirements: Statamic 5 or 6, PHP 8.2+ with GD, poppler-utils on the server
(`sudo apt install poppler-utils`, macOS: `brew install poppler`).

The packages are private and installed through mindtwo's Private Packagist. Add the repository
once (per project or with `--global`) and keep the credentials for `repo.packagist.com` in the
Composer auth (`~/.composer/auth.json`, or `COMPOSER_AUTH` on servers and in CI):

```bash
composer config repositories.mindtwo composer https://repo.packagist.com/mindtwo/
composer require mindtwo/statamic-flipbook
php artisan storage:link
```

Until 1.0.0 is tagged, require the development versions instead:
`composer require mindtwo/statamic-flipbook:@dev mindtwo/base-flipbook:@dev`.

The viewer assets are published to `public/vendor/flipbook` whenever Composer runs
`php artisan statamic:install` (`post-autoload-dump` of every Statamic site), so they stay in sync
with each update. Without that script, run
`php artisan vendor:publish --tag=flipbook-assets --force` after every update.

To change defaults (asset containers, image widths, page limit, queue), publish the config:

```bash
php artisan vendor:publish --tag=flipbook-config
```

### Queue

A conversion takes about 1–2 seconds per page. With `QUEUE_CONNECTION=sync` (local development)
the upload in the CP waits for it: the addon raises PHP's `max_execution_time` to `timeout` for the
conversion, but a proxy timeout (e.g. nginx `fastcgi_read_timeout`) can still cut off the request
for long PDFs. The frontend never starts a conversion on `sync`. Run a worker in production (Forge:
daemon):

```bash
php artisan queue:work --timeout=900
```

The job's time limit is `timeout` from the flipbook config (900 seconds); it overrides the
worker's `--timeout`. Laravel retries a job once `retry_after` of its connection has passed, so
`retry_after` must be a few seconds longer than `timeout`. The default is 90 seconds, so raise it
for the connection the conversions run on, e.g. a connection of its own in `config/queue.php`:

```php
'flipbooks' => [
    'driver' => 'database', // or redis
    'queue' => 'flipbooks',
    'retry_after' => 960,
],
```

```dotenv
FLIPBOOK_QUEUE_CONNECTION=flipbooks
FLIPBOOK_QUEUE=flipbooks
```

```bash
php artisan queue:work flipbooks --queue=flipbooks --timeout=900
```

A conversion that was killed is marked as failed and its temporary files are removed. One that
reports no progress for longer than `timeout` counts as abandoned and is started again the next
time the flipbook is shown. A queued conversion waits for the worker however long that takes; if
the queue was cleared, use *Regenerate* in the utility. Every upload and every *Regenerate* starts
a run of its own, an older run that is still converting stops and never replaces the newer
edition.

## Usage

Import the fieldset into a Bard or Replicator set:

```yaml
sets:
  main:
    display: Content
    sets:
      flipbook:
        display: Flipbook
        fields:
          -
            import: 'flipbook::flipbook'
```

and render the set:

```antlers
{{ if type == "flipbook" }}
  {{ flipbook :src="pdf" :title="title" :download="show_download" }}
{{ /if }}
```

The tag also works on its own:

```antlers
{{ flipbook :src="my_pdf_field" class="my-12" }}
{{ flipbook src="assets::downloads/catalogue.pdf" :download="false" }}
```

| Parameter | |
|---|---|
| `src` | asset, assets field, asset ID or URL |
| `title` | shown above the flipbook (default: asset title or file name) |
| `download` | offer the PDF download (default `true`, recommended for accessibility) |
| `class` | additional classes, e.g. `mt-flipbook--dark` |
| `hash_key` | deep link prefix when a page has several flipbooks (default `seite` → `#seite-12`) |

Styling: override the `--mt-flipbook-*` custom properties, see
[base-flipbook](https://github.com/mindtwo/base-flipbook#styling).

## Caching

Every build has its own URL, and the tag writes it into the page. A new build goes live once it is
complete; the previous one is kept until the next edition replaces it, so cached pages and open
browser tabs keep working in between.

- **Static caching**: when a build goes live, the addon applies the invalidation rules of the
  asset's container, as Statamic does when an asset is saved. Add rules for the pages that show
  flipbooks (or use `'rules' => 'all'`), otherwise such pages keep the previous edition until
  they are invalidated otherwise. On Statamic 6, pages showing the placeholder are not cached.

  ```php
  // config/statamic/static_caching.php
  'invalidation' => [
      'rules' => [
          'assets' => [
              'assets' => ['urls' => ['/magazine', '/downloads/*']], // container handle
          ],
      ],
  ],
  ```

- **Other caches** (`{{ cache }}`, CDN): listen to
  `Mindtwo\Flipbook\Statamic\Events\FlipbookPublished` (`$event->asset`) and purge there, or
  render the tag inside `{{ nocache }}`.

## Notes

- Generated pages live on the `public` disk under `flipbooks/{key}/{build}/`. Every conversion
  writes a new build; the active one is switched afterwards, the previous one is kept and older
  builds are deleted. Deleting the PDF deletes its flipbook; moving or renaming it converts it
  again under the new path.
- PDFs that existed before the addon was installed are converted the first time a page shows
  them (on `sync`: *Regenerate* in the utility). A PDF replaced on the server outside Statamic
  (deployment, FTP) keeps its cached metadata: run `php please assets:meta` afterwards, which
  saves the assets and converts changed PDFs.
- The text version is extracted automatically and depends on the PDF. Export PDFs as **PDF/UA**
  for full accessibility; the utility flags untagged files.
- The PDF itself stays a regular public asset. Disabling the download only hides the link.

## Development

```bash
composer install
composer check   # pint --test, phpstan (level 8), pest
```

Check out [`base-flipbook`](https://github.com/mindtwo/base-flipbook) next to this repository; the
core resolves through the path repository `../base-flipbook`. CI checks it out the same way (branch
of the same name if it exists, otherwise `main`); while the repositories are private this needs
the organisation secret `MINDTWO_PACKAGES_TOKEN` with read access to `mindtwo/base-flipbook`. Feature tests convert a sample PDF and are skipped
without poppler-utils.

## License

MIT, see [LICENSE.md](LICENSE.md).
