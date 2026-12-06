// Shared helpers for the browser tests. Everything here is fake demo data.
const fs = require('fs');
const path = require('path');
const { expect } = require('@playwright/test');

const SITE = process.env.E2E_SITE;
const { execFileSync } = require('child_process');

const ADMIN_STATE = path.join(SITE, 'admin-state.json');

/** Run WP-CLI against the throwaway site (setup-site.sh writes the `wp` wrapper). */
function wp(...args) {
  return execFileSync(path.join(SITE, 'wp'), args, { encoding: 'utf8' });
}

function products() {
  return JSON.parse(fs.readFileSync(path.join(SITE, 'products.json'), 'utf8'));
}

/** Put the named seed products (pistol, rifle, can, mag, ammo, bag) in a fresh cart and open the block checkout. */
async function checkoutWith(page, ...keys) {
  const ids = products();
  for (const k of keys) {
    if (!ids[k]) throw new Error(`no seeded product "${k}"`);
    const res = await page.goto(`/?add-to-cart=${ids[k]}`);
    expect(res.ok()).toBeTruthy();
  }
  await page.goto('/checkout/');
  await expect(page.locator('#email')).toBeVisible();
}

/** A fake buyer. State YY ("Demoland") is the shop's home state; ZZ is the restricted example state. */
async function fillAddress(page, { state = 'YY', zip = '00101' } = {}) {
  await page.fill('#email', 'buyer@example.test');
  await page.fill('#shipping-first_name', 'Pat');
  await page.fill('#shipping-last_name', 'Example');
  await page.fill('#shipping-address_1', '1 Fake St');
  await page.fill('#shipping-city', 'Demoville');
  await page.selectOption('#shipping-state', state);
  await page.fill('#shipping-postcode', zip);
  await page.locator('#shipping-postcode').blur();
  await waitForCart(page);
}

/** Wait until the block checkout has finished its cart/shipping round trips. */
async function waitForCart(page) {
  await page.waitForLoadState('networkidle');
  await expect(page.locator('.wc-block-components-loading-mask, .wc-block-components-spinner')).toHaveCount(0);
}

/** A shipping-rate radio in the block checkout's "Shipping options". */
function deliveryOption(page, name) {
  return page.getByRole('radio', { name: new RegExp('^' + name.replace(/[.*+?^${}()|[\]\\/]/g, '\\$&')) });
}

async function chooseDelivery(page, name) {
  await waitForCart(page);
  const option = deliveryOption(page, name);
  // The rate list can re-render under the click while totals refresh; retry until it sticks.
  await expect(async () => {
    await option.click();
    await expect(option).toBeChecked({ timeout: 2000 });
  }).toPass({ timeout: 20000 });
  await waitForCart(page);
}

async function confirmBuyer(page, { residence = 'YY' } = {}) {
  await page.getByLabel('State of residence').selectOption(residence);
  await page.getByText('I am at least 21', { exact: false }).click();
  await waitForCart(page);
}

/**
 * Click "Place Order" until `until(timeout)` passes. The block checkout ignores a click
 * while a debounced cart update is in flight (for example right after ticking a box),
 * so one ignored click is retried instead of failing the test. The condition is checked
 * before each click, so an order is never submitted twice.
 */
async function submitUntil(page, until) {
  await expect(async () => {
    if (await until(1000).then(() => true, () => false)) return;
    await waitForCart(page);
    await page.getByRole('button', { name: 'Place Order' }).click({ timeout: 5000 });
    await until(10000);
  }).toPass({ timeout: 60000, intervals: [1000, 2000, 4000] });
}

async function placeOrder(page) {
  await submitUntil(page, (timeout) => expect(page).toHaveURL(/order-received/, { timeout }));
}

/** Place the order and expect the checkout to refuse it; returns the error locator. */
async function expectRefused(page, text) {
  const errors = text ? page.getByText(text, { exact: false }).first() : checkoutErrors(page).first();
  await submitUntil(page, (timeout) => expect(errors).toBeVisible({ timeout }));
  await expect(page).not.toHaveURL(/order-received/);
  return errors;
}

async function expectOrderPlaced(page) {
  await expect(page).toHaveURL(/order-received/);
  await expect(page.getByText('Thank you', { exact: false }).first()).toBeVisible();
}

/** The error the block checkout shows after a refused order. */
function checkoutErrors(page) {
  return page.locator('.wc-block-components-notice-banner.is-error, .wc-block-components-validation-error');
}

module.exports = {
  ADMIN_STATE, products, checkoutWith, fillAddress, waitForCart, deliveryOption,
  chooseDelivery, confirmBuyer, placeOrder, expectRefused, expectOrderPlaced, checkoutErrors, wp,
};
