/**
 * End-to-end test of the analytics screens, exports and reports (Phase 6) against data collected
 * from the stub platform. All values are FIXTURE values: impressions = 1000 + day of month,
 * engagements = day of month (missing on the 15th), followers 4321 per account.
 *
 * Environment: as for sync-flow.cjs. Screenshots go to SHOTS (optional).
 */
'use strict';

const assert = require('node:assert/strict');
const { execSync } = require('node:child_process');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { chromium } = require('playwright');

const base = (process.env.JOOMLA_URL || 'http://localhost:8080').replace(/\/$/, '');
const admin = `${base}/administrator/index.php`;
const P = process.env.DB_PREFIX || 'joom_';
const SHOTS = process.env.SHOTS || '';

const sql = (statement) => execSync(`${process.env.DB_EXEC} ${JSON.stringify(statement)}`, { encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore'] })
  .split('\n').map((l) => l.trim()).filter((l) => l && !l.startsWith('mysql:'));
const one = (statement) => sql(statement)[0];

let step = 0;
const results = [];
const check = async (name, fn) => {
  step += 1;
  try {
    await fn();
    results.push(['ok  ', name]);
    console.log(`ok   ${step}. ${name}`);
  } catch (e) {
    results.push(['FAIL', name]);
    console.log(`FAIL ${step}. ${name}\n       ${String(e.message).split('\n').slice(0, 6).join('\n       ')}`);
  }
};

const utcDate = (offsetDays) => new Date(Date.now() + offsetDays * 86400000).toISOString().slice(0, 10);
const range = (from, to) => Array.from({ length: to - from + 1 }, (_, i) => utcDate(from + i));
const dayOf = (d) => Number(d.slice(8));
const fmt = (n) => n.toLocaleString('en-GB');

(async () => {
  const proxyServer = process.env.HTTPS_PROXY || process.env.https_proxy;
  const browser = await chromium.launch({
    args: [`--host-resolver-rules=MAP oauthstub.test:443 ${process.env.STUB_ADDR || '127.0.0.1:8443'}`],
    ...(proxyServer ? { proxy: { server: proxyServer, bypass: 'oauthstub.test,localhost,127.0.0.1' } } : {}),
  });
  const context = await browser.newContext({ ignoreHTTPSErrors: true, viewport: { width: 1400, height: 1000 }, acceptDownloads: true });
  const page = await context.newPage();
  const consoleErrors = [];
  page.on('console', (m) => { if (m.type() === 'error') consoleErrors.push(m.text()); });
  page.on('pageerror', (e) => consoleErrors.push(String(e)));

  await page.goto(admin);
  await page.fill('#mod-login-username', 'admin');
  await page.fill('#mod-login-password', process.env.JOOMLA_PASS);
  await Promise.all([page.waitForNavigation(), page.click('#btn-login-submit')]);

  const stub = async (query) => {
    const p = await context.newPage();
    await p.goto(`https://oauthstub.test/control.php?${query}`);
    const json = JSON.parse(await p.locator('body').innerText());
    await p.close();
    return json;
  };
  const text = async (selector) => (await page.locator(selector).innerText()).replace(/\s+/g, ' ');
  const kpi = async (metric) => (await page.locator(`.smanlaytics-kpi[data-metric="${metric}"] .smanlaytics-stat__value`).innerText()).trim();
  const kpiNote = async (metric) => (await page.locator(`.smanlaytics-kpi[data-metric="${metric}"]`).innerText()).replace(/\s+/g, ' ');
  const chartSpec = async (id) => page.evaluate((key) => (window.Joomla.getOptions('com_smanlaytics.charts') || {})[key], id);
  const dashboard = async (query = '') => page.goto(`${admin}?option=com_smanlaytics&view=dashboard${query}`);

  // Clean start, credentials, two accounts, one sync.
  await stub('op=reset');
  for (const t of ['accounts', 'connections', 'tokens', 'metrics_daily', 'posts', 'post_metrics', 'audience', 'sync_jobs', 'rate_limits', 'platforms', 'reports']) {
    sql(`DELETE FROM ${P}smanlaytics_${t}`);
  }

  await check('Set up: two stub accounts connected and synchronised', async () => {
    await page.goto(`${admin}?option=com_smanlaytics&view=platforms`);
    await Promise.all([page.waitForNavigation(), page.locator('#platformsList tbody tr', { hasText: 'Stub Platform' }).locator('button', { hasText: 'Configure' }).click()]);
    await page.fill('#jform_client_id', 'stub-client-id');
    await page.fill('#jform_client_secret', 'stub-client-secret-DO-NOT-LEAK');
    await page.check('#jform_enabled1');
    await Promise.all([page.waitForNavigation(), page.evaluate(() => window.Joomla.submitbutton('platform.save'))]);
    await page.goto(`${admin}?option=com_smanlaytics&view=connect`);
    await Promise.all([page.waitForNavigation(), page.locator('.card', { hasText: 'Stub Platform' }).locator('button.btn-success').click()]);
    await page.waitForSelector('#stub-consent');
    await Promise.all([page.waitForNavigation(), page.click('#approve-user1')]);
    await page.locator('#pendingList input[name="cid[]"]').first().check();
    await page.locator('#pendingList input[name="cid[]"]').nth(1).check();
    await Promise.all([page.waitForNavigation(), page.click('button:has-text("Add Selected Accounts")')]);
    await page.goto(`${admin}?option=com_smanlaytics&view=accounts`);
    await page.locator('#accountsList input[name="checkall-toggle"]').check();
    await Promise.all([page.waitForNavigation(), page.evaluate(() => window.Joomla.submitbutton('accounts.sync'))]);
    assert.equal((await text('#system-message-container')).match(/: synchronised\./g)?.length, 2);
    // Earlier follower snapshots, as daily synchronisations would have stored them (FIXTURE values).
    for (const id of sql(`SELECT id FROM ${P}smanlaytics_accounts`)) {
      for (const [offset, value] of [[-20, 4000], [-10, 4200]]) {
        sql(`INSERT INTO ${P}smanlaytics_metrics_daily (account_id, metric_date, metric_key, value, kind, origin, source_metric, fetched_at) VALUES (${id}, '${utcDate(offset)}', 'core.followers', ${value}, 'gauge', 'organic', 'followers', '2026-01-01 00:00:00')`);
      }
    }
  });

  // Expected values for "Last 30 days" (the 30 complete days up to yesterday), two accounts.
  const last30 = range(-30, -1);
  const impressions30 = 2 * last30.reduce((s, d) => s + 1000 + dayOf(d), 0);
  const engagements30 = 2 * last30.filter((d) => dayOf(d) !== 15).reduce((s, d) => s + dayOf(d), 0);
  const imprWithEng30 = 2 * last30.reduce((s, d) => s + 1000 + dayOf(d), 0);

  await check('Dashboard: totals match the stored data and say how many accounts report them', async () => {
    await dashboard('&preset=last30&provider=&account=0&paid_sent=1');
    assert.equal(await kpi('core.impressions'), fmt(impressions30));
    assert.equal(await kpi('core.engagements'), fmt(engagements30));
    // Gauge: the value at the end of the period (day -10), not today's snapshot and not a sum over days.
    assert.equal(await kpi('core.followers'), fmt(2 * 4200));
    assert.match(await kpiNote('core.followers'), /Change in period: \+400 \(2 accounts/);
    assert.match(await kpiNote('core.impressions'), /Total · 2 of 2 accounts report this/);
    assert.match(await kpiNote('core.followers'), /Latest/);
    const rate = (engagements30 / imprWithEng30) * 100;
    assert.equal(await kpi('engagement_rate'), `${rate.toFixed(2)} %`);
    assert.match(await text('.smanlaytics-filters'), /\(30 days\)/);
    assert.match(await text('.smanlaytics-filters'), /Organic data only/);
  });

  await check('Dashboard charts get data from the page, with a legend only for several series and a table view', async () => {
    const engagements = await chartSpec('engagements');
    assert.equal(engagements.type, 'line');
    assert.equal(engagements.labels.length, 30);
    assert.equal(engagements.datasets.length, 1);
    const values = engagements.datasets[0].data;
    const fifteenth = last30.findIndex((d) => dayOf(d) === 15);
    if (fifteenth >= 0) {
      assert.equal(values[fifteenth], null, 'a day without data is a gap, not 0');
    }
    assert.equal(values[values.length - 1], 2 * dayOf(utcDate(-1)) || null);
    const bars = await chartSpec('platform-impressions');
    assert.equal(bars.horizontal, true);
    assert.deepEqual(bars.labels, ['Stub Platform (test)']);
    // Table view: same numbers as the chart.
    await page.locator('section[aria-labelledby="chart-platform-impressions-title"] summary').click();
    const table = await page.locator('section[aria-labelledby="chart-platform-impressions-title"] table').textContent();
    assert.match(table.replace(/\s+/g, ' '), new RegExp(`Stub Platform \\(test\\) ${fmt(impressions30)} 2`));
    // Followers: carried forward between snapshots, empty before the first one.
    const followers = await chartSpec('followers');
    const first = last30.indexOf(utcDate(-20));
    assert.equal(followers.datasets[0].data[first - 1], null);
    assert.equal(followers.datasets[0].data[first], 8000);
    assert.equal(followers.datasets[0].data[first + 5], 8000);
    assert.equal(followers.datasets[0].data[last30.length - 1], 8400);
    // Charts actually rendered.
    const drawn = await page.evaluate(() => [...document.querySelectorAll('canvas[data-smanlaytics-chart]')].map((c) => c.width > 0 && !!window.Chart.getChart(c)));
    assert.ok(drawn.length >= 3 && drawn.every(Boolean), `charts not rendered: ${drawn}`);
  });

  await check('Dashboard top posts: escaped titles, ranked by the latest stored value', async () => {
    const rows = await page.locator('#topPosts tbody tr').allInnerTexts();
    // Each of the two accounts has three posts.
    assert.equal(rows.length, 6);
    assert.match(rows[0], /Fixture post <b>one<\/b>[\s\S]*150/);
    assert.match(rows[1], /Fixture post <b>one<\/b>[\s\S]*150/);
    assert.match(rows[2], /Fixture post two[\s\S]*90/);
    assert.match(rows[5], /Fixture post three[\s\S]*40/);
    assert.equal(await page.locator('#topPosts b').count(), 0, 'platform HTML must not be rendered');
  });

  await check('Filters: last 7 days, one account, and the selection is kept across screens', async () => {
    const last7 = range(-7, -1);
    const accountB = one(`SELECT id FROM ${P}smanlaytics_accounts WHERE external_id = 'stubuser1-acct-B'`);
    await dashboard(`&preset=last7&account=${accountB}&paid_sent=1`);
    assert.equal(await kpi('core.impressions'), fmt(last7.reduce((s, d) => s + 1000 + dayOf(d), 0)));
    assert.match(await kpiNote('core.impressions'), /1 of 1 accounts reports this/);
    await page.goto(`${admin}?option=com_smanlaytics&view=analytics`);
    assert.equal(await page.inputValue('#smanlaytics-preset'), 'last7');
    assert.equal(await page.inputValue('#smanlaytics-account'), accountB);
  });

  await check('Custom range: editing a date switches the period to "Custom range"', async () => {
    await page.goto(`${admin}?option=com_smanlaytics&view=dashboard&account=0&preset=last30`);
    await page.fill('#smanlaytics-from', utcDate(-10));
    await page.locator('#smanlaytics-from').dispatchEvent('change');
    await page.fill('#smanlaytics-to', utcDate(-6));
    await page.locator('#smanlaytics-to').dispatchEvent('change');
    assert.equal(await page.inputValue('#smanlaytics-preset'), 'custom');
    await Promise.all([page.waitForNavigation(), page.click('.smanlaytics-filters button[type=submit]')]);
    assert.match(await text('.smanlaytics-filters'), /\(5 days\)/);
    assert.equal(await kpi('core.impressions'), fmt(2 * range(-10, -6).reduce((s, d) => s + 1000 + dayOf(d), 0)));
  });

  await check('Analytics: metric per account, missing days not counted', async () => {
    await page.goto(`${admin}?option=com_smanlaytics&view=analytics&preset=last30&account=0&metric=core.engagements&group=account`);
    const spec = await chartSpec('analytics');
    assert.equal(spec.datasets.length, 2);
    assert.notEqual(spec.datasets[0].slot, spec.datasets[1].slot, 'two accounts of one platform get different colours');
    const rows = await page.locator('#analyticsByAccount tbody tr').allInnerTexts();
    assert.equal(rows.length, 2);
    const reported = last30.filter((d) => dayOf(d) !== 15).length;
    for (const row of rows) {
      assert.match(row, new RegExp(`${fmt(engagements30 / 2)}\\s+${reported}$`));
    }
  });

  await check('Gauge metrics show the latest value, not a sum', async () => {
    await page.goto(`${admin}?option=com_smanlaytics&view=analytics&preset=last30&account=0&metric=core.followers&group=total`);
    assert.match(await text('#analyticsByAccount'), /Latest/);
    assert.match(await text('#analyticsByAccount tbody'), /4,200 2$/m);
    const spec = await chartSpec('analytics');
    assert.equal(spec.datasets.length, 1);
    assert.equal(spec.datasets[0].data[last30.length - 1], 8400);
  });

  let csvHref = '';
  await check('CSV export: every stored value of the filter, with a byte-order mark', async () => {
    await page.goto(`${admin}?option=com_smanlaytics&view=analytics&preset=last30&account=0`);
    csvHref = await page.locator('#toolbar-export-csv a, a#toolbar-export-csv, joomla-toolbar-button#toolbar-export-csv a').first().getAttribute('href').catch(() => '');
    if (!csvHref) {
      csvHref = await page.evaluate(() => [...document.querySelectorAll('a')].map((a) => a.getAttribute('href')).find((h) => h && h.includes('task=export.data') && h.includes('type=csv')));
    }
    assert.ok(csvHref, 'export link not found');
    const r = await page.request.get(new URL(csvHref, `${base}/administrator/`).href);
    assert.equal(r.status(), 200);
    assert.match(r.headers()['content-type'], /text\/csv/);
    assert.match(r.headers()['content-disposition'], /attachment; filename="smanlaytics-data-.*\.csv"/);
    const body = await r.text();
    assert.ok(body.startsWith('\uFEFF'), 'BOM');
    const lines = body.trim().split('\r\n');
    assert.match(lines[0], /"Date","Platform","Account","Metric key"/);
    const impressionRows = lines.filter((l) => l.includes('"core.impressions"'));
    assert.equal(impressionRows.length, 60);
  });

  await check('XLSX export opens as a workbook with typed numbers', async () => {
    const href = csvHref.replace('type=csv', 'type=xlsx');
    const r = await page.request.get(new URL(href, `${base}/administrator/`).href);
    assert.equal(r.status(), 200);
    const file = path.join(os.tmpdir(), `smx-${Date.now()}.xlsx`);
    fs.writeFileSync(file, await r.body());
    const out = execSync(`python3 -c "import openpyxl,sys; wb=openpyxl.load_workbook(sys.argv[1]); ws=wb['Daily data']; print(wb.sheetnames); print(ws.max_row); print(type(ws['F2'].value).__name__)" ${file}`, { encoding: 'utf8' });
    fs.unlinkSync(file);
    assert.match(out, /'Summary'/);
    assert.match(out, /'Daily data'/);
    const [, rowsLine, typeLine] = out.trim().split('\n');
    assert.ok(Number(rowsLine) > 100);
    assert.match(typeLine, /float|int/);
  });

  await check('Exports are refused without the security token', async () => {
    const r = await page.request.get(`${admin}?option=com_smanlaytics&task=export.data&type=csv`, { maxRedirects: 0 });
    const body = await r.text();
    assert.ok(!body.includes('core.impressions'), 'data was exported without a token');
  });

  let reportId = '';
  await check('Reports: create a weekly overview report', async () => {
    await page.goto(`${admin}?option=com_smanlaytics&view=reports`);
    await Promise.all([page.waitForNavigation(), page.evaluate(() => window.Joomla.submitbutton('report.add'))]);
    await page.fill('#jform_title', 'Weekly "overview" & <b>co</b>');
    await page.selectOption('#jform_report_type', 'overview');
    await page.selectOption('#jform_period', 'weekly');
    await Promise.all([page.waitForNavigation(), page.evaluate(() => window.Joomla.submitbutton('report.save'))]);
    assert.match(await text('#system-message-container'), /Report saved/);
    reportId = one(`SELECT id FROM ${P}smanlaytics_reports`);
    const row = await text('#reportsList tbody tr');
    // Joomla's string filter removes the tags; quotes and & are kept and escaped on output.
    assert.match(row, /Weekly "overview" & co/);
    assert.match(row, /Weekly \(last 7 days\)/);
  });

  await check('Report view: summary for the last 7 days, charts, print button', async () => {
    // Platform text that a spreadsheet would run as a formula (checked in the exports below).
    sql(`UPDATE ${P}smanlaytics_posts SET title = '=HYPERLINK("https://evil.example","x")' WHERE external_id = 'p1'`);
    await page.goto(`${admin}?option=com_smanlaytics&view=reports`);
    await Promise.all([page.waitForNavigation(), page.locator('#reportsList').getByRole('link', { name: 'View', exact: true }).click()]);
    const body = await text('.smanlaytics-report');
    assert.match(body, /Weekly "overview" & co/);
    const last7 = range(-7, -1);
    assert.match(body, new RegExp(`Impressions Total ${fmt(2 * last7.reduce((s, d) => s + 1000 + dayOf(d), 0))} 2 / 2`));
    assert.match(body, /By platform/);
    assert.match(body, /=HYPERLINK\("https:\/\/evil\.example","x"\)/, 'shown as text on the page');
    assert.ok(await page.locator('[data-smanlaytics-print]').isVisible());
    assert.ok((await page.locator('canvas[data-smanlaytics-chart]').count()) >= 1);
  });

  await check('Report CSV neutralises formulas in platform text; XLSX has one sheet per table', async () => {
    const href = await page.evaluate(() => [...document.querySelectorAll('a')].map((a) => a.getAttribute('href')).find((h) => h && h.includes('task=export.report') && h.includes('type=csv')));
    let r = await page.request.get(new URL(href, `${base}/administrator/`).href);
    const csv = await r.text();
    assert.match(csv, /"Weekly ""overview"" & co"/);
    assert.match(csv, /"'=HYPERLINK\(""https:\/\/evil\.example"",""x""\)"/);
    assert.doesNotMatch(csv, /(^|,)"=HYPERLINK/m);
    r = await page.request.get(new URL(href.replace('type=csv', 'type=xlsx'), `${base}/administrator/`).href);
    const file = path.join(os.tmpdir(), `smr-${Date.now()}.xlsx`);
    fs.writeFileSync(file, await r.body());
    const out = execSync(`python3 -c "import openpyxl,sys; wb=openpyxl.load_workbook(sys.argv[1]); print(len(wb.sheetnames)); print(any(c.data_type=='f' for ws in wb for row in ws.iter_rows() for c in row))" ${file}`, { encoding: 'utf8' });
    fs.unlinkSync(file);
    assert.deepEqual(out.trim().split('\n'), ['3', 'False']);
  });
  sql(`UPDATE ${P}smanlaytics_posts SET title = 'Fixture post <b>one</b>' WHERE external_id = 'p1'`);

  await check('Content Performance: latest metrics as columns and ranking by a metric', async () => {
    await page.goto(`${admin}?option=com_smanlaytics&view=posts&filter[rank_by]=core.reactions&list[fullordering]=p.title ASC`);
    const headers = await text('#j-main-container thead');
    assert.match(headers, /Video views/);
    assert.match(headers, /Likes and reactions/);
    const rows = await page.locator('#j-main-container tbody tr').allInnerTexts();
    assert.equal(rows.length, 6);
    assert.match(rows[0], /Fixture post <b>one<\/b>[\s\S]*150\s+15/);
    assert.match(rows[1], /Fixture post <b>one<\/b>/);
    assert.match(rows[5], /Fixture post three[\s\S]*40\s+4/);
  });

  await check('Audience: per-account breakdown with chart and table', async () => {
    await page.goto(`${admin}?option=com_smanlaytics&view=audience&preset=last30&account=0`);
    assert.equal(await page.locator('h2.h4').count(), 2);
    const specs = await page.evaluate(() => Object.values(window.Joomla.getOptions('com_smanlaytics.charts') || {}));
    assert.equal(specs.length, 2);
    assert.deepEqual(specs[0].labels, ['DE', 'FR']);
    assert.deepEqual(specs[0].datasets[0].data, [60, 40]);
    assert.match(await text('#j-main-container, #content'), /Country/);
  });

  await check('Results are cached and refreshed when a synchronisation stores new data', async () => {
    await dashboard('&preset=last30&account=0');
    const before = await kpi('core.impressions');
    const day = utcDate(-5);
    sql(`UPDATE ${P}smanlaytics_metrics_daily SET value = value + 1000000 WHERE metric_key = 'core.impressions' AND metric_date = '${day}'`);
    await dashboard('&preset=last30&account=0');
    assert.equal(await kpi('core.impressions'), before, 'cached value expected');
    // Sync rewrites the trailing days and clears the cache; day -5 keeps the edited value.
    await page.goto(`${admin}?option=com_smanlaytics&view=accounts`);
    await page.locator('#accountsList input[name="checkall-toggle"]').check();
    await Promise.all([page.waitForNavigation(), page.evaluate(() => window.Joomla.submitbutton('accounts.sync'))]);
    await dashboard('&preset=last30&account=0');
    assert.equal(await kpi('core.impressions'), fmt(impressions30 + 2000000));
    sql(`UPDATE ${P}smanlaytics_metrics_daily SET value = value - 1000000 WHERE metric_key = 'core.impressions' AND metric_date = '${day}'`);
  });

  await check('Dark mode: charts redraw with the dark palette', async () => {
    await dashboard('&preset=last30&account=0');
    const light = await page.evaluate(() => window.Chart.getChart(document.querySelector('canvas[data-smanlaytics-chart="engagements"]')).data.datasets[0].borderColor);
    if (SHOTS) {
      await page.screenshot({ path: path.join(SHOTS, 'dashboard-light.png'), fullPage: true });
    }
    await page.evaluate(() => document.documentElement.setAttribute('data-color-scheme', 'dark'));
    await page.waitForTimeout(300);
    const dark = await page.evaluate(() => window.Chart.getChart(document.querySelector('canvas[data-smanlaytics-chart="engagements"]')).data.datasets[0].borderColor);
    assert.equal(light, '#257de0');
    assert.equal(dark, '#338ced');
    if (SHOTS) {
      await page.screenshot({ path: path.join(SHOTS, 'dashboard-dark.png'), fullPage: true });
    }
  });

  await check('No browser console errors on the analytics screens', async () => {
    assert.deepEqual(consoleErrors, []);
  });

  // Clean up (KEEP=1 leaves the data for manual inspection).
  if (process.env.KEEP) {
    await browser.close();
    process.exit(0);
  }
  await page.goto(`${admin}?option=com_smanlaytics&view=accounts`);
  await page.locator('#accountsList input[name="checkall-toggle"]').check();
  page.once('dialog', (d) => d.accept());
  await Promise.all([page.waitForNavigation(), page.evaluate(() => window.Joomla.submitbutton('accounts.delete'))]);
  sql(`DELETE FROM ${P}smanlaytics_reports`);
  sql(`DELETE FROM ${P}smanlaytics_platforms WHERE provider = 'stubprovider'`);

  await browser.close();
  const failed = results.filter(([s]) => s === 'FAIL').length;
  console.log(`\n${results.length - failed} passed, ${failed} failed`);
  process.exit(failed ? 1 : 0);
})();
