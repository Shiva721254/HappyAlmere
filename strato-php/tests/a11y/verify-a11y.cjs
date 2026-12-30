// Automated accessibility checks (G13 groundwork) for the STRATO PHP edition.
// Runs axe-core (WCAG 2.0/2.1/2.2 A + AA rules) in Chromium on the public, account and admin pages of the
// local preview, plus three keyboard checks. Automated checks find roughly a third of WCAG problems;
// they supplement, never replace, the manual keyboard and screen-reader review in
// docs/compliance/strato-php-accessibility-check.md.
//
// Usage: node verify-a11y.cjs [baseUrl]   (default http://localhost:8089)
// Env:   A11Y_ADMIN_EMAIL / A11Y_ADMIN_SECRET to include admin pages; A11Y_CHROMIUM_PATH for a local browser.
'use strict';
const { chromium } = require('playwright');
const axeSource = require('axe-core').source;

const target = new URL(process.argv[2] || 'http://localhost:8089');
// The site picks NL or EN from the host name, and browsers may not override the Host header, so the two
// production host names are mapped to the preview server inside this browser only.
const hostArgs = [`--host-resolver-rules=MAP happyalmere.nl ${target.hostname}:${target.port || 80}, MAP happyalmere.com ${target.hostname}:${target.port || 80}`];
// bypassCSP: the site's strict CSP (no inline script) would block the injected axe-core test script.
const origin = (lang) => `http://${lang === 'en' ? 'happyalmere.com' : 'happyalmere.nl'}`;
const tags = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'];
const blocking = new Set(['serious', 'critical']);

const publicPages = [
  ['/', 'nl'], ['/ontdek/kunstlinie-almere', 'nl'], ['/?q=strand', 'nl'],
  ['/kaart', 'nl'], ['/kaart?z=4&x=1090&y=925', 'nl'], ['/map', 'en'],
  ['/agenda', 'nl'], ['/wijk/almere-poort', 'nl'], ['/gids/nieuw-in-almere', 'nl'], ['/over', 'nl'],
  ['/privacy', 'nl'], ['/voorwaarden', 'nl'], ['/verantwoordelijkheid', 'nl'], ['/ondernemers', 'nl'], ['/account/login', 'nl'], ['/account/register', 'nl'], ['/account/wachtwoord-vergeten', 'nl'],
  ['/', 'en'], ['/events', 'en'], ['/about', 'en'], ['/voorwaarden', 'en'], ['/responsibility', 'en'],
];
const adminPages = ['/admin/systeem', '/admin/plekken/nieuw', '/admin/agenda', '/admin/agenda/1/bewerken', '/admin/statistieken', '/admin/plekken', '/admin/moderatie', '/admin/partners', '/account', '/account/tweestaps', '/portal'];

let failures = 0;
const warnings = [];
function pass(msg) { console.log(`  [PASS] ${msg}`); }
function fail(msg) { failures++; console.log(`  [FAIL] ${msg}`); }

async function audit(page, label) {
  await page.addScriptTag({ content: axeSource });
  const result = await page.evaluate(async (runTags) => {
    // eslint-disable-next-line no-undef
    const r = await axe.run(document, { runOnly: { type: 'tag', values: runTags }, resultTypes: ['violations'] });
    return r.violations.map((v) => ({ id: v.id, impact: v.impact, help: v.help, nodes: v.nodes.slice(0, 3).map((n) => n.target.join(' ')) , count: v.nodes.length }));
  }, tags);
  const serious = result.filter((v) => blocking.has(v.impact));
  for (const v of result.filter((x) => !blocking.has(x.impact))) warnings.push(`${label}: ${v.id} (${v.impact}) ${v.help} x${v.count}`);
  if (serious.length === 0) {
    pass(`${label}: no serious or critical WCAG A/AA violations`);
  } else {
    fail(`${label}: ${serious.length} serious/critical violation(s)`);
    for (const v of serious) console.log(`         ${v.id} (${v.impact}) ${v.help} x${v.count}: ${v.nodes.join(' | ')}`);
  }
}

