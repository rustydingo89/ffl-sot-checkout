# Changelog

All notable changes to this project are documented here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project uses [Semantic Versioning](https://semver.org/).

## [0.1.1] - 2026-12-06

### Changed
- Prepared the plugin for a WordPress.org directory submission: WordPress-format `readme.txt` (Contributors placeholder, tags, Tested up to 7.1, short description under 150 characters), an External services section for the optional xAI Grok API and optional ATF/Census file imports (both off by default), and the plugin author set to Rusty Dingo Arms.
- Admin settings now link to the xAI, Department of Justice and Census terms and privacy pages. A suggested privacy-policy statement is added under Settings → Privacy.
- Importer and restriction service cleanups for WordPress coding standards (prepared SQL placeholders, hook signature).

## [0.1.0] - 2026-12-06

### Added
- Product compliance classes (14), FFL and NFA flags, capacity, per-rule exemptions, a category-level class fallback, catalog badges and a product-page notice.
- Transfer shipping: FFL items get their own package with *In-store pickup* and *Ship to dealer* rates. Fees are set per class and charged highest-once or per item. Shipping tax is applied.
- Conditional checkout fields for block checkout (WooCommerce additional checkout fields with conditional rules) and classic checkout.
- Dealer finder: ATF list import (WP-CLI and admin upload), Census ZCTA centroids, ZIP plus radius search with a rate-limited REST endpoint, transfer license types only, own license hidden, an SOT note for NFA carts, and manual entry.
- Home-state pickup policy. Out-of-state long-gun pickup is opt-in.
- Restriction engine with an editable rules table, JSON import and export, a labeled EXAMPLE table on a fake state, the `ffl_sot_restriction_rules` filter, cart and checkout blocking, a gateway-agnostic payment lock and an anonymous block log.
- Server-side validation for block checkout (two passes) and classic checkout.
- HPOS order box: dealer as entered and as matched, eZ Check link, SOT reminder, copy-on-file checkboxes, transfer status and a server-check stamp.
- Customer transfer notes on the thank-you page, in emails and on view-order. NFA pickup checklist. My Account *Transfer status* page.
- Optional Grok tools (own key, off by default): bulk flag suggestions with confidence and reasons, explanations of blocked carts and order checks, and checklist and FAQ drafts.
- Settings page, uninstall cleanup, HPOS and cart/checkout blocks compatibility declarations.
- PHPUnit suite (restriction matrix, fees, pickup, checkout rules, license and geo, Grok parser), PHPCS (WPCS) config, and a GitHub Actions workflow (`.github/workflows/ci.yml`).
- ATF fetcher script and refresh script, a local demo seed with fake data, screenshots and a demo GIF.

### Known limitations
- US only. Checkout messages from the pure core are English, and the WordPress layer translates the common ones.
- The dealer finder places dealers at their ZIP centroid, not their street address.
- No automated end-to-end tests in CI yet. The end-to-end scenarios were run by hand against a local install (see BUILT-WITH-GROK.md).
