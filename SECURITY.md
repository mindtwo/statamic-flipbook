# Security Policy

## Reporting a vulnerability

Please report security issues by email to **info@mindtwo.de** — do not open a
public issue. We will confirm receipt, investigate, and coordinate a fix and
disclosure timeline with you.

## Design notes

- Conversion runs in a queued job through `mindtwo/base-flipbook`, which calls
  poppler-utils without a shell. Each run writes into its own build directory; on failure
  it is removed and the published flipbook stays online.
- The regenerate route of the CP utility is a Statamic CP route (authenticated, CSRF
  protected) and only accepts existing asset IDs.
- The text version is HTML-escaped on the server; the viewer never inserts PDF text as HTML.
- Generated pages are public. Do not use the addon for documents that must stay private.
