# Changelog

All notable changes to `mindtwo/statamic-flipbook` will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## 1.0.0 - unreleased

### Added

- Uploading, replacing (*Reupload*, *Replace*) or changing a PDF asset queues a conversion; deleting it removes the generated pages. Metadata changes do not trigger a conversion.
- Builds are versioned: the previous edition stays online until the new conversion is complete, older builds are removed afterwards.
- Tag `{{ flipbook }}` with `src`, `title`, `download`, `class` and `hash_key`; server-side text version, placeholder with PDF link while converting, assets once per request, self-healing when a file changed without an event.
- Fieldset `flipbook::flipbook` (PDF, title, download toggle) to import into Bard or Replicator sets.
- CP utility **Utilities → Flipbooks**: status, progress, errors, hint for untagged PDFs, regenerate.
- English and German interface.
