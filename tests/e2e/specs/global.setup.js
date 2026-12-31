// Log in once as the throwaway site's admin and keep the session for admin specs.
const { test: setup, expect } = require('@playwright/test');
const { ADMIN_STATE, wp } = require('./helpers');

setup('log in as the e2e admin', async ({ page }) => {
  await page.goto('/wp-login.php');
  await page.fill('#user_login', 'e2e-admin');
  await page.fill('#user_pass', 'e2e-only-password');
  await page.click('#wp-submit');
  await expect(page).toHaveURL(/wp-admin/);
  // The optional Freemius screen appears once. Skipping it must leave the free plugin working.
  await page.goto('/wp-admin/admin.php?page=ffl-sot');
  const skip = page.getByText('Skip', { exact: true });
  const registerAnon = () => wp('eval', 'echo ffl_sot_checkout_fs()->is_anonymous() ? "yes" : "no";');
  if (registerAnon() !== 'yes') {
    await expect(skip).toBeVisible();
    await expect(page.getByText('Allow & Continue', { exact: true })).toBeVisible();
    await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), skip.click()]);
  }
  expect(registerAnon()).toBe('yes');
  await page.goto('/wp-admin/plugins.php');
  const row = page.locator('tr[data-plugin="ffl-sot-checkout/ffl-sot-checkout.php"]');
  await expect(row).toBeVisible();
  await expect(row.getByRole('link', { name: 'Upgrade' })).toHaveCount(0);
  await expect(page.getByText(/one step away/i)).toHaveCount(0);
  await page.goto('/wp-admin/admin.php?page=ffl-sot');
  await expect(page.getByText('Home state', { exact: true }).first()).toBeVisible();

  await page.context().storageState({ path: ADMIN_STATE });
});
