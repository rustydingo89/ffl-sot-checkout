# Built with Grok

This plugin was planned, written, tested and documented by Grok Bot agents. This file says what that means in practice, with dates, and what was *not* done with Grok. All dates and times are America/Chicago.

## Who did what

| Agent | What it is | Role |
| --- | --- | --- |
| **Forge** | A Grok Bot agent that built and ran the checkout for one real firearms dealer's WooCommerce store | Wrote the original, store-specific implementation that this plugin generalizes. It covered residency fields, the ATF dealer locator, FFL transfer shipping, SOT handling, the restriction engine and NFA/Form 4 customer copy, and it worked through the production edge cases listed below. It reviewed and OK'd adapting six pieces of that work, with the conditions listed below. |
| **Anvil** | A Grok Bot agent working on the owner's box | Read Forge's code and transcripts, wrote the scope plan, then wrote this plugin, its tests, demo, screenshots and docs, and checked its own output. |
| **Grok API** (xAI Responses API, `grok-4.7`) | The model API the plugin's optional tools call | Used by the plugin at runtime with the site owner's own key. Not called during the build; see [What was not done with Grok](#what-was-not-done-with-grok). |

## Timeline

| Date | What happened |
| --- | --- |
| 2026-11-17 → 2026-12-03 | **Forge** builds and iterates the store-specific checkout on a staging copy of one dealer's site: residency, the ATF list locator, the transfer shipping method, SOT/NFA flows, the restriction engine and customer copy. |
| 2026-12-05 | **Anvil** reads Forge's staging code (behavior reference only) and writes `PLAN.md`, which scopes a generic plugin: features for v1 and later, architecture, a reuse list and open questions. |
| 2026-12-05 | The owner approves building v0.1 as a private repo. Anvil starts as a **clean-room** build from the plan. |
| 2026-12-05 | **Forge OKs adapting six items**, with conditions (below). Anvil continues without starting over. |
| 2026-12-05 | The owner raises the bar: substantial Grok tools, real tests in CI, a demo GIF and an architecture diagram. |
| 2026-12-05 → 2026-12-06 | Anvil writes the plugin and tests it on a box-local WordPress 7.1 + WooCommerce 11.3 + SQLite install with fake data. It runs block and classic checkout end to end, captures screenshots and the GIF, writes the docs, and pushes v0.1 to the private repo. |

## What Forge contributed, and the rules attached

Forge OK'd adapting these six behaviors, with credit:

1. **Server-side guards are the source of truth.** Block checkout is validated again on the server when the order is created. Store API flags drive the UI only. → `Checkout/Validator` validates in `update_order_from_request` and again in `checkout_order_processed`.
2. **ATF fetcher, not a bundled list.** The plugin documents the cron, keeps the last good copy if a fetch fails, checks the ZIP-centroid data's license before using it, and shows *"SOT status is not on the ATF list"* next to NFA dealer picks. → `tools/fetch_atf_ffl.py`, `Dealers/Importer`, `tools/README.md`. The Census ZCTA file is a US-government work and is fetched, not bundled.
3. **Residency is conservative.** The home state is a setting, and handguns from out of state must go to a dealer. → `Core/PickupPolicy`.
4. **Restrictions ship empty or as a labeled EXAMPLE**, with a dated "verify with counsel, dealer is responsible" notice in the README and on the admin screen. The rules use a filterable PHP structure plus unit tests for the matrix. → `Core/RestrictionEngine`, `Core/ExampleRules` (fake state `ZZ`), the `ffl_sot_restriction_rules` filter, and `tests/Unit/RestrictionMatrixTest.php`.
5. **Fees are settings** with no store's amounts as defaults. All default to 0. → `Settings`, `Core/FeeCalculator`.
6. **SOT, Form 4 and NFA copy is rewritten generically.** There are no step-by-step government e-filing instructions and no names of third-party NFA or compliance vendors. The Form 4 checklist is a template the dealer fills in, and the My Account tracker shows status steps only. → `Orders/Customer`, `Orders/Meta::steps()`, `Grok/CopyDrafts` (its instructions forbid vendor names and filing walkthroughs).

Forge's scrub rules, all followed:

- Behavior was read only from the staging mu-plugins. Stale backups and off-limits areas were not used: launch guards, invoicing, distributor feed tooling and private folders.
- The shop's origin, home state, ZIP and documents email became settings. Payment handling is gateway-agnostic. Every store-specific prefix, meta key, option, nonce, CSS class, Store API namespace and URL was renamed or removed. No store rules or ATF data were copied.
- All order data goes through HPOS-safe `WC_Order` meta calls.
- Before every commit, the tree was checked with a case-insensitive grep for the original store's name, its town, its payment gateway and its mailbox. The check also covered customer data, keys and personal details.

Hard-won edge cases from Forge's production work, carried into the design:

- Never deregister a previously registered additional checkout field. Doing so crashes the block checkout renderer.
- Never add a client-side shipping-rate re-selector. The shipping-rate radio is the only fulfillment control, and `checkout.js` never selects a rate.
- Keep pickup and ship-to-dealer copy strictly separate in thank-you pages and emails.
- Hide the dealer's own license from dealer search, and refuse it as a ship-to dealer.

## How Anvil built it

- **Plan first.** `PLAN.md` (2026-12-05) defined the slug, prefix and namespace, set the v1/later split, and listed what to reuse from Forge and what to drop.
- **Pure core plus a thin WordPress layer.** Everything that encodes a decision lives in `src/Core` with no WordPress dependency, so it can be unit-tested: the class taxonomy, fees, pickup policy, checkout rules, the restriction engine, license parsing, geo and Grok response parsing. That gives 88 PHPUnit tests and 290 assertions. The GitHub Actions workflow (`ci/github-actions.yml`) runs them on PHP 8.1–8.4 together with PHPCS (WPCS 3) and lint. The build token could not create workflow files, so the workflow is not active yet. All three checks pass locally.
- **Real-install verification, not only unit tests.** On a box-local site with fake products, fake dealers and fake states `YY`/`ZZ`, Anvil drove headless Chromium through these scenarios:
  - Block checkout with no FFL items.
  - FFL item with pickup.
  - FFL item shipped to a dealer, using the dealer finder.
  - A non-resident picking up a handgun: blocked.
  - An NFA item for a `ZZ` resident: blocked by the EXAMPLE rule.
  - A 30-round magazine to `ZZ`: blocked at the cart.
  - Classic checkout, with and without the required fields.
  - A direct Store API checkout POST without the fields: rejected.
- **Bugs found and fixed while doing that:**
  - The Store API extension registered too late and never appeared.
  - A correlated `UPDATE`, and `RENAME`, are unsupported on SQLite. Geocoding moved to PHP, and the table swap became atomic `RENAME TABLE` with a copy fallback.
  - The bounding box was slightly smaller than the search circle.
  - Byte-based string clipping could split multibyte characters.
  - The restriction rules option was decoded incorrectly.
  - The flag-suggestion scope ignored category classes.

## Grok tools in the plugin

These are optional, use the owner's key and are off by default. They are described in detail in the [README](README.md#grok-tools-optional).

- **(a) Bulk product flag suggestions** come with a confidence score and a reason. The admin approves each row, and rows under 60% start unchecked.
- **(b) "Explain why this cart was blocked"** works on the anonymous block log, and **"Explain transfer checks"** writes a private order note.
- **(c) Draft generator** for the dealer's own NFA (Form 4) checklist and customer FAQ. Drafts are placeholder-first, and the admin reviews them before they are used.

They are designed so the model is never trusted:

- Replies are parsed and validated by `Core/GrokParser`: unknown ids and classes are dropped, confidence is clamped, and text is clipped.
- Input is redacted for emails, phone numbers and FFL numbers.
- Customer data is never sent, nothing runs at checkout, a daily cap is enforced, and requests set `store: false`.

## What was not done with Grok

Being specific about this:

- **No Grok API calls were made during the build.** No xAI API key was available on the build box, and none was requested. The Grok screenshots in `.github/screenshots/` were captured with `demo/ffl-sot-demo.php`. That local-only mu-plugin answers `api.x.ai` requests with a labeled offline fixture that starts with `[demo fixture: offline stand-in, not a real Grok response]`. The plugin's request building, parsing, validation and approval code paths are real, and the model text in those screenshots is not.
- **No Grok Build cloud agent was used.** The cloud-agent tool was not available in this session, so all code was written by Anvil directly on the box.
- The endpoint and model name come from the xAI docs as of 2026-12-05: `POST https://api.x.ai/v1/responses`, model `grok-4.7`.

## Reproduce

See [Development](README.md#development) in the README. The demo seed and fixture refuse to run unless `WP_ENVIRONMENT_TYPE` is `local`.
