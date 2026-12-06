// Picking a receiving dealer from the (fake) dealer list.
const { test, expect } = require('@playwright/test');
const h = require('./helpers');

test('ship to dealer: needs a dealer, finds one by ZIP, places the order', async ({ page }) => {
  await h.checkoutWith(page, 'pistol');
  await h.fillAddress(page);
  await h.chooseDelivery(page, 'Ship to my FFL / SOT dealer');
  await h.confirmBuyer(page);

  // No dealer yet: refused.
  await h.expectRefused(page);

  // A bad ZIP gets a clear message instead of a request.
  await page.fill('#ffl-sot-zip', '12');
  await page.click('.ffl-sot-finder__go');
  await expect(page.locator('.ffl-sot-finder__msg')).not.toBeEmpty();

  await page.fill('#ffl-sot-zip', '00101');
  await page.click('.ffl-sot-finder__go');
  const picks = page.locator('.ffl-sot-finder__pick');
  await expect(picks.first()).toBeVisible();
  await expect(page.locator('.ffl-sot-finder__list')).toContainText('(DEMO)');
  await picks.first().click();
  await expect(page.locator('.ffl-sot-finder__chosen')).toBeVisible();
  await expect(page.locator('.ffl-sot-finder__chosen')).toContainText('(DEMO)');
  await expect(page.getByLabel('Receiving dealer name')).not.toHaveValue('');
  await expect(page.getByLabel('Dealer FFL number')).not.toHaveValue('');

  await h.placeOrder(page);
  await h.expectOrderPlaced(page);
  await expect(page.locator('main')).toContainText('(DEMO)');
});
