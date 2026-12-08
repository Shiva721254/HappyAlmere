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
  ['/agenda', 'nl'], ['/wijk/almere-poort', 'nl'], ['/gids/nieuw-in-almere', 'nl'], ['/over', 'nl'],
  ['/privacy', 'nl'], ['/ondernemers', 'nl'], ['/account/login', 'nl'], ['/account/register', 'nl'],
  ['/', 'en'], ['/events', 'en'], ['/about', 'en'], ['/typen', 'nl'], ['/typing', 'en'],
];
const adminPages = ['/admin/systeem', '/admin/plekken/nieuw', '/admin/agenda', '/admin/statistieken', '/admin/plekken', '/admin/moderatie', '/admin/partners', '/account', '/portal'];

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

    // Typing practice works under the real CSP (no bypassCSP): the first-party script must run,
    // live stats must update, and the browser must report no CSP violation.
    {
      const tctx = await browser.newContext();
      const tpage = await tctx.newPage();
      const cspErrors = [];
      tpage.on('console', (m) => { if (/Content Security Policy|Refused to/i.test(m.text())) cspErrors.push(m.text()); });
      await tpage.goto(origin('nl') + '/typen', { waitUntil: 'load' });
      const visible = await tpage.isVisible('#typing-app');
      if (visible) pass('Typing practice script runs under the page CSP (app visible)'); else fail('Typing practice app stays hidden: script blocked?');
      if (visible) {
        const first = await tpage.evaluate(() => document.getElementById('typing-text').textContent.slice(0, 10));
        await tpage.click('#typing-input');
        await tpage.keyboard.type(first.slice(0, 5) + '#');
        await tpage.waitForTimeout(1500);
        const stats = await tpage.evaluate(() => ({
          ok: document.querySelectorAll('#typing-text .tc-ok').length,
          bad: document.querySelectorAll('#typing-text .tc-bad').length,
          errors: document.getElementById('typing-errors').textContent,
          time: document.getElementById('typing-time').textContent,
        }));
        if (stats.ok === 5 && stats.bad === 1 && stats.errors === '1') pass('Typing practice marks correct and wrong characters and counts mistakes');
        else fail(`Typing practice highlight/score wrong: ${JSON.stringify(stats)}`);
        if (Number(stats.time) < 60) pass('Typing practice timer starts on the first key'); else fail(`Typing timer did not start (${stats.time})`);
      }
      if (visible) {
        await tpage.evaluate(() => { document.querySelector('input[name="duration"][value="30"]').click(); });
        const text = await tpage.evaluate(() => document.getElementById('typing-text').textContent);
        await tpage.click('#typing-input');
        await tpage.keyboard.type(text.slice(0, 60), { delay: 20 });
        await tpage.waitForTimeout(31000);
        const earned = await tpage.$$eval('#typing-badges .is-earned', (a) => a.length);
        if (earned >= 1) pass(`Kids corner marks earned speed badges after a round (${earned})`); else fail('Kids corner did not mark any badge after a fast round');
      }
      if (cspErrors.length === 0) pass('No CSP violations on /typen'); else fail(`CSP violations on /typen: ${cspErrors.join(' | ')}`);
      await tctx.close();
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
