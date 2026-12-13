# Changelog

## 0.2.0 — 2026-12-13

- Laravel 13 and Livewire 4 are supported; Laravel 12 and Livewire 3.5+ still work. kalnoy/nestedset 7 on
  Laravel 13. The test suite runs on PHP 8.3–8.5 against both Laravel versions.
- `story-studio:native <story> <dir> [--runtime=<dir>]`: export a published edition (and optionally the
  shared reader runtime) for reading offline in a native app.
- CI on GitHub: PHPUnit and the reader geometry test.

## 0.1.0 — 2026-10-12

First public-ready cut of the package: Reader (seven views, interactions behind a flag, reader bookmarks,
notes and settings), Studio editor, CBZ/ZIP and `.story.zip` import/export, public snapshots between hosts,
translations and music attachments, bare-host conformance suite.
