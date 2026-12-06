# Roadmap

A short, honest backlog for small FFL and SOT dealers running WooCommerce. Work ships weekly
(by Thursday) with tests; a GitHub release is cut only when plugin code changes. Publishing
to wordpress.org is the maintainer's call, so items that touch it say so.

## Now (next week)

- **Classic checkout in the browser suite.** The demo seed already makes a
  `[woocommerce_checkout]` page. Run the same field, dealer and restriction checks on it,
  since many older themes still use the shortcode.
- **Order admin end to end.** Place a ship-to-dealer order, then check the order screen's
  transfer box, the *FFL copy on file* flag, the Transfer column filter, and the customer
  status email (captured to a file, never sent).
- **Mixed carts.** A rifle + ammo + range bag cart: fee lines, the shipping choices and the
  restriction rules all at once.

## Next

- Test against the oldest supported versions too (WordPress 6.5, WooCommerce 9.9) as a
  second CI job, so "Requires at least" is proven, not assumed.
- Tidy the two PHPCS alignment warnings in `src/Grok/Explain.php` with the next code release.
- Fold any wordpress.org review notes (0.1.1 is in review) into the next release. Syncing
  0.2.x to wordpress.org waits for the maintainer.

## Later

- A dealer-list refresh reminder in wp-admin when the imported ATF list is more than two
  months old.
- Accessibility pass on the dealer finder with a screen reader, recorded in the docs.
- More languages once the `.pot` has a first outside translation.

## Done this week (Dec 6–10, 2026)

- Browser end-to-end tests in CI: Playwright against a throwaway WordPress + WooCommerce
  site on SQLite, built from the plugin zip, fake data only. Covers FFL / NFA checkout
  fields, picking a dealer, the EXAMPLE state rules, non-resident pickup and the setup
  wizard. See [tests/e2e/README.md](tests/e2e/README.md). CI only, so no release.