// Authenticator code (RFC 6238) for the admin's two-step login.
function totp(secret) {
  const bits = [...secret].map((c) => 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'.indexOf(c).toString(2).padStart(5, '0')).join('');
  const key = Buffer.from(bits.match(/.{8}/g).map((b) => parseInt(b, 2)));
  const msg = Buffer.alloc(8);
  msg.writeBigUInt64BE(BigInt(Math.floor(Date.now() / 30000)));
  const h = require('crypto').createHmac('sha1', key).update(msg).digest();
  return String((h.readUInt32BE(h[19] & 15) & 0x7fffffff) % 1000000).padStart(6, '0');
}

(async () => {
  const launch = { args: hostArgs };
  if (process.env.A11Y_CHROMIUM_PATH) launch.executablePath = process.env.A11Y_CHROMIUM_PATH;
  const browser = await chromium.launch(launch);
  try {
    for (const [path, lang] of publicPages) {
      const context = await browser.newContext({ bypassCSP: true });
      const page = await context.newPage();
      const response = await page.goto(origin(lang) + path, { waitUntil: 'load' });
      if (!response || response.status() !== 200) { fail(`${lang} ${path}: HTTP ${response && response.status()}`); await context.close(); continue; }
      await audit(page, `${lang} ${path}`);
      await context.close();
    }

    // Keyboard checks on the home page (WCAG 2.4.1 bypass blocks, 2.4.7 focus visible).
    const kctx = await browser.newContext({ bypassCSP: true });
    const kpage = await kctx.newPage();
    await kpage.goto(origin('nl') + '/');
    await kpage.keyboard.press('Tab');
    const first = await kpage.evaluate(() => {
      const el = document.activeElement;
      const style = getComputedStyle(el);
      return { tag: el.tagName, href: el.getAttribute('href') || '', text: (el.textContent || '').trim(),
        outline: style.outlineStyle !== 'none' && parseFloat(style.outlineWidth) > 0, shadow: style.boxShadow !== 'none' };
    });
    if (first.tag === 'A' && first.href.startsWith('#')) pass(`First Tab focuses the skip link ("${first.text}")`);
    else fail(`First Tab should focus a skip link, got <${first.tag.toLowerCase()} href="${first.href}">`);
    if (first.outline || first.shadow) pass('Keyboard focus is visible on the skip link (outline or ring)');
    else fail('Keyboard focus is not visible on the skip link');
    if (first.href.startsWith('#')) {
      await kpage.keyboard.press('Enter');
      const targetExists = await kpage.evaluate((id) => !!document.getElementById(id), first.href.slice(1));
      if (targetExists) pass(`Skip link target ${first.href} exists`); else fail(`Skip link target ${first.href} is missing`);
    }
    await kctx.close();

    const email = process.env.A11Y_ADMIN_EMAIL;
    const secret = process.env.A11Y_ADMIN_SECRET;
    if (email && secret) {
      const actx = await browser.newContext({ bypassCSP: true });
      const apage = await actx.newPage();
      await apage.goto(origin('nl') + '/account/login');
      await apage.fill('input[name="email"]', email);
      await apage.fill('input[name="passphrase"]', secret);
      await Promise.all([apage.waitForNavigation(), apage.click('form[action="/account/login"] button[type="submit"]')]);
      // First admin visit: set up two-step login, auditing each of its pages on the way.
      await apage.goto(origin('nl') + '/admin/systeem');
      await audit(apage, 'signed-in /account/tweestaps (set-up)');
      const secret2 = (await apage.textContent('.setup-steps code')).replace(/ /g, '');
      await apage.fill('input[name="currentPassphrase"]', secret);
      await apage.fill('input[name="code"]', totp(secret2));
      await Promise.all([apage.waitForNavigation(), apage.click('form[action="/account/tweestaps"] button[type="submit"]')]);
      await audit(apage, 'signed-in recovery codes');
      const recovery = await apage.textContent('.recovery-codes code');
      const lctx = await browser.newContext({ bypassCSP: true });
      const lpage = await lctx.newPage();
      await lpage.goto(origin('nl') + '/account/login');
      await lpage.fill('input[name="email"]', email);
      await lpage.fill('input[name="passphrase"]', secret);
      await Promise.all([lpage.waitForNavigation(), lpage.click('form[action="/account/login"] button[type="submit"]')]);
      await audit(lpage, 'login step 2');
      await lpage.fill('input[name="code"]', recovery);
      await Promise.all([lpage.waitForNavigation(), lpage.click('form[action="/account/login/code"] button[type="submit"]')]);
      if (new URL(lpage.url()).pathname === '/account') pass('A recovery code completes the login'); else fail('Login with a recovery code');
      await lctx.close();
      // The admin claims a listing, approves the claim and proposes an edit, so the owner form and the
      // comparison table in the moderation queue are audited with real content.
      const submit = (selector) => Promise.all([apage.waitForNavigation(), apage.click(selector)]);
      const listing = 'stadslandgoed-de-kemphaan';
      await apage.goto(origin('nl') + '/portal/claim/' + listing);
      await apage.fill('#claimantRole', 'Eigenaar');
      await apage.fill('#proposedChanges', 'Claim voor de toegankelijkheidscontrole.');
      await submit(`form[action="/portal/claim/${listing}"] button[type="submit"]`);
      await apage.goto(origin('nl') + '/admin/moderatie');
      await submit('form[action*="/admin/moderatie/claim/"][action$="/goedkeuren"] button');
      await apage.goto(origin('nl') + `/portal/plek/${listing}/bewerken`);
      await audit(apage, 'signed-in owner edit form');
      await apage.fill('#openingHoursNote', 'Dagelijks 09:00-17:00');
      await submit(`form[action="/portal/plek/${listing}/bewerken"] button[type="submit"]`);
      await apage.goto(origin('nl') + `/portal/plek/${listing}/fotos`);
      const picture = await apage.evaluate(() => { const c = document.createElement('canvas'); c.width = 900; c.height = 600; c.getContext('2d').fillRect(0, 0, 900, 600); return c.toDataURL('image/jpeg'); });
      await apage.setInputFiles('#photo', { name: 'foto.jpg', mimeType: 'image/jpeg', buffer: Buffer.from(picture.split(',')[1], 'base64') });
      await apage.fill('#altText', 'Testfoto voor de toegankelijkheidscontrole');
      await apage.check('input[name="consent"]');
      await submit(`form[action="/portal/plek/${listing}/fotos"] button[type="submit"]`);
      await audit(apage, 'signed-in owner photo page');
      for (const path of adminPages) {
        const response = await apage.goto(origin('nl') + path, { waitUntil: 'load' });
        if (!response || response.status() !== 200) { fail(`signed-in ${path}: HTTP ${response && response.status()}`); continue; }
        await audit(apage, `signed-in ${path}`);
      }
      await actx.close();
    } else {
      console.log('  [SKIP] Signed-in pages (set A11Y_ADMIN_EMAIL and A11Y_ADMIN_SECRET to include them)');
    }
  } finally {
    await browser.close();
  }

  if (warnings.length) {
    console.log(`\nMinor/moderate findings to review by hand (${warnings.length}):`);
    for (const w of warnings) console.log(`  - ${w}`);
  }
  if (failures > 0) { console.log(`\n${failures} accessibility check(s) FAILED`); process.exit(1); }
  console.log('\nALL AUTOMATED ACCESSIBILITY CHECKS PASSED (manual review still required)');
})().catch((err) => { console.error(err); process.exit(1); });
