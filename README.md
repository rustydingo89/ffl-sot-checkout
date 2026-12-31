# FFL/SOT Checkout for WooCommerce

[![CI](https://github.com/rustydingo89/ffl-sot-checkout/actions/workflows/ci.yml/badge.svg)](https://github.com/rustydingo89/ffl-sot-checkout/actions/workflows/ci.yml)

A WooCommerce checkout for licensed firearms dealers. It handles FFL transfers, NFA (SOT) items, home-state pickup rules, state and locality restrictions, and transfer fees. It works with both block and classic checkout and is HPOS-compatible. Optional Grok tools help with the paperwork-heavy parts, and they never run at checkout.

> [!WARNING]
> **Not legal advice. You, the licensed dealer, are responsible for compliance.** This plugin applies the settings and rules *you* configure. It ships **no legal rules**. The optional example restriction table (written 2026-12-05) uses a fake state code `ZZ` and exists only to show the format. Federal, state and local law changes. Review every rule and every piece of customer-facing copy with your compliance counsel before going live.

![Checkout demo: an NFA item ships to a dealer picked from the ATF list](.github/screenshots/demo-checkout.gif)

<sub>Recorded on a local demo store with fake products, fake dealers and fake states (`YY`, `ZZ`).</sub>

## What it does

| | |
| --- | --- |
| **Setup wizard** | Five short steps after activation: your shop (prefilled from the WooCommerce store address), pickup and fees, a class for each product category (with one-click suggestions from the category names, nothing set until you save), the dealer list, and a checklist of anything still open. The **Setup** tab keeps that checklist with a *Fix* link per item. |
| **Product flags** | An *FFL / NFA* product-data tab sets a compliance class: handgun, long gun, receiver, suppressor, SBR, SBS, AOW, magazine, ammo and others. You can also set the FFL-required and NFA flags, a capacity, and per-rule exemptions. Categories can carry a class that products inherit. Badges appear in the catalog and a notice on the product page. The products list has an *FFL / NFA* column and bulk edit can set or clear the class on many products at once. |
| **Transfer shipping** | FFL items are split into their own package with exactly two rates, *In-store pickup* and *Ship to my FFL / SOT dealer*. The fee is set per class (pickup, handgun, long gun, NFA) and charged once at the highest rate or per item. It is shown as the rate price, or (optional) as a separate *FFL transfer fee* line. No shipping-zone setup is needed, and door rates never reach a firearm. |
| **Conditional checkout fields** | State of residence, an eligibility statement, an NFA acknowledgement, and the receiving dealer's name, FFL number, city and phone. They appear and are required only when the cart needs them. They are built as WooCommerce additional checkout fields for blocks and as matching fields on classic checkout. |
| **Dealer finder** | Search the imported ATF list, or your own short dealer CSV, by ZIP and radius (10/25/50/100 mi). Results include only license types that can receive transfers, and your own license is hidden. Selecting a dealer fills the fields, and manual entry always works. NFA carts get the note *"SOT status is not on the ATF list"*. |
| **Home-state pickup rules** | Pickup is offered only when your home state is set. Handguns, receivers, other firearms and NFA items can be picked up only by home-state residents. Out-of-state long-gun pickup is an opt-in setting that is off by default. |
| **Restriction engine** | You define the rules in an editable table: classes × states × ZIP prefixes × scope (destination / residence / either) × fulfillment (door / dealer / pickup) × capacity. Developers can add rules with the `ffl_sot_restriction_rules` filter. A matching rule blocks the cart and checkout and hides payment methods, whatever the gateway. An anonymous block log records what was blocked. |
| **Server-side guards** | Every order is validated again on the server. For block checkout this happens in `update_order_from_request` and again in `checkout_order_processed`. For classic checkout it happens in `after_checkout_validation`. The Store API flags only drive the UI. |
| **Order admin (HPOS)** | A transfer box on each order shows the dealer as entered and as matched on the ATF list (with the list month), the expiry decoded from the license number (with a warning when it is expired, close, or the code is invalid), an eZ Check link, an SOT reminder, *copy on file* checkboxes and the transfer status, with an optional email to the customer when the status changes. Marking a dealer's FFL copy on file remembers it, so later orders to the same unexpired license say so. A server-check stamp records when the checks passed. The orders list gets a *Transfer* column and a filter (transfer, NFA, FFL copy needed, pickup), and the new-order email to the shop includes a transfer summary. |
| **Customer side** | The thank-you page, order emails and My Account show the transfer steps. Pickup copy and dealer copy are kept apart. NFA pickup orders show your own checklist. The *Transfer status* page shows status steps only. |
| **Optional Grok tools** | Bulk product-flag suggestions, plain-English explanations of blocked carts and order checks, and drafts of your NFA checklist and FAQ. They use your own xAI key, are off by default, run only when an admin starts them, and never send customer data. See [Grok tools](#grok-tools-optional). |

## Screenshots

| | |
| --- | --- |
| ![Checkout without FFL items](.github/screenshots/01-checkout-no-ffl.png) <br> **No FFL items:** a normal checkout with no extra fields. | ![Checkout with an FFL item](.github/screenshots/02-checkout-with-ffl.png) <br> **FFL item:** its own *Firearms / NFA transfer* shipment and the transfer fields. |
| ![Dealer finder results](.github/screenshots/03-dealer-picker-results.png) <br> **Dealer finder:** ZIP and radius search of the imported ATF list, with the SOT note for NFA carts. | ![Dealer selected](.github/screenshots/04-dealer-selected.png) <br> **Dealer selected:** the dealer fields are filled; manual entry still works. |
| ![Restriction block](.github/screenshots/05-restriction-block.png) <br> **Restriction block:** a resident of `ZZ` is blocked from an NFA item by the EXAMPLE rule, even with a dealer in `YY` (scope: *either*). | ![Order transfer box](.github/screenshots/12-order-transfer-box.png) <br> **Order box (HPOS):** ATF match, license expiry warning (the demo licenses are fake and dated), eZ Check, copies on file, status. |
| ![Settings](.github/screenshots/06-admin-settings.png) <br> **Settings:** shop, home state, pickup and residency, fees, copy. | ![Restrictions](.github/screenshots/07-admin-restrictions.png) <br> **Restrictions:** the rules table with the dated counsel notice and the anonymous block log. |
| ![Grok flag suggestions](.github/screenshots/09-grok-flag-suggestions.png) <br> **Grok flag suggestions:** a class, confidence and reason per product. Rows under 60% start unchecked, and nothing changes until you approve. | ![Grok explanation of a block](.github/screenshots/10-grok-explain-block.png) <br> **Explain a block:** a plain-English reading of *your* rule, shown in the log. |
| ![Setup wizard](.github/screenshots/14-setup-wizard.png) <br> **Setup wizard:** the product-class step with suggestions from the category names. | ![Setup checklist](.github/screenshots/15-setup-checklist.png) <br> **Setup tab:** what is done and what still needs a look. |
| ![Orders list](.github/screenshots/16-orders-transfer-column.png) <br> **Orders list:** the *Transfer* column and filter: FFL or NFA, pickup or dealer, status, missing copies. | ![Products list](.github/screenshots/17-products-ffl-column.png) <br> **Products list:** the *FFL / NFA* column; bulk edit sets or clears the class. |
| ![Grok drafts](.github/screenshots/11-grok-tab-drafts.png) <br> **Grok tab:** your own key and daily cap, plus checklist and FAQ drafts with `[PLACEHOLDERS]`. | ![Grok order note](.github/screenshots/13-order-grok-note.png) <br> **Explain transfer checks:** a private order note for staff. |

> **About the Grok screenshots:** they were captured on the offline demo with `demo/ffl-sot-demo.php`, which answers `api.x.ai` requests locally with a labeled fixture (`[demo fixture: offline stand-in, not a real Grok response]`) because no API key was available when the screenshots were taken. The request and response handling, validation and approval flow you see are the plugin's real code paths. With a real key, the text comes from Grok.

## Architecture

```mermaid
flowchart TB
  subgraph Store["Storefront"]
    BC["Block checkout<br/>additional fields"]
    CC["Classic checkout<br/>form fields"]
    JS["Dealer finder (checkout.js)"]
  end

  subgraph WPL["WordPress layer · src/"]
    CART["Cart<br/>Store API flags (UI only)"]
    TR["Shipping/TransferRates<br/>FFL package → pickup | dealer"]
    V["Checkout/Validator<br/><b>server-side source of truth</b>"]
    RS["Restrictions/Service<br/>rules table + filter · block log · gateway lock"]
    D["Dealers<br/>Importer · Repository · REST · WP-CLI"]
    O["Orders<br/>HPOS meta · admin box · customer views"]
    P["Products<br/>class · flags · category fallback"]
    G["Grok tools<br/>suggest · explain · drafts"]
  end

  CORE["Pure core · src/Core (PHPUnit)<br/>ProductClass · FeeCalculator · PickupPolicy · CheckoutRules<br/>RestrictionEngine · License · DealerRow · SetupStatus · Geo · GrokParser"]

  ATF[("ATF FFL list<br/>fetched monthly")]
  ZCTA[("Census ZCTA<br/>ZIP centroids")]
  XAI[("xAI Responses API<br/>your own key")]

  CART -.-> BC
  JS -->|"GET /ffl-sot/v1/dealers"| D
  BC -->|place order| V
  CC -->|place order| V
  V -->|save transfer record| O
  V --> RS
  ATF --> D
  ZCTA --> D
  P --> TR
  TR --> CORE
  V --> CORE
  RS --> CORE
  G -->|"admin click only · redacted · no customer data"| XAI
  G -->|approved suggestions| P
  G -->|private note| O
```

- **Pure core:** `src/Core` has no WordPress dependency and is covered by PHPUnit: the restriction matrix, fees, pickup policy, checkout rules, license and geo helpers, dealer-file parsing, the setup checklist, and Grok response parsing.
- **Server-side guards first:** the Store API cart extension (`fflsot.has_ffl`, `has_nfa`, `show_dealer`, …) only toggles fields in the browser. Orders are always validated again on the server from the order itself.
- **Portable SQL:** dealer search narrows rows with a SQL bounding box and computes distances in PHP. Imports load into a staging table and swap it in, using an atomic `RENAME` on MySQL and a copy on SQLite. The plugin runs on MySQL/MariaDB and on the SQLite Database Integration.
- **HPOS-safe:** the plugin reads and writes order data only through `WC_Order` meta methods. The order box registers on both the HPOS screen and the legacy screen.

## Requirements

- WordPress 6.5+, PHP 8.1+
- WooCommerce 9.9+ (conditional additional checkout fields). Tested with WooCommerce 11.3.
- US store (states come from WooCommerce's US list).

## Install

1. Download `ffl-sot-checkout.zip` from the [latest release](https://github.com/rustydingo89/ffl-sot-checkout/releases/latest) and upload it under **Plugins → Add New → Upload Plugin** (or clone into `wp-content/plugins/ffl-sot-checkout`), then activate it. WooCommerce must be active.
2. Click **Run setup** in the notice (or **WooCommerce → FFL/SOT Checkout → Run setup wizard**) and go through the five steps:
   1. **Your shop:** home state, ZIP, your own FFL number (optional, hidden from the dealer finder) and the email dealers send their FFL copies to.
   2. **Pickup and fees:** in-store pickup on or off, the fee per class, and whether the fee is the rate price or its own line.
   3. **Product classes:** a class per category. *Use the suggestions for empty rows* fills them from the category names; check each one before you save. Single products can override it on their **FFL / NFA** tab, and bulk edit on the products list works too. **Products → FFL flag suggestions** can propose classes per product (optional, Grok).
   4. **Dealer list:** upload the ATF list or your own CSV (see below), or skip; customers can always type their dealer by hand.
   5. **Done:** the checklist of anything still open. It stays on the **Setup** tab.

   Every setting is also on the **General**, **Restrictions** and **Dealer list** tabs.
3. Dealer list (optional but recommended). The full ATF list needs a ZIP-centroid file once; see [`tools/README.md`](tools/README.md).
   ```bash
   wp ffl-sot import --ffl=1226-ffl-list.csv --zcta=2024_Gaz_zcta_national.txt
   ```
   Or use a short list of your own, with a header row (street and phone optional):
   ```csv
   license,name,street,city,state,zip,phone
   9-00-001-01-6A-00001,Example Arms (DEMO),100 Sample St,Demoville,YY,00101,555-010-0001
   ```
   Upload it on the **Dealer list** tab and tick *This is my own short list*, or run `wp ffl-sot import --ffl=my-dealers.csv --min-rows=1`. Headers such as `FFL Number`, `Dealer Name`, `ST` and `Zip Code` are recognized too. Blank, duplicate and invalid rows are skipped and counted. A short list replaces the whole dealer list.
4. If you need restrictions, add your own rules on the **Restrictions** tab, review them with counsel, record the review date, and turn on enforcement.
5. If WooCommerce shows its **coming soon** page to visitors, set **WooCommerce → Settings → Site visibility** to **Live**. Add shipping rates for ordinary (non-firearm) items under **WooCommerce → Settings → Shipping**. Firearm and NFA items always get the pickup / ship-to-dealer choices, even before any shipping zone exists; until you add rates, ordinary items show a free *Shipping* option.
6. Place a test order of each kind (accessory only, pickup, dealer, NFA) with a test payment method such as Cash on delivery before going live.

## Configuration reference

| Setting | Default | Notes |
| --- | --- | --- |
| Home state | *(empty)* | Pickup is never offered until this is set. |
| Offer in-store pickup | off | |
| Allow out-of-state long-gun pickup | off | Handguns, receivers and NFA items are always resident-only. |
| Fees (pickup / handgun / long gun / NFA) | 0 | No defaults; set your own. |
| Multiple items | highest once | Or per item. |
| Show the transfer fee as | rate price | Or a separate fee line (label default: *FFL transfer fee*, taxable when taxes are on). |
| Eligibility / NFA acknowledgement text | generic | Rewrite for your shop. |
| NFA pickup checklist | *(empty)* | Your own template. The Grok tab can draft one. |
| Enforce restriction rules | off | The table starts empty. |
| Dealer list minimum rows | 50,000 | A new import replaces the live list only if it has at least this many rows. Tick *This is my own short list* (or `--min-rows=1`) for your own CSV. |
| Grok tools / API key / model / daily cap | off / – / `grok-4.7` / 50 | The key is stored in its own non-autoloaded option and is never displayed. |
| Delete product and order data on uninstall | off | Settings, logs and dealer tables are always removed. |

### Developer hooks

```php
// Add or remove restriction rules in code (returned rules are validated).
add_filter( 'ffl_sot_restriction_rules', function ( array $rules ) {
	$rules[] = array(
		'id'      => 'my-rule',
		'classes' => array( 'suppressor' ),
		'states'  => array( 'ZZ' ),
		'scope'   => 'either',
		'message' => 'We cannot sell this item to or for this state.',
	);
	return $rules;
} );


Optional rule keys `action` (`block` or `hold`, default `block`) and `min_age` are stored with the rule. By default a `hold` rule still blocks checkout, same as `block`. A listener can opt in:

```php
// Default false. When true, rules with action=hold are returned in the check result as holds and do not block checkout.
add_filter( 'ffl_sot_compliance_holds_enabled', '__return_true' );
// Filter the restriction check result after evaluation.
add_filter( 'ffl_sot_restriction_check', fn( $result, $summary, $ctx ) => $result, 10, 3 );
```

add_filter( 'ffl_sot_product_info', fn( $info, $product ) => $info, 10, 2 );    // effective class per product
add_filter( 'ffl_sot_transfer_rates', fn( $rates, $package, $quote ) => $rates, 10, 3 );
add_filter( 'ffl_sot_customer_lines', fn( $lines, $order ) => $lines, 10, 2 );  // thank-you / email copy
```

Actions (since 0.2.2), for add-ons and integrations:

| Action | Arguments | Fires |
| --- | --- | --- |
| `ffl_sot_loaded` | `$version` | After the core registered its features. |
| `ffl_sot_order_recorded` | `$order`, `$summary` | After checkout saved the transfer record on a new order (block and classic). On classic checkout WooCommerce saves the order afterwards. |
| `ffl_sot_transfer_status_changed` | `$order`, `$new`, `$old` | After staff changed the transfer status in the order's transfer box. |
| `ffl_sot_dealers_imported` | `$result` | After a dealer list import finished and the new tables are live. |
| `ffl_sot_settings_saved` | `$settings`, `$tab` | After the settings screen saved. |

The free plugin is complete on its own; these hooks only let other code observe or extend it.
```

Order meta, read with `$order->get_meta()`:

- `_ffl_sot_has_ffl`, `_ffl_sot_has_nfa`
- `_ffl_sot_residence_state`
- `_ffl_sot_fulfillment` (`pickup` or `dealer`)
- `_ffl_sot_dealer`: the typed values, the matched ATF record and the list month
- `_ffl_sot_ffl_copy_received`, `_ffl_sot_sot_copy_received`
- `_ffl_sot_transfer_status`
- `_ffl_sot_restriction_check`

Dealer FFL copies marked on file are remembered in the `ffl_sot_ffl_on_file` option (license key → order id and time). Uninstall removes it with the other settings.

## Grok tools (optional)

The Grok tools are off by default. To use them, enable them on the **Grok** tab and paste **your own** xAI API key. On WordPress 7.0 and newer they send requests through the WordPress AI Client (`wp_ai_client_prompt()`); on WordPress 6.5 to 6.9 they call the xAI Responses API directly. Either way they use model `grok-4.7`, which you can change, and they send `store: false`.

| Tool | What is sent | What happens |
| --- | --- | --- |
| **Flag suggestions** (Products → FFL flag suggestions) | Up to 20 products at a time: id, title, SKU, category names and a 400-character excerpt, after redaction | Each product gets a suggested class, confidence and reason. Every reply is validated: unknown ids and classes are dropped and confidence is clamped. You approve or dismiss each row; rows under 60% start unchecked. |
| **Explain a blocked checkout** (Restrictions → log) | The anonymous log entry (rule ids, classes, states, ZIP3, fulfillment, product names) and the matched rule definitions | An explanation is shown next to the log entry. |
| **Explain transfer checks** (order box) | Item classes, fulfillment, residence and dealer *state*, whether the dealer matched the list, the copy-on-file flags, the status and the relevant rules | The explanation is saved as a private order note. |
| **Checklist / FAQ drafts** (Grok tab) | Non-personal shop settings and your optional notes, after redaction | You get a draft with `[PLACEHOLDERS]`, no vendor names and no step-by-step filing instructions. You edit it, then save it as your NFA checklist. |

Guarantees:

- No customer names, addresses, emails, phone numbers or license numbers are sent. All text passes through `GrokParser::redact()` before it leaves the site.
- Nothing runs at checkout or on a schedule.
- A daily request cap is enforced.

## Development

```bash
composer update          # PHPUnit, WPCS, PHPCompatibility
vendor/bin/phpunit       # 104 tests: restrictions, fees, pickup, checkout rules, license expiry, dealer rows, setup checks, Grok parser
vendor/bin/phpcs         # WordPress Coding Standards
node --test tests/js/*.test.js   # checkout and admin JS helpers
tools/build-zip.sh dist  # the installable zip (runtime files only)
# Browser tests (needs PHP with pdo_sqlite, Node, curl, unzip; no Docker):
#   cd tests/e2e && npm ci && npx playwright install chromium
#   bash setup-site.sh && npx playwright test
```

Continuous integration lives in [`.github/workflows/ci.yml`](.github/workflows/ci.yml). It runs `php -l` on PHP 8.1–8.4, PHPUnit, PHPCS, a JS syntax check, the JS tests, builds and checks the plugin zip, and the Playwright browser suite against a throwaway WordPress + WooCommerce site (SQLite, fake data only). See [tests/e2e/README.md](tests/e2e/README.md).

Translations: [`languages/ffl-sot-checkout.pot`](languages/ffl-sot-checkout.pot) (`wp i18n make-pot . languages/ffl-sot-checkout.pot --exclude=vendor,tests,demo,tools`).

To reproduce the demo **on a throwaway local site only** (it refuses to run unless `WP_ENVIRONMENT_TYPE` is `local`):

```bash
cp demo/ffl-sot-demo.php wp-content/mu-plugins/        # fake states YY/ZZ + offline Grok fixture
wp eval-file demo/seed.php                             # fake products, settings, EXAMPLE rules
wp ffl-sot import --ffl=tests/fixtures/0000-ffl-list.demo.csv --zcta=tests/fixtures/zcta.demo.txt --min-rows=1
```

The offline fixture only answers when `FFL_SOT_DEMO_FIXTURE` is defined in `wp-config.php`.

## Roadmap

What's next, and what shipped each week: [ROADMAP.md](ROADMAP.md). Fixes and features land weekly with tests.

## Credits

Built with Grok: see [BUILT-WITH-GROK.md](BUILT-WITH-GROK.md). The behavior is adapted from a production WooCommerce build by **Forge**, a Grok Bot agent, and is used here with Forge's OK.

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).

## Freemius and add-ons

The free plugin bundles the official Freemius WordPress SDK 2.13.5 in the vendor/freemius/ directory. Sharing usage data is optional: click **Skip** to keep using every free feature without tracking. See the External services section of readme.txt for what is collected after an administrator opts in.
