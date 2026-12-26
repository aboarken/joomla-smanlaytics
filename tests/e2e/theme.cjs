/*
 * Looks of every screen in light and dark mode: readable text (WCAG AA contrast) and no page wider than the window.
 * Usage: JOOMLA_URL=... JOOMLA_USER=... JOOMLA_PASS=... node tests/e2e/theme.cjs [screenshot folder]
 * Only what is on the screens is checked, so run it on a site with data to include badges, tables and charts.
 */
const { chromium } = require('playwright');
const fs = require('fs');

const admin = `${process.env.JOOMLA_URL}/administrator/index.php`;
const shots = process.argv[2];
const VIEWS = ['dashboard', 'accounts', 'platforms', 'analytics', 'ads', 'posts', 'audience', 'reports', 'syncjobs', 'logs', 'diagnostics', 'connect', 'validate'];
const RUNS = [['light', 1400], ['dark', 1400], ['light', 1200], ['light', 1100], ['light', 390]];

// Runs in the page: text whose contrast with its background is below 4.5:1 (3:1 for large text).
const audit = () => {
  const cv = document.createElement('canvas'); cv.width = cv.height = 1; const cx = cv.getContext('2d', { willReadFrequently: true });
  const rgba = (c) => { cx.clearRect(0, 0, 1, 1); cx.fillStyle = c; cx.fillRect(0, 0, 1, 1); const d = cx.getImageData(0, 0, 1, 1).data; return [d[0], d[1], d[2], d[3] / 255]; };
  const over = (f, b) => [0, 1, 2].map((i) => f[i] * f[3] + b[i] * (1 - f[3])).concat(1);
  const lum = (c) => { const [r, g, b] = c.slice(0, 3).map((v) => { v /= 255; return v <= .03928 ? v / 12.92 : ((v + .055) / 1.055) ** 2.4; }); return .2126 * r + .7152 * g + .0722 * b; };
  const bg = (e) => { const s = []; for (let n = e; n; n = n.parentElement) { const c = rgba(getComputedStyle(n).backgroundColor); s.push(c); if (c[3] > .99) break; } let b = [255, 255, 255, 1]; for (const c of s.reverse()) b = over(c, b); return b; };
  const seen = {}; const w = document.createTreeWalker(document.querySelector('#wrapper') || document.body, NodeFilter.SHOW_TEXT);
  while (w.nextNode()) { const e = w.currentNode.parentElement; const t = w.currentNode.data.trim(); if (!t || !e.closest('#content, .subhead, #subhead-container') || !e.checkVisibility({ checkOpacity: true, checkVisibilityCSS: true }) || e.closest('.visually-hidden,script,style,[disabled],.disabled')) continue;
    const cs = getComputedStyle(e), b = bg(e), f = over(rgba(cs.color), b); const [x, y] = [lum(f), lum(b)].sort((p, q) => q - p); const r = (x + .05) / (y + .05); const px = parseFloat(cs.fontSize); const big = px >= 24 || (px >= 18.66 && +cs.fontWeight >= 700);
    if (r < (big ? 3 : 4.5)) { const k = `${e.tagName.toLowerCase()}.${String(e.className).trim().replace(/\s+/g, '.')} ${r.toFixed(2)} fg ${f.slice(0, 3).map(Math.round)} bg ${b.slice(0, 3).map(Math.round)}`; (seen[k] ||= []).push(t.slice(0, 30)); } }
  return Object.entries(seen).map(([k, v]) => `${k} x${v.length} "${v[0]}"`);
};

(async () => {
  const browser = await chromium.launch();
  let passed = 0;
  const failures = [];
  if (shots) fs.mkdirSync(shots, { recursive: true });

  await Promise.all(RUNS.map(async ([mode, width]) => {
    const page = await (await browser.newContext({ colorScheme: mode, viewport: { width, height: 900 } })).newPage();
    await page.goto(admin);
    await page.fill('#mod-login-username', process.env.JOOMLA_USER);
    await page.fill('#mod-login-password', process.env.JOOMLA_PASS);
    await Promise.all([page.waitForNavigation(), page.click('#btn-login-submit')]);

    for (const view of VIEWS) {
      await page.goto(`${admin}?option=com_smanlaytics&view=${view}`);
      await page.addStyleTag({ content: '.phpdebugbar{display:none!important}' });
      await page.waitForTimeout(300);
      const problems = await page.evaluate(audit);
      const scheme = await page.evaluate(() => document.documentElement.dataset.colorScheme);
      const wide = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
      if (scheme !== mode) problems.push(`expected ${mode} mode, got ${scheme}`);
      if (!page.url().includes(`view=${view}`)) problems.push(`redirected to ${page.url()}`);
      if (wide > 1) problems.push(`the page is ${wide}px wider than the window`);
      if (shots) await page.screenshot({ path: `${shots}/${view}-${mode}-${width}.png`, fullPage: true });
      if (problems.length) failures.push(`FAIL ${view} (${mode}, ${width}px)\n     ${problems.join('\n     ')}`);
      else passed++;
    }
  }));

  await browser.close();
  failures.forEach((f) => console.log(f));
  console.log(`\n${passed} passed, ${failures.length} failed`);
  process.exit(failures.length ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
