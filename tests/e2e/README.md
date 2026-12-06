# Browser tests

Playwright drives a real WooCommerce block checkout and the plugin's setup wizard on a
**throwaway** local site. Everything is fake: the demo seed's "(FAKE)" products, the two
made-up states `YY` (Demoland) and `ZZ` (Examplestate), the `(DEMO)` dealer fixtures and
`example.test` addresses. Outgoing mail is written to files, and outside HTTP is blocked.

| Spec | What it proves |
| --- | --- |
| `checkout-fields` | Accessory-only carts get normal shipping and no FFL fields; a handgun cart gets pickup / ship-to-dealer only plus the residence and age questions; an NFA cart adds the SOT note and the NFA acknowledgement and is refused without it |
| `dealer` | Ship-to-dealer is refused with no dealer; a bad ZIP gets a message; a ZIP search lists dealers; picking one fills the dealer fields and the order goes through |
| `restrictions` | The bundled EXAMPLE rules block a 30-round magazine to `ZZ` with the rule's message, let it through to the home state, and refuse handgun pickup by a non-resident |
| `wizard` | The "finish setup" notice, all four wizard steps, the saved values, and the notice going away |

## Run it

Needs PHP 8.1+ with `pdo_sqlite`, Node 20+, `curl` and `unzip`. No Docker, no MySQL.

```bash
cd tests/e2e
npm ci
npx playwright install chromium   # or set PW_CHANNEL=chrome to use an installed Chrome
bash setup-site.sh                # WordPress + WooCommerce on SQLite in $TMPDIR/ffl-e2e-site
npx playwright test
```

`setup-site.sh` pins WordPress, WooCommerce, the SQLite drop-in and WP-CLI versions at the
top of the file and caches the downloads in `~/.cache/ffl-sot-e2e`. Re-run it for a clean
site. `E2E_PLUGIN_ZIP=...` installs a built zip instead of linking the working tree (CI tests
the zip from `tools/build-zip.sh`). `E2E_SITE` and `E2E_PORT` (default 8889) move the site.

The block checkout ignores a "Place Order" click while a cart update is in flight, so the
helpers wait for the cart to settle and retry an ignored click, checking first that no order
was placed. CI also retries a failed test twice and uploads traces, the PHP server log and
`debug.log` when something fails.
