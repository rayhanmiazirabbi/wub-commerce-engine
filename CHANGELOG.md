# Changelog

All notable changes to the WUB Commerce Engine plugin. Format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/); versions follow
[SemVer](https://semver.org/).

Each release tag `vX.Y.Z` needs a `## [X.Y.Z]` section here: its body becomes
the GitHub release notes and the "View details" changelog in WordPress.

## [Unreleased]

### Added
- Release pipeline: `bin/build-dist.mjs` packages the plugin zip (with
  production `vendor/`), update manifest and checksum; `release.yml` tests,
  smoke-installs and publishes it on version tags.
- CI: PHP lint, PHPCS, PHPStan and smoke scripts on PHP 8.2 and 8.4.
- GPL-2.0-or-later `LICENSE` file.
- Updates from GitHub releases in Dashboard → Updates via `wub/updater`
  (`Update URI` header, SHA-256 verified downloads; loaded only in wp-admin,
  cron and WP-CLI).

## [0.1.0] - 2026-12-14

### Added
- Switchable commerce modules for the WUB Shop theme: wishlist, compare,
  quick buy, recently viewed, back in stock, product info, product Q&A,
  reviews, swatches, configurator, promotions, cart extras, multistep
  checkout, checkout editor and checkout experiments, instant search with
  external search adapters, diagnostics, and a store app with web push.
