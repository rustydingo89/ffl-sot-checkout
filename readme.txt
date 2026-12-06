=== FFL & SOT Checkout for WooCommerce ===
Contributors: (add your wordpress.org username)
Tags: woocommerce, ffl, firearms, checkout, nfa
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 8.1
Requires Plugins: woocommerce
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

FFL transfer checkout for WooCommerce: product flags, dealer finder, pickup rules, a restriction table, and server-side validation for block and classic checkout.

== Description ==

**Not legal advice.** This plugin is a tool. The dealer is responsible for knowing and following federal, state and local law. The bundled restriction rows are an EXAMPLE on a fake state and must be replaced with rules your counsel has reviewed.

Features:

* Product compliance classes and FFL/NFA flags, with a category fallback.
* A separate FFL shipping package offering *In-store pickup* or *Ship to dealer*, with transfer fees set per class.
* Conditional checkout fields for both the block checkout and the classic checkout, checked again on the server when the order is placed.
* Dealer finder built on the public ATF FFL list. You can import it with WP-CLI or upload it in admin. Search by ZIP and radius, or enter a dealer by hand.
* Home-state pickup rules. Out-of-state handgun buyers must ship to a dealer.
* An editable restriction table (state or ZIP, product class, capacity) that blocks the cart and payment.
* An HPOS order box showing the transfer record, an eZ Check link, an SOT reminder and copy-on-file checkboxes.
* Customer transfer notes, an NFA pickup checklist, and a My Account transfer-status page.
* Optional Grok tools (your own xAI key, off by default, admin-approved, never at checkout, no customer data): bulk flag suggestions, blocked-cart explanations, and checklist/FAQ drafts.

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/` and activate it. WooCommerce must be active.
2. Go to WooCommerce → FFL & SOT. Set your home state, your own FFL number and your fees.
3. Flag products, or set a class on product categories.
4. Import the ATF list: `wp ffl-sot import --ffl=<file> --zcta=<file>`, or upload it on the Dealers tab. See `tools/README.md`.
5. Enter your restriction rules after review by counsel.

== Frequently Asked Questions ==

= Does it decide what is legal in my state? =

No. It enforces the rules you enter. The example rules use a fake state.

= Is anything sent to xAI? =

Only if you enable the Grok tools, enter your own key, and click a tool button in admin. Customer names, addresses, emails, phone numbers and license numbers are never sent.

= Does it work with HPOS and the block checkout? =

Yes. Both are declared compatible and tested.

== External services ==

When an administrator uses an optional Grok tool, the plugin sends product names, categories or blocked-cart summaries to the xAI API (https://api.x.ai/v1/responses). Nothing is sent unless the tools are enabled and an API key is entered. xAI terms: https://x.ai/legal/terms-of-service, privacy: https://x.ai/legal/privacy-policy

== Changelog ==

= 0.1.0 =
* First release. See CHANGELOG.md.
