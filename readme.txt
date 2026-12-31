=== FFL/SOT Checkout for WooCommerce ===
Contributors: rustydingo
Tags: woocommerce, ffl, firearms, checkout, nfa
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 0.3.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

FFL transfer checkout for WooCommerce: product flags, dealer finder, pickup rules, restriction table, and server-side validation.

== Description ==

**Not legal advice.** This plugin is a tool. The licensed dealer is responsible for knowing and following federal, state and local law. The bundled restriction rows are an EXAMPLE on a fake state and must be replaced with rules your counsel has reviewed.

FFL/SOT Checkout is a free WooCommerce toolkit for small FFL and SOT dealers. It helps you flag products that need a transfer, collect the right checkout fields, look up a receiving dealer from a list you import, apply home-state pickup rules, enforce a restriction table you maintain, and charge transfer fees.

Features:

* Product compliance classes and FFL/NFA flags, with a category fallback.
* A separate FFL shipping package offering *In-store pickup* or *Ship to dealer*, with transfer fees set per class.
* Conditional checkout fields for both the block checkout and the classic checkout, checked again on the server when the order is placed.
* Dealer finder built on the public ATF FFL list that you import yourself (WP-CLI or an admin upload). Search by ZIP and radius, or enter a dealer by hand. Nothing is fetched automatically.
* Home-state pickup rules. Out-of-state handgun buyers must ship to a dealer.
* An editable restriction table (state or ZIP, product class, capacity) that blocks the cart and payment.
* An HPOS order box showing the transfer record, a link to ATF FFL eZ Check, an SOT reminder and copy-on-file checkboxes.
* Customer transfer notes, an NFA pickup checklist, and a My Account transfer-status page.
* Optional Grok tools (your own xAI API key, off by default, admin-approved, never at checkout, no customer data): bulk flag suggestions, blocked-cart explanations, and checklist/FAQ drafts.

The optional Grok/xAI API, Freemius usage sharing and any ATF or Census file downloads are off by default. All features of this free plugin work without opting in. See External services below.

== Installation ==

1. Upload the `ffl-sot-checkout` folder to `/wp-content/plugins/` and activate it. WooCommerce must be active.
2. Go to WooCommerce → FFL/SOT Checkout. Set your home state, your own FFL number and your fees.
3. Flag products, or set a class on product categories.
4. Optionally import the public ATF "complete list of FFLs" and the Census ZCTA gazetteer (for ZIP-radius search) on the Dealer list tab, or with WP-CLI: `wp ffl-sot import --ffl=<file> --zcta=<file>`. Until you import a list, customers can still enter a dealer by hand. The plugin never ships dealer data and never downloads these files unless you do it yourself.
5. Enter your restriction rules after review by counsel. Leave restrictions off until you have done so.
6. If WooCommerce shows a "coming soon" page to visitors (WooCommerce → Settings → Site visibility), switch it to "Live" so customers can reach the cart and checkout. Add your shipping rates under WooCommerce → Settings → Shipping for ordinary (non-firearm) items; firearm and NFA items always use the pickup / ship-to-dealer choices.

== Frequently Asked Questions ==

= Does it decide what is legal in my state? =

No. It enforces the rules you enter. The example rules use a fake state.

= Is anything sent to xAI? =

Only if you enable the Grok tools, enter your own API key, and click a tool button in wp-admin. Customer names, addresses, emails, phone numbers and license numbers are never sent. The tools are off by default and never run at checkout or on a schedule.

= Does the plugin download the ATF FFL list automatically? =

No. Importing a dealer list is optional and off until you upload or import the public files yourself. The plugin does not contact ATF or the Census Bureau on its own.

= Does it work with HPOS and the block checkout? =

Yes. Both are declared compatible and tested.

= Do I have to opt in to Freemius? =

No. Click **Skip** on the optional Freemius screen. The free plugin stays fully functional, with no tracking and no repeated reminders. You can opt in later from the Plugins screen.

= Where should I send support questions? =

Use the WordPress.org support forum for this plugin, or the issue tracker on the public GitHub repository.

== External services ==

This plugin shares data with third-party services only when a shop administrator opts in. Sharing through Grok and Freemius, and downloading files, is off by default. Freemius may download its public add-ons catalog as described below. No customer checkout data is sent automatically. There is no tracking without consent.

= xAI Grok API (optional) =

