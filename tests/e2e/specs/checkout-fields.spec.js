// The FFL fields appear only when the cart needs them.
const { test, expect } = require('@playwright/test');
const h = require('./helpers');

test('accessory-only cart: no FFL fields, normal shipping, order goes through', async ({ page }) => {
  await h.checkoutWith(page, 'bag');
  await h.fillAddress(page);
  await expect(h.deliveryOption(page, 'Standard shipping')).toBeVisible();
  await expect(page.getByLabel('Ship to my FFL / SOT dealer')).toHaveCount(0);
  await expect(page.getByLabel('State of residence')).toHaveCount(0);
  await expect(page.getByText('I am at least 21', { exact: false })).toHaveCount(0);
  await expect(page.locator('.ffl-sot-finder')).toHaveCount(0);
  await h.placeOrder(page);
  await h.expectOrderPlaced(page);
});

test('handgun cart: pickup or ship-to-dealer only, buyer questions, no NFA box', async ({ page }) => {
  await h.checkoutWith(page, 'pistol');
  await h.fillAddress(page);
  await expect(h.deliveryOption(page, 'In-store pickup (transfer at our shop)')).toBeVisible();
  await expect(h.deliveryOption(page, 'Ship to my FFL / SOT dealer')).toBeVisible();
  await expect(page.getByLabel('Standard shipping')).toHaveCount(0);
  await expect(page.getByLabel('State of residence')).toBeVisible();
  await expect(page.getByText('I am at least 21', { exact: false })).toBeVisible();
  await expect(page.getByText('I understand NFA items', { exact: false })).toHaveCount(0);
  // The dealer finder only shows once ship-to-dealer is chosen.
  await expect(page.locator('.ffl-sot-finder')).toHaveCount(0);
  await h.chooseDelivery(page, 'Ship to my FFL / SOT dealer');
  await expect(page.locator('.ffl-sot-finder')).toBeVisible();
  await expect(page.locator('.ffl-sot-finder__sot')).toBeHidden();
});

test('NFA cart: SOT note and NFA acknowledgement, refused without it', async ({ page }) => {
  await h.checkoutWith(page, 'can');
  await h.fillAddress(page);
  await expect(page.getByText('I understand NFA items', { exact: false })).toBeVisible();
  await h.chooseDelivery(page, 'In-store pickup');
  await h.confirmBuyer(page);
  await h.expectRefused(page, 'Please check this box');
  await page.getByText('I understand NFA items', { exact: false }).click();
  await h.placeOrder(page);
  await h.expectOrderPlaced(page);
});
