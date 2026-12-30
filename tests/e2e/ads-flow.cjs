/**
 * End-to-end test of the Organic and Paid screen, the advertising report and the separation of ads
 * from organic data. Rows are inserted directly; all values are FIXTURE values, not real analytics.
 * Existing analytics data of the test site is deleted.
 *
 * Environment: JOOMLA_URL, JOOMLA_PASS, DB_EXEC, DB_PREFIX; SHOTS (optional) for screenshots.
 */
'use strict';

const assert = require('node:assert/strict');
const { execSync } = require('node:child_process');
const { chromium } = require('playwright');

const admin = `${(process.env.JOOMLA_URL || 'http://localhost:8080').replace(/\/$/, '')}/administrator/index.php`;
const P = `${process.env.DB_PREFIX || 'joom_'}smanlaytics_`;
const sql = (q) => execSync(`${process.env.DB_EXEC} ${JSON.stringify(q)}`, { encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore'] })
  .split('\n').map((l) => l.trim()).filter(Boolean);
const day = (offset) => new Date(Date.now() + offset * 86400000).toISOString().slice(0, 10);
const NOW = '2026-01-01 00:00:00';
const TABLES = ['accounts', 'connections', 'tokens', 'metrics_daily', 'posts', 'post_metrics', 'audience', 'sync_jobs', 'reports'];

let step = 0;
let failed = 0;
const check = async (name, fn) => {
  step += 1;
  try {
    await fn();
    console.log(`ok   ${step}. ${name}`);
  } catch (e) {
    failed += 1;
    console.log(`FAIL ${step}. ${name}\n       ${String(e.message).split('\n').slice(0, 6).join('\n       ')}`);
  }
};

const account = (id, provider, network, name, currency) => sql(`INSERT INTO ${P}accounts (id, provider, network, currency, external_id, name, status, params, created, modified) VALUES (${id}, '${provider}', '${network}', '${currency}', 'fixture-${id}', '${name}', 'active', '{}', '${NOW}', '${NOW}')`);
const metric = (id, offset, key, value, origin) => sql(`INSERT INTO ${P}metrics_daily (account_id, metric_date, metric_key, value, kind, origin, source_metric, fetched_at) VALUES (${id}, '${day(offset)}', '${key}', ${value}, 'counter', '${origin}', 'fixture', '${NOW}')`);

(async () => {
  for (const t of TABLES) sql(`DELETE FROM ${P}${t}`);

  // One organic Page; three ad accounts, two in USD and one in EUR.
  account(901, 'facebook', 'facebook', 'Fixture Page', '');
  account(902, 'snapchat', 'facebook', 'Fixture Ads <b>USD</b>', 'USD');
  account(903, 'snapchat', 'instagram', 'Fixture Ads USD 2', 'USD');
  account(904, 'snapchat', 'instagram', 'Fixture Ads EUR', 'EUR');
  for (const offset of [-2, -3]) {
    metric(901, offset, 'core.impressions', 5000, 'organic');
    metric(902, offset, 'core.impressions', 10000, 'paid');
    metric(902, offset, 'core.clicks', 100, 'paid');
    metric(902, offset, 'ads.spend', 50, 'paid');
    // Account 903 reports no clicks: it must not distort CTR and CPC.
    metric(903, offset, 'core.impressions', 10000, 'paid');
    metric(903, offset, 'ads.spend', 30, 'paid');
    metric(904, offset, 'ads.spend', 7.5, 'paid');
  }
  sql(`INSERT INTO ${P}posts (id, account_id, external_id, post_type, title, published_at) VALUES (901, 901, 'p1', 'post', 'Fixture post', '${day(-3)} 10:00:00')`);
  sql(`INSERT INTO ${P}posts (id, account_id, external_id, post_type, title, published_at) VALUES (902, 902, 'c1', 'campaign', 'Fixture campaign', '${day(-200)} 10:00:00')`);
  sql(`INSERT INTO ${P}posts (id, account_id, external_id, post_type, title, published_at) VALUES (903, 902, 'c2', 'campaign', 'Fixture new campaign', '${day(-3)} 10:00:00')`);
  for (const [post, date, key, value] of [[901, -1, 'core.impressions', 40], [902, -2, 'ads.spend', 900], [902, -1, 'ads.spend', 1000], [902, -1, 'core.impressions', 200000], [903, -1, 'core.impressions', 999999]]) {
    sql(`INSERT INTO ${P}post_metrics (post_id, capture_date, metric_key, value) VALUES (${post}, '${day(date)}', '${key}', ${value})`);
  }

  const browser = await chromium.launch();
  const page = await browser.newPage({ viewport: { width: 1400, height: 1000 } });
  const errors = [];
  page.on('pageerror', (e) => errors.push(String(e)));
  await page.goto(admin);
  await page.fill('#mod-login-username', 'admin');
  await page.fill('#mod-login-password', process.env.JOOMLA_PASS);
  await Promise.all([page.waitForNavigation(), page.click('#btn-login-submit')]);
  await page.goto(`${admin}?option=com_cache&view=cache`);

  const open = (view, query = '') => page.goto(`${admin}?option=com_smanlaytics&view=${view}&preset=last7&provider=&account=0&paid_sent=1${query}`);
  const row = async (table, text) => (await page.locator(`#${table} tbody tr`, { hasText: text }).first().locator('th,td').allInnerTexts()).map((t) => t.replace(/\s+/g, ' ').trim());

  await check('Organic and paid stand side by side per platform, never added', async () => {
    await open('ads');
    assert.deepEqual((await row('adsCompare', 'Facebook')).slice(0, 5), ['Facebook Pages', '10,000', '20,000', '—', '200']);
  });
  if (process.env.SHOTS) await page.screenshot({ path: `${process.env.SHOTS}/ads.png`, fullPage: true });
  await check('Spend is totalled per currency; rates use only accounts that report both parts', async () => {
    assert.deepEqual(await row('adsCurrency', 'USD'), ['USD', '2', '160.00 USD', '40,000', '200', '1.00 %', '0.50 USD', '4.00 USD', '—']);
    assert.deepEqual((await row('adsCurrency', 'EUR')).slice(0, 4), ['EUR', '1', '15.00 EUR', '—']);
  });
  await check('With two currencies the spend chart has one line per account, named with its currency', async () => {
    const spec = await page.evaluate(() => window.Joomla.getOptions('com_smanlaytics.charts')['ads-spend']);
    assert.equal(spec.datasets.length, 3);
    assert.ok(spec.datasets.some((d) => d.label.endsWith('(EUR)')));
  });
  await check('Campaigns show their latest lifetime totals, also when older than 90 days', async () => {
    assert.deepEqual((await row('adsCampaigns', 'Fixture campaign')).slice(3, 6), ['Since start', '1,000.00 USD', '200,000']);
  });
  await check('Account names are escaped', async () => {
    assert.equal(await page.locator('#adsAccounts b').count(), 0);
  });
  await check('The platform filter covers a platform\'s organic and ad accounts', async () => {
    await open('ads', '&provider=facebook');
    assert.equal(await page.locator('#adsCompare tbody tr').count(), 1);
    assert.equal(await page.locator('#adsAccounts tbody tr').count(), 1);
    await open('ads');
  });
  await check('Dashboard: organic totals leave out ads, and campaigns are not among the top posts', async () => {
    await open('dashboard');
    assert.equal((await page.locator('.smanlaytics-kpi[data-metric="core.impressions"] .smanlaytics-stat__value').innerText()).trim(), '10,000');
    const top = await page.locator('#topPosts').innerText();
    assert.match(top, /Fixture post/);
    assert.doesNotMatch(top, /campaign/);
  });
  await check('Content Performance does not list campaigns', async () => {
    await page.goto(`${admin}?option=com_smanlaytics&view=posts`);
    assert.doesNotMatch(await page.locator('#postsList').innerText(), /campaign/i);
  });
  await check('The "Organic and paid" report shows the same figures', async () => {
    await page.goto(`${admin}?option=com_smanlaytics&task=report.add`);
    await page.fill('#jform_title', 'Fixture ads report');
    await page.selectOption('#jform_report_type', 'advertising');
    await page.selectOption('#jform_period', 'weekly');
    await Promise.all([page.waitForNavigation(), page.evaluate(() => window.Joomla.submitbutton('report.save'))]);
    const id = sql(`SELECT id FROM ${P}reports ORDER BY id DESC LIMIT 1`)[0];
    await page.goto(`${admin}?option=com_smanlaytics&view=report&layout=print&id=${id}`);
    const text = (await page.locator('body').innerText()).replace(/\s+/g, ' ');
    assert.match(text, /USD 2 160 40,000 200 1\.00 %/);
    assert.match(text, /Paid \(advertising\) data included\./);
    assert.doesNotMatch(text, /Organic data only\./);
  });
  await check('A "last 90 days" total is a dash when the last synchronisation got none', async () => {
    account(905, 'pinterestads', 'pinterest', 'Fixture Ads Pinterest', 'USD');
    sql(`UPDATE ${P}accounts SET params = '{\\"campaign_days\\":90}', last_success_at = '${day(0)} 00:00:00' WHERE id = 905`);
    for (const [id, ext, title, captured] of [[905, 'pc1', 'Fixture running', 0], [906, 'pc2', 'Fixture stopped', -5]]) {
      sql(`INSERT INTO ${P}posts (id, account_id, external_id, post_type, title, published_at) VALUES (${id}, 905, '${ext}', 'campaign', '${title}', '${day(-150)} 10:00:00')`);
      sql(`INSERT INTO ${P}post_metrics (post_id, capture_date, metric_key, value) VALUES (${id}, '${day(captured)}', 'ads.spend', 12)`);
    }
    await page.request.post(admin, { form: { option: 'com_cache', task: 'deleteAll', [await page.evaluate(() => window.Joomla.getOptions('csrf.token'))]: '1' } });
    await open('ads');
    assert.deepEqual((await row('adsCampaigns', 'Fixture running')).slice(3, 5), ['Last 90 days', '12.00 USD']);
    assert.deepEqual((await row('adsCampaigns', 'Fixture stopped')).slice(3, 5), ['Last 90 days', '—']);
  });
  await check('No browser errors', async () => assert.deepEqual(errors, []));

  await browser.close();
  if (process.env.KEEP !== '1') for (const t of TABLES) sql(`DELETE FROM ${P}${t}`);
  console.log(`${step - failed} passed, ${failed} failed`);
  process.exit(failed ? 1 : 0);
})();
