'use strict';
// A real browser must reach the checkout after the partner order form. curl cannot check this: it
// ignores the security policy (form-action), which once stopped the redirect to Mollie in Chrome.
// Start the preview with -WithMollieTestDouble. Usage: node verify-checkout.cjs [base URL]
const { chromium } = require('playwright');
const { execFileSync } = require('node:child_process');
const { readFileSync } = require('node:fs');
const path = require('node:path');

const base = process.argv[2] || 'http://localhost:8089';
const root = path.resolve(__dirname, '../../..');
const envFile = path.join(root, 'artifacts/strato-php-preview/preview.env');
const secret = readFileSync(envFile, 'utf8').match(/^DB_ROOT_SECRET=(.*)$/m)[1].trim();
const sql = (query) => execFileSync('docker', ['compose', '--env-file', envFile, '-f', path.join(root, 'strato-php/docker/compose.local.yaml'),
  'exec', '-T', '-e', 'MYSQL_PWD', 'mariadb', 'mariadb', '-uroot', 'happyalmere', '-e', query], { env: { ...process.env, MYSQL_PWD: secret } });

(async () => {
  const browser = await chromium.launch({ executablePath: process.env.A11Y_CHROMIUM_PATH || undefined });
  try {
    const page = await browser.newPage();
    const email = `browser-${Date.now()}@almere.test`;
    await page.goto(`${base}/account/register`);
    await page.fill('[name=email]', email);
    await page.fill('[name=passphrase]', 'AlmereBetaal2026Test!');
    await page.fill('[name=confirmPassphrase]', 'AlmereBetaal2026Test!');
    await page.click('main form button[type=submit]');
    await page.waitForURL('**/account');
    sql(`DELETE FROM portal_rate_limits; UPDATE users SET email_unconfirmed = 0 WHERE email = '${email}';
      UPDATE discovery_entries SET owner_user_id = (SELECT id FROM users WHERE email = '${email}'), owner_verified_at = UTC_TIMESTAMP(), partner_tier = 'free', partner_until = NULL WHERE slug = 'almeerderstrand'`);

    const checkout = /^http:\/\/127\.0\.0\.1:8090\/checkout\/tr_/;
    await page.goto(`${base}/portal/partner?slug=almeerderstrand`);
    await page.fill('#billingName', 'Strandpaviljoen Test');
    await page.fill('#billingStreet', 'Strandweg 1');
    await page.fill('#billingCity', '1361 AA Almere');
    await page.check('[name=acceptTerms]');
    await page.click('main form.stack-form button[type=submit]');
    await page.waitForURL(checkout, { timeout: 10000 });
    console.log('  [PASS] The order form opens the checkout in Chromium');

    await page.goto(`${base}/portal`);
    await page.click('form[action$="/betalen"] button');
    await page.waitForURL(checkout, { timeout: 10000 });
    console.log('  [PASS] "Nu betalen" opens the checkout in Chromium');
  } finally {
    await browser.close();
  }
})().catch((error) => {
  console.error(error);
  process.exit(1);
});
