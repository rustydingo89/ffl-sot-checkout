// Classic checkout ([woocommerce_checkout] shortcode): the same transfer flow as the block checkout.
// The throwaway site's checkout page is switched to the shortcode for this file and put back afterwards.
const { test, expect } = require('@playwright/test');
const h = require('./helpers');

let blockContent = '';

function setCheckoutContent(content) {
  const b64 = Buffer.from(content, 'utf8').toString('base64');
  h.wp('eval', "$p = get_post( wc_get_page_id( 'checkout' ) ); wp_update_post( array( 'ID' => $p->ID, 'post_content' => base64_decode( '" + b64 + "' ) ) );");
}

test.describe('classic checkout', () => {
  test.beforeAll(() => {
    blockContent = h.wp('eval', "echo get_post( wc_get_page_id( 'checkout' ) )->post_content;").trim();
    setCheckoutContent('[woocommerce_checkout]');
  });
  test.afterAll(() => {
    if (blockContent) setCheckoutContent(blockContent);
  });

  async function openClassic(page, ...keys) {
    const ids = h.products();
    await page.goto('/?empty-cart=1');
    await page.goto('/cart/');
    for (const k of keys) await page.goto('/?add-to-cart=' + ids[k]);
    await page.goto('/checkout/');
    await expect(page.locator('form.checkout')).toBeVisible();
    await expect(page.locator('.wp-block-woocommerce-checkout')).toHaveCount(0);
  }

  async function fillClassicAddress(page, { state = 'YY', zip = '00101' } = {}) {
    await page.fill('#billing_first_name', 'Pat');
    await page.fill('#billing_last_name', 'Example');
    await page.fill('#billing_address_1', '1 Fake St');
    await page.fill('#billing_city', 'Demoville');
    await page.selectOption('#billing_country', 'US');
    await page.selectOption('#billing_state', state);
    await page.fill('#billing_postcode', zip);
    if (await page.locator('#billing_phone').count()) await page.fill('#billing_phone', '5550100199');
    await page.fill('#billing_email', 'buyer@example.test');
    await page.waitForLoadState('networkidle');
  }

  async function chooseClassicDelivery(page, label) {
    const option = page.locator('#shipping_method li').filter({ hasText: label }).locator('input[type=radio]');
    await expect(option.first()).toBeVisible();
    await option.first().check();
    await page.waitForLoadState('networkidle');
  }

  async function placeClassic(page) {
    await page.locator('#place_order').click();
  }

  test('accessory-only cart: no transfer fields, normal shipping, order goes through', async ({ page }) => {
    await openClassic(page, 'bag');
    await fillClassicAddress(page);
    await expect(page.locator('#shipping_method')).toContainText('Standard shipping');
    await expect(page.locator('#ffl-sot-classic')).toHaveCount(0);
    await placeClassic(page);
    await h.expectOrderPlaced(page);
  });

  test('handgun cart: pickup or ship-to-dealer only, residence and eligibility required', async ({ page }) => {
    await openClassic(page, 'pistol');
    await fillClassicAddress(page);
    const rates = page.locator('#shipping_method');
    await expect(rates).toContainText('In-store pickup');
    await expect(rates).toContainText('Ship to my FFL / SOT dealer');
    await expect(rates).not.toContainText('Standard shipping');
    await expect(page.locator('#ffl_sot_residence_state')).toBeVisible();
    await expect(page.locator('#ffl_sot_eligibility')).toBeVisible();
    await expect(page.locator('#ffl_sot_nfa_ack')).toHaveCount(0);

    await placeClassic(page);
    await expect(page.locator('form.checkout [role=alert], .woocommerce-error').first()).toBeVisible();
    await expect(page).not.toHaveURL(/order-received/);

    await chooseClassicDelivery(page, 'In-store pickup');
    await page.selectOption('#ffl_sot_residence_state', 'YY');
    await page.check('#ffl_sot_eligibility');
    await placeClassic(page);
    await h.expectOrderPlaced(page);
  });

  test('ship to dealer: refused without a dealer, dealer picked by ZIP, order placed', async ({ page }) => {
    await openClassic(page, 'pistol');
    await fillClassicAddress(page);
    await chooseClassicDelivery(page, 'Ship to my FFL / SOT dealer');
    await page.selectOption('#ffl_sot_residence_state', 'YY');
    await page.check('#ffl_sot_eligibility');
    await placeClassic(page);
    await expect(page.locator('form.checkout [role=alert], .woocommerce-error').first()).toBeVisible();
    await expect(page).not.toHaveURL(/order-received/);

    await expect(page.locator('.ffl-sot-finder')).toBeVisible();
    await page.fill('#ffl-sot-zip', '00101');
    await page.click('.ffl-sot-finder__go');
    const picks = page.locator('.ffl-sot-finder__pick');
    await expect(picks.first()).toBeVisible();
    await picks.first().click();
    await expect(page.locator('#ffl_sot_dealer_name')).not.toHaveValue('');
    await expect(page.locator('#ffl_sot_dealer_license')).not.toHaveValue('');
    await placeClassic(page);
    await h.expectOrderPlaced(page);
    await expect(page.locator('body')).toContainText('(DEMO)');
  });

  test('NFA cart: NFA acknowledgement shown and required, pickup order placed', async ({ page }) => {
    await openClassic(page, 'can');
    await fillClassicAddress(page);
    await expect(page.locator('#ffl_sot_nfa_ack')).toBeVisible();
    await chooseClassicDelivery(page, 'In-store pickup');
    await page.selectOption('#ffl_sot_residence_state', 'YY');
    await page.check('#ffl_sot_eligibility');
    await placeClassic(page);
    await expect(page.locator('form.checkout [role=alert], .woocommerce-error').first()).toBeVisible();
    await expect(page).not.toHaveURL(/order-received/);
    await page.check('#ffl_sot_nfa_ack');
    await placeClassic(page);
    await h.expectOrderPlaced(page);
  });
});
