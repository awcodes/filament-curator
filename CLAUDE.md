# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Commands

```bash
# Code style
composer lint           # Run Laravel Pint (fix in place)
composer test:lint      # Dry-run style check

# Refactoring
composer refactor       # Run Rector
composer test:refactor  # Dry-run Rector check

# Static analysis
composer test:types     # Run PHPStan (level 5, larastan)

# Testing
composer test:unit      # Run Pest unit tests
composer test           # Run all checks (refactor, lint, types, unit)

# Run a single test file or method
vendor/bin/pest tests/src/Unit/Models/MediaTest.php
vendor/bin/pest --filter="test name or pattern"

# Frontend assets
npm run dev             # Dev build
npm run build           # Production build
```

## Architecture

This is a **Filament plugin** — a Laravel Composer package, not a standalone app.

**Branches.** `6.x` is the next major, in development: PHP `^8.4`, Laravel `^13.0`, Filament `^5.0` only. `5.x` is the default branch and the current release line, serving Filament 4 and 5 on Laravel 12 and 13. The two are maintained side by side with no merging between them. A fix that applies to both lands on `5.x` first and is cherry-picked forward. `4.x` and `3.x` are legacy lines. Pull requests for v6 work target `6.x`.

The entry points are:

- **`CuratorPlugin`** — registered with Filament panels via `CuratorPlugin::make()`. Holds the media resource's panel settings (labels, navigation, the curations and file swap tabs). It doesn't forward anything to the facades, and only the resource and its pages read it.
- **`CuratorServiceProvider`** — registers the managers behind the facades (as singletons), routes, config, views, Blade and Livewire components. It registers no migrations: `curator:install` copies the migration stub into the app.
- **Three facades:** `Curator` (CuratorManager), `Glide` (GlideManager), `Curation` (CurationManager) — these hold global runtime configuration and are the primary programmatic API. `CuratorPicker` falls back to the `Curator` facade for upload settings it doesn't set itself.

### Key `src/` layout

| Path | Purpose |
|---|---|
| `Models/Media.php` | Eloquent model; appends `url`, `full_path`, `thumbnail_url`, `medium_url`, `large_url` and `pretty_name` |
| `CuratorPlugin.php` | Plugin class; panel settings for the media resource |
| `Config/` | Manager classes (CuratorManager, GlideManager, CurationManager) |
| `Resources/` | Filament MediaResource (list, create, edit pages + form/table definitions) |
| `Components/Forms/` | `CuratorPicker` (form field), `Uploader`, `CuratorEditor` |
| `Components/Modals/` | `CuratorPanel` (Livewire component — the main media picker modal) |
| `Components/Tables/` | `CuratorColumn` |
| `Concerns/` | Traits: `CanUploadFiles`, `CanGeneratePaths`, etc. |
| `PathGenerators/` | Strategy pattern for storage paths (Default, Date, User) |
| `Glide/` | Glide image server integration (builder + response factory) |
| `Http/Controllers/` | `MediaController` — serves Glide-transformed images |
| `View/Components/` | Blade components: `Glider`, `Curation` |
| `helpers.php` | Global helper functions |

### Data flow for image serving

Uploaded files are stored via Laravel's filesystem (`disk` + `directory` columns on `Media`). Image transformations are served on-the-fly through `GlideManager` using the League Glide library, secured with a signed token. The `Media` model's computed URL appends (`thumbnail_url`, `medium_url`, `large_url`, `url`) call through the Glide facade.

### Testing

Tests use **Pest 5.x** (PHPUnit 13) and live in `tests/src/Unit/` and `tests/src/Feature/`. All tests extend `Awcodes\Curator\Tests\TestCase` which boots Orchestra Testbench with an in-memory SQLite database.

### CI

CI runs on the shared baseline in [`awcodes/.github`](https://github.com/awcodes/.github), called from `ci.yml`. Each branch's `ci.yml` triggers only for that branch, and 6.x's matrix covers PHP 8.4 and 8.5 on Laravel 13, plus a prefer-lowest row. It reports four checks — `Tests`, `Lint`, `Static Analysis`, `Reformat` — mirroring `composer test`, so run that locally before pushing.

A fifth check, `Assets`, is a local job in `ci.yml` rather than part of the shared baseline. `resources/dist` is committed and shipped, so it rebuilds with `npm ci && npm run build` and fails if the result differs from what's committed — run `npm run build` and commit the output whenever you touch `resources/js`. (Don't confuse this with the shared workflow's `run-build` input, which builds assets for test suites that need them and checks nothing; Curator leaves it `false`.)

Every action is pinned to a **full commit SHA** with a `# vX.Y.Z` comment, including the `awcodes/.github` caller. Dependabot advances the SHA and the comment together, so a shared CI change reaches this repo only as a Dependabot PR that has to pass CI.
