# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.0.1] - 2026-12-01

### Fixed
- The part's file (`js/runtime/signal-meta.js`) is kept out of the platform's JavaScript bundles by the module's view configuration (`etc/view.xml`). The consent runtime holds the part already, so a page that loads the bundles downloaded it a second time.

## [1.0.0] - 2026-11-30

### Added
- The Meta pixel under consent in two modes: gated (blocking rules hold the snippet, the library and the pixel's calls back until the category is allowed) and load and adapt (the runtime loads the library ahead of the store's snippet and queues the consent before `init`).
- The pixel told the consent with its `consent` command (`grant` or `revoke`) on every change.
- Meta's first-party cookies in the consent catalogue of known trackers.
- A row in the consent setup wizard's Blocking step: a switch between holding the pixel back and loading it with the choice told to it, and a select for its category. The module's own switch only makes the row read-only.
- Admin wording in `en_US` and 25 more locales, machine-translated.
