// The setup wizard, as a shop owner sees it after activating the plugin.
const { test, expect } = require('@playwright/test');
const h = require('./helpers');

test.use({ storageState: h.ADMIN_STATE });

// Start from a never-run wizard, so the spec also passes on a reused local site.
test.beforeAll(() => {
  try {
    h.wp('option', 'delete', 'ffl_sot_setup');
  } catch {
    // Not set yet: already a fresh wizard.
  }
});

test('setup wizard: notice, four steps, saved settings, notice gone', async ({ page }) => {
  await page.goto('/wp-admin/plugins.php');
  const notice = page.locator('.ffl-sot-setup-notice');
  await expect(notice).toBeVisible();
  await notice.getByRole('link', { name: 'Run setup' }).click();
  await expect(page.getByRole('heading', { name: 'FFL/SOT Checkout setup' })).toBeVisible();

  // 1. Your shop (same fake values the demo seed uses).
  await expect(page.locator('.ffl-sot-steps li.is-current')).toHaveText('Your shop');
  await page.fill('#ffl_sot_w_shop_name', 'Demo Range & Supply (FAKE)');
  await page.selectOption('#ffl_sot_w_home_state', 'YY');
  await page.fill('#ffl_sot_w_shop_city', 'Demoville');
  await page.fill('#ffl_sot_w_shop_zip', '00101');
  await page.getByRole('button', { name: 'Save and continue' }).click();

  // 2. Pickup and fees.
  await expect(page.locator('.ffl-sot-steps li.is-current')).toHaveText('Pickup and fees');
  await page.fill('#ffl_sot_w_fee_nfa', '50');
  await page.fill('#ffl_sot_w_fee_handgun', '25');
  await page.getByRole('button', { name: 'Save and continue' }).click();

  // 3. Product classes: the seeded categories are already classed.
  await expect(page.locator('.ffl-sot-steps li.is-current')).toHaveText('Product classes');
  await expect(page.getByLabel('Suppressors', { exact: true })).toHaveValue('suppressor');
  await page.getByRole('button', { name: 'Use the suggestions for empty rows' }).click();
  await page.getByRole('button', { name: 'Save and continue' }).click();
  await expect(page.locator('.notice-success')).toContainText('Updated');

  // 4. Dealer list: the fake list imported by the site setup is detected.
  await expect(page.locator('.ffl-sot-steps li.is-current')).toHaveText('Dealer list');
  await expect(page.getByText('A dealer list is imported (12 dealers)')).toBeVisible();
  await page.getByRole('button', { name: 'Save and continue' }).click();

  await expect(page.getByRole('heading', { name: 'You are set up' })).toBeVisible();

  // The values stuck, and the reminder is gone.
  await page.goto('/wp-admin/admin.php?page=ffl-sot-setup&step=shop');
  await expect(page.locator('#ffl_sot_w_home_state')).toHaveValue('YY');
  await expect(page.locator('#ffl_sot_w_shop_zip')).toHaveValue('00101');
  await page.goto('/wp-admin/plugins.php');
  await expect(page.locator('.ffl-sot-setup-notice')).toHaveCount(0);
});
