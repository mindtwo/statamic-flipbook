# Changelog

All notable changes to `mindtwo/statamic-flipbook` will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## 1.0.0 - unreleased

### Added

- Uploading, reuploading or changing a PDF asset queues a conversion; deleting it removes the generated pages. Metadata changes do not trigger a conversion. *Reupload* publishes a new edition without downtime; *Replace* converts the replacement like any upload and keeps the original's flipbook unless the original is deleted. Moving or renaming a PDF converts it again and removes the pages of its old location.
- Builds are versioned: the previous edition stays online until the new conversion is complete and is kept for cached pages until the next edition replaces it, older builds are removed.
- Event `FlipbookPublished` once a build went live; the static cache is invalidated with the rules of the asset's container, and pages showing the placeholder are not cached (Statamic 6).
- Robust conversions: every dispatch starts a run of its own, an outdated run (file replaced, *Regenerate*) stops and never replaces a newer edition; a killed job is marked as failed and its temporary files and unfinished build are removed, a running conversion without progress for longer than `timeout` is started again, a queued one keeps waiting for the worker. The frontend only starts conversions on a real queue, never on `sync`, and still renders the page when the queue is down; on `sync` the conversion raises PHP's time limit to `timeout`. Expected conversion errors (page limit, unreadable PDF, poppler-utils missing) are shown in the utility, only unexpected ones are reported.
- Tag `{{ flipbook }}` with `src`, `title`, `download`, `class` and `hash_key`; server-side text version, placeholder with PDF link while converting, assets once per request, self-healing for PDFs that were never converted (e.g. uploaded before the addon was installed) and for abandoned conversions.
- Fieldset `flipbook::flipbook` (PDF, title, download toggle) to import into Bard or Replicator sets.
- CP utility **Utilities → Flipbooks**: status, progress, errors, hint for untagged PDFs, regenerate.
- Viewer assets are republished automatically whenever Composer runs `statamic:install`.
- English and German interface.
