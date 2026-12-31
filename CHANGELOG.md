# Changelog

All notable changes to this project are documented here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project uses [Semantic Versioning](https://semver.org/).

## [Unreleased]

## [0.3.1] - 2026-12-31

### Fixed
- Setup wizard no longer redirects or exits under WP-CLI or after headers were sent, so CLI runs save quietly.

### Added
- Notice in the setup wizard and on the settings page listing the checkout fields the plugin adds (State of residence, eligibility checkbox, NFA acknowledgement), so stores can turn off duplicates.
- Settings to turn each of those three fields off individually (on by default), and the `ffl_sot_checkout_field_map` filter to read a store's existing fields instead.

- Added optional rule keys `action` and `min_age`, plus filters `ffl_sot_compliance_holds_enabled` and `ffl_sot_restriction_check`. Default behavior is unchanged: matching rules still block checkout.

## [0.3.0] - 2026-12-30

### Changed
- Moved the bundled Freemius SDK from freemius/ to vendor/freemius/, the location Freemius documents for WordPress.org submissions. Plugin Check skips the vendor directory by default.

### Added
- Freemius WordPress SDK 2.13.5, so separate add-ons such as FFL/SOT Checkout Pro can use the standard add-on setup.
- Optional, opt-in Freemius usage sharing. Skip leaves the free plugin fully functional. An Add-Ons page is available under WooCommerce.

## [0.2.2] - 2026-12-30

### Changed
- **Grok tools use the WordPress AI Client on WordPress 7.0+.** Requests go through
  `wp_ai_client_prompt()`. WordPress ships no xAI provider, so the plugin registers a small
  one unless another xAI provider is already registered. The endpoint is configured in
  `src/Grok/provider.json`. WordPress 6.5 to 6.9 keep the direct Responses API call.
  The tools stay off by default and still use the site owner's own key.

### Added
- **Developer actions for add-ons:** `ffl_sot_loaded`, `ffl_sot_order_recorded`,
  `ffl_sot_transfer_status_changed`, `ffl_sot_dealers_imported`, `ffl_sot_settings_saved`.
  Documented in the README. Nothing in the free plugin is locked or hidden behind them.
- **Classic checkout browser tests** (`tests/e2e/specs/classic-checkout.spec.js`): accessory
  vs FFL vs NFA fields, required-field errors, dealer pick by ZIP, and placed orders.

## [0.2.1] - 2026-12-30

### Fixed
- **No shipping zones on a new store.** WooCommerce treats a cart as needing no
  shipping when the store has no enabled shipping method, so on a fresh install the
  pickup / ship-to-dealer choices never appeared and a firearm order could be placed
  with no transfer choice. A hidden, always-on shipping method now keeps shipping
  calculated. Ordinary items get a free "Shipping" option until the store adds its
  own rates; stores that already have zone methods are unchanged.

### Changed
- Docs: note WooCommerce's "coming soon" site visibility and shipping for ordinary items.

### Added
- **Browser end-to-end tests** in CI (`tests/e2e/`): Playwright drives a throwaway WordPress
  + WooCommerce site on SQLite with the demo's fake data. Specs cover accessory vs FFL vs NFA
  checkout fields, picking a dealer by ZIP, the EXAMPLE state-restriction rules, and the setup
  wizard. The site is built from the plugin zip, not the working tree. See
  [tests/e2e/README.md](tests/e2e/README.md).

## [0.2.0] - 2026-12-06

### Added
- **Setup wizard** (shop, pickup and fees, product classes, dealer list, done), prefilled from the WooCommerce store address, with an activation notice that resumes at the last step. Category classes can be filled from name-based suggestions with one click; nothing is saved until you save.
- **Setup tab** with a checklist (home state, own license, documents email, pickup, fees, flagged products, virtual FFL products, shipping, dealer list, restriction rules, payment methods, checkout page) and a *Fix* link per item.
- **Separate transfer-fee line** (optional, off by default): the fee is added as an *FFL transfer fee* line for the chosen pickup or ship-to-dealer option, and the rate label names the amount instead of showing FREE.
- **Orders list:** *Transfer* column (FFL / NFA, pickup or dealer, status, missing FFL or SOT copy) and a filter for transfer, NFA, FFL copy needed and pickup orders, on HPOS and legacy screens.
- **License expiry:** the order box decodes the expiration code in the dealer's license number and warns when it is expired, expiring within 60 days, or not a valid code.
- **FFL copies on file:** marking a dealer's FFL copy on file remembers it, and later orders to the same unexpired license say so. It is never ticked automatically.
- Optional email to the customer when the transfer status changes (a customer note, off unless ticked).
- Transfer summary in the new-order email to the shop.
- **Own dealer list:** import a simple CSV (license, name, city, state, zip; street and phone optional; common header names recognized) from the Dealer list tab or WP-CLI, with a *This is my own short list* checkbox for the minimum-row check.
- Products list: readable *FFL / NFA* column, bulk edit to set or clear the class, and a class column on the categories list.
- Settings validation with warnings for bad fees, a malformed FFL number, a bad ZIP or email, and pickup without a home state. Emptied texts fall back to the defaults.
- `languages/ffl-sot-checkout.pot`.
- `tools/build-zip.sh` and a CI job that builds and checks the release zip.
- Tests: 16 new PHPUnit tests (license expiry, dealer rows, setup checklist and category hints, message de-duplication; 104 in total) and Node tests for the checkout and admin helpers, run in CI.

### Fixed
- Dealer and ZIP imports hung forever on a blank line, an invalid row or a repeated ZIP.
- Classic checkout listed each restriction message twice and added *Invalid payment method* when a rule blocked the cart.
- The products-list FFL column was one character wide and showed raw class keys.
- Non-NFA block-checkout orders printed the hidden NFA acknowledgement as "No" in emails.
- The order box showed the residence state as a code; it now shows the state name too.
- "1 dealers within 25 miles" in the dealer finder.
- The dealer finder footer and order box showed a meaningless list month for lists without one.
- The setup wizard page was not reachable because its hidden menu entry was removed too early.
- Translator comments were missing on a few strings.
- Uninstall now also removes the setup state and the FFL-on-file list.

### Known limitations
- Block checkout's required-field messages ("Please select a valid option", "Please check this box if you want to proceed.") come from WooCommerce and cannot be changed by the plugin.
- Customers cannot upload a dealer's FFL file at checkout; dealers send copies to the documents email, and staff mark them on file.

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