When an administrator enables Grok tools, enters their own xAI API key, and clicks a tool button in wp-admin, the plugin sends a request to the xAI API (https://api.x.ai/v1/). On WordPress 7.0 and newer the request goes through the WordPress AI Client to the chat completions endpoint; on WordPress 6.5 to 6.9 it goes directly to the Responses API. The request may include product names and categories, blocked-cart summaries (rule IDs, product IDs and classes, states, the first three ZIP digits and fulfillment type), or non-personal shop settings and the administrator's notes, after automatic redaction. Customer names, addresses, emails, phone numbers and license numbers are never sent. Direct requests on WordPress 6.5 to 6.9 set `store: false`. Nothing is sent unless the tools are enabled and a key is saved, and nothing runs at checkout or on a schedule.

* Service: https://x.ai/
* Terms of Service: https://x.ai/legal/terms-of-service
* Privacy Policy: https://x.ai/legal/privacy-policy

= ATF Federal Firearms Listings and Census ZCTA gazetteer (optional) =

The dealer finder works from files the site owner imports. The plugin does not fetch these files automatically. If you (or an optional helper script from the project's GitHub repository) download them, the request is only for the public files. No customer, order or site data is sent.

The ATF "complete list of FFLs" is published by the Bureau of Alcohol, Tobacco, Firearms and Explosives (a component of the U.S. Department of Justice):

* Listings: https://www.atf.gov/firearms/tools-and-services-firearms-industry/federal-firearms-listings
* Privacy Policy: https://www.justice.gov/doj/privacy-policy
* Website policies / terms: https://www.justice.gov/legalpolicies

ZIP-radius search can use the U.S. Census Bureau ZCTA national gazetteer (public domain U.S. government work), which the site owner may also download and import:

* Gazetteer files: https://www.census.gov/geographies/reference-files/time-series/geo/gazetteer-files.html
* Privacy Policy: https://www.census.gov/about/policies/privacy/privacy-policy.html
* Website policies: https://www.census.gov/about/policies.html

An "Verify with ATF FFL eZ Check" button on the order screen is a link to ATF's public eZ Check site (https://fflezcheck.atf.gov/FFLEzCheck/). The plugin does not send data there; the administrator's browser opens the site if they click the link.

= Freemius (optional) =

This plugin bundles the Freemius WordPress SDK (https://github.com/Freemius/wordpress-sdk), licensed under GPL-3.0. It lets the plugin work with separate add-ons and offers an Add-Ons page under WooCommerce. The free plugin does not lock any features and does not show pricing menus or upgrade reminders.

**Privacy:** Sharing is strictly opt-in. Only after an administrator clicks **Allow & Continue** on the Freemius screen does the plugin send Freemius the administrator's first and last name and email address; the website's URL and title, WordPress and PHP versions, and site language; this plugin's and the SDK's versions and active or uninstalled status; the names, slugs, versions and status of installed plugins and themes; and related usage events such as activation and updates. Freemius may also send security updates, feature updates and offers to that email address.

Before you opt in, and after you click **Skip**, the plugin does not send this information and does not track usage. The choice is remembered. You can opt in later using **Opt In** under this plugin on the Plugins screen.

Whether or not you opt in, the SDK may request the public list of add-ons from Freemius when an administrator uses wp-admin. That request identifies the plugin and SDK version, not you or your website; as with any web request, Freemius receives the requesting server's IP address. Browser assets for the Freemius screens are included in the plugin. Customer, order, dealer and FFL data are not sent to Freemius by this free plugin. If you separately install a Pro add-on, that add-on uses Freemius to handle its own purchases, license checks and updates.

* Service: https://freemius.com/
* Terms of Service: https://freemius.com/terms/
* Privacy Policy: https://freemius.com/privacy/

== Changelog ==

= 0.3.1 =
* Fixed setup wizard redirects under WP-CLI and after headers were sent; CLI runs now save quietly.
* Added a notice in the setup wizard (Product classes step) and on the settings page listing the checkout fields this plugin adds: State of residence, the eligibility checkbox, and the NFA acknowledgement. Turn off any that your theme or another plugin already asks for.
* Added settings to turn each of those three fields off. All stay on by default. A turned-off field is not shown and its required check is skipped, unless the store maps it to its own field with the ffl_sot_checkout_field_map filter. A turned-off State of residence with no mapping uses the shipping (or billing) state for residence rules.

= 0.3.0 =
* Added: Freemius WordPress SDK 2.13.5, so separate add-ons such as FFL/SOT Checkout Pro can use the standard add-on setup.
* Added: optional, opt-in Freemius usage sharing. Skip leaves the free plugin fully functional. An Add-Ons page is available under WooCommerce.


= 0.2.2 =
* Changed: on WordPress 7.0 and newer, the optional Grok tools send requests through the WordPress AI Client instead of calling the xAI API directly. Still off by default, still your own key.
* Added: developer actions for add-ons (ffl_sot_loaded, ffl_sot_order_recorded, ffl_sot_transfer_status_changed, ffl_sot_dealers_imported, ffl_sot_settings_saved).
* Added: browser tests for the classic checkout.

= 0.2.1 =
* Fix: on a new store with no shipping zones, WooCommerce skipped shipping, so the pickup / ship-to-dealer choices never appeared and firearm orders could be placed with no transfer choice. The transfer choices now show without any shipping-zone setup, and ordinary items get a free "Shipping" option until you add your own rates.

= 0.2.0 =
* Setup wizard and setup checklist.
* Optional separate FFL transfer fee line.
* Orders list Transfer column and filter; transfer summary in the new-order email.
* License expiry warnings and remembered FFL copies on file.
* Import your own short dealer CSV.
* Products list column and bulk edit for the FFL / NFA class.
* Fixes: dealer import hang on blank or invalid rows, duplicate classic checkout errors, and more.

= 0.1.1 =
* WordPress.org submission prep: readme.txt headers and External services disclosure, author set to Rusty Dingo Arms, and coding-standard cleanups.

= 0.1.0 =
* First release: product flags, transfer shipping, dealer finder, pickup and restriction rules, HPOS order box, optional Grok tools (off by default), and server-side checkout validation.

== Upgrade Notice ==

= 0.3.0 =
Adds the Freemius SDK for separate add-ons. Usage sharing is optional and off unless you opt in; all free features keep working if you skip.

= 0.2.2 =
Optional Grok tools now use the WordPress AI Client on WordPress 7.0+. Adds developer hooks for add-ons.

= 0.2.1 =
Fixes firearm checkout on stores that have not set up shipping zones yet.

= 0.2.0 =
Fixes a dealer import hang on blank or invalid rows. Adds a setup wizard, an optional transfer fee line, an orders-list transfer column and license expiry warnings.

= 0.1.1 =
Documentation and WordPress.org readiness. Optional Grok tools and ATF/Census imports stay off until you enable or run them.
