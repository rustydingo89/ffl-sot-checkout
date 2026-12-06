// The bundled EXAMPLE rules (fake states only) block what they should.
const { test, expect } = require('@playwright/test');
const h = require('./helpers');

test('30-round magazine to example state ZZ is blocked with the rule message', async ({ page }) => {
  await h.checkoutWith(page, 'mag', 'bag');
  await h.fillAddress(page, { state: 'ZZ', zip: '99950' });
  await h.expectRefused(page, 'magazines over 10 rounds cannot ship to this state');
});

test('the same magazine to the home state goes through', async ({ page }) => {
  await h.checkoutWith(page, 'mag');
  await h.fillAddress(page, { state: 'YY', zip: '00101' });
  await h.placeOrder(page);
  await h.expectOrderPlaced(page);
});

test('handgun pickup by a non-resident is refused', async ({ page }) => {
  await h.checkoutWith(page, 'pistol');
  await h.fillAddress(page);
  await h.chooseDelivery(page, 'In-store pickup');
  await h.confirmBuyer(page, { residence: 'ZZ' });
  await h.expectRefused(page);
});
