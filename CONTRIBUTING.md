# Contributing

Thanks for helping. This plugin touches regulated sales, so the bar is correctness first.

## Ground rules

- **No legal rules in code.** Do not add real state or local restrictions to `ExampleRules` or anywhere else. Rules belong to each dealer and their counsel. Example rules must use the fake state `ZZ`.
- **No real data.** Fixtures use fake names, fake states (`YY`, `ZZ`) and fake license numbers (`9-00-…`). Never commit ATF list files, customer data, API keys or a real store's URLs.
- **No vendor integrations by implication.** Customer copy stays generic. Do not name third-party NFA or compliance services, and do not add step-by-step government e-filing instructions.
- **Server side is the source of truth.** Any new checkout rule must be enforced in `Checkout/Validator` (or `src/Core`), not only in JavaScript or the Store API schema.
- **HPOS-safe.** Use `WC_Order` getters and setters and `get_meta`/`update_meta_data` only. No direct `postmeta` access for orders.
- **Shipping radio is the only fulfillment control.** Do not add scripts that select shipping rates.
- **Grok stays optional.** It is off by default, uses the admin's own key, needs admin approval, never runs at checkout and never sends customer data. Everything the model returns must be validated in `Core/GrokParser`.

## Setup

```bash
composer update
vendor/bin/phpunit
vendor/bin/phpcs
# Browser tests (optional but required for checkout UI changes):
cd tests/e2e && npm ci && npx playwright install chromium
bash setup-site.sh && npx playwright test
```

Put decision logic in `src/Core` (pure PHP) with a unit test, and keep the WordPress layer thin. For UI changes, include before and after screenshots from the local demo (see Development in README.md).

## Pull requests

- One topic per PR. Update `CHANGELOG.md` under *Unreleased*.
- CI must pass: lint on PHP 8.1–8.4, PHPUnit and PHPCS.
- By contributing you agree your work is licensed GPL-2.0-or-later.
