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
- **New editions without downtime** — *Replace* / *Reupload* in the asset browser (URL and
  references stay the same) or select another PDF. Visitors see the previous edition until the
  new one is complete.
- **CP utility** — **Utilities → Flipbooks** shows status, progress, errors and whether a PDF is
  tagged, and restarts a conversion.
- **Accessible viewer** — keyboard control, live announcements, server-side text version (also for
  search engines), optional PDF download, `prefers-reduced-motion`.
- **Neutral design** adapted through CSS custom properties; light and dark variant.
- English and German interface.

## Installation

Requirements: Statamic 5 or 6, PHP 8.2+ with GD, poppler-utils on the server
(`sudo apt install poppler-utils`, macOS: `brew install poppler`).

While the repositories are private, add them to the project's `composer.json` first
(the developer's SSH key or a GitHub token needs read access):

```json
"repositories": [
    { "type": "vcs", "url": "git@github.com:mindtwo/base-flipbook.git" },
    { "type": "vcs", "url": "git@github.com:mindtwo/statamic-flipbook.git" }
]
```

```bash
composer require mindtwo/statamic-flipbook
php artisan vendor:publish --tag=flipbook-assets --force
php artisan storage:link
```

Republish the assets after every update, e.g. in the deploy script. To change defaults (asset
containers, image widths, page limit, queue), publish the config:

```bash
php artisan vendor:publish --tag=flipbook-config
```

### Queue

A conversion takes about 1–2 seconds per page. With `QUEUE_CONNECTION=sync` the upload in the CP
waits for it, and the frontend never starts a conversion. Run a worker in production (Forge: daemon):

```bash
php artisan queue:work --timeout=900
```

Laravel retries a job once `retry_after` of its connection has passed, and it must be a few
seconds longer than `--timeout`. The default is 90 seconds, so raise it for the connection the
conversions run on, e.g. a connection of its own in `config/queue.php`:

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

A conversion that was killed is marked as failed. One that reports no progress for longer than
`timeout` counts as abandoned and is started again the next time the flipbook is shown.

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

## Notes

- Generated pages live on the `public` disk under `flipbooks/{key}/{build}/`. Every conversion
  writes a new build; the active one is switched afterwards and older builds are deleted. Deleting
  the PDF deletes its flipbook.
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
of the same name if it exists, otherwise `main`); while the repository is private this needs the
secret `MINDTWO_PACKAGES_TOKEN` with read access. Feature tests convert a sample PDF and are
skipped without poppler-utils.

## License

MIT, see [LICENSE.md](LICENSE.md).
