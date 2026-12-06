// Log in once as the throwaway site's admin and keep the session for admin specs.
const { test: setup, expect } = require('@playwright/test');
const { ADMIN_STATE } = require('./helpers');

setup('log in as the e2e admin', async ({ page }) => {
  await page.goto('/wp-login.php');
  await page.fill('#user_login', 'e2e-admin');
  await page.fill('#user_pass', 'e2e-only-password');
  await page.click('#wp-submit');
  await expect(page).toHaveURL(/wp-admin/);
  await page.context().storageState({ path: ADMIN_STATE });
});
