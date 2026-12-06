// Browser tests for the plugin. See tests/e2e/README.md.
//   bash setup-site.sh && npx playwright test
// Set PW_CHANNEL=chrome to use an installed Chrome instead of Playwright's Chromium.
const path = require('path');
const os = require('os');
const { defineConfig, devices } = require('@playwright/test');

const PORT = +(process.env.E2E_PORT || 8889);
const SITE = process.env.E2E_SITE || path.join(process.env.RUNNER_TEMP || os.tmpdir(), 'ffl-e2e-site');
process.env.E2E_SITE = SITE;

module.exports = defineConfig({
  testDir: 'specs',
  timeout: 60000,
  expect: { timeout: 15000 },
  // One worker: every spec shares one SQLite site and one PHP server process.
  workers: 1,
  fullyParallel: false,
  retries: process.env.CI ? 2 : 0,
  reporter: process.env.CI ? [['list'], ['github'], ['html', { open: 'never' }]] : 'list',
  use: {
    baseURL: `http://127.0.0.1:${PORT}`,
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
    ...devices['Desktop Chrome'],
    channel: process.env.PW_CHANNEL || undefined,
    viewport: { width: 1280, height: 900 },
  },
  webServer: {
    // PHP's built-in server needs several workers: the block checkout fires parallel REST calls.
    command: `php -S 127.0.0.1:${PORT} -t wordpress router.php 2>> server.log`,
    cwd: SITE,
    env: { PHP_CLI_SERVER_WORKERS: '4' },
    url: `http://127.0.0.1:${PORT}/wp-login.php`,
    reuseExistingServer: !process.env.CI,
    timeout: 60000,
  },
  projects: [
    { name: 'setup', testMatch: /global\.setup\.js/ },
    { name: 'chromium', dependencies: ['setup'], testIgnore: /global\.setup\.js/ },
  ],
});
