/**
 * End-to-end test of Logs and Diagnostics → Validate Integration against the stub platform
 * (test fixtures only). Environment: as for oauth-flow.cjs.
 */
'use strict';

const assert = require('node:assert/strict');
const { execSync } = require('node:child_process');
const { chromium } = require('playwright');

const base = (process.env.JOOMLA_URL || 'http://localhost:8080').replace(/\/$/, '');
const admin = `${base}/administrator/index.php`;
const P = process.env.DB_PREFIX || 'joom_';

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

(async () => {
  const proxyServer = process.env.HTTPS_PROXY || process.env.https_proxy;
  const browser = await chromium.launch({
    args: [`--host-resolver-rules=MAP oauthstub.test:443 ${process.env.STUB_ADDR || '127.0.0.1:8443'}`],
    ...(proxyServer ? { proxy: { server: proxyServer, bypass: 'oauthstub.test,localhost,127.0.0.1' } } : {}),
  });
  const context = await browser.newContext({ ignoreHTTPSErrors: true });
  const page = await context.newPage();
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
  const row = async (name) => (await page.locator('#validateSteps tbody tr', { has: page.locator('th', { hasText: new RegExp(`^${name}$`) }) }).innerText()).replace(/\s+/g, ' ');
  const validate = async () => {
    await page.goto(`${admin}?option=com_smanlaytics&view=validate`);
    await Promise.all([page.waitForNavigation(), page.click('#validate-form button[type=submit]')]);
  };

  await stub('op=reset');
  for (const t of ['accounts', 'connections', 'tokens', 'platforms']) {
    sql(`DELETE FROM ${P}smanlaytics_${t}`);
  }

  await check('Set up: account "Stub Page A" connected', async () => {
    await page.goto(`${admin}?option=com_smanlaytics&view=platforms`);
    await Promise.all([page.waitForNavigation(), page.locator('#platformsList tbody tr', { hasText: 'Stub Platform' }).locator('a', { hasText: 'Configure' }).click()]);
    await page.fill('#jform_client_id', 'stub-client-id');
    await page.fill('#jform_client_secret', 'stub-client-secret-DO-NOT-LEAK');
    await page.check('#jform_enabled1');
    await Promise.all([page.waitForNavigation(), page.evaluate(() => window.Joomla.submitbutton('platform.save'))]);
    await page.goto(`${admin}?option=com_smanlaytics&view=connect`);
    await Promise.all([page.waitForNavigation(), page.locator('.card', { hasText: 'Stub Platform' }).locator('button[type=submit]').click()]);
    await page.waitForSelector('#stub-consent');
    await Promise.all([page.waitForNavigation(), page.click('#approve-user1')]);
    await page.locator('#pendingList tbody tr', { hasText: 'Stub Page A' }).locator('input[name="cid[]"]').check();
    await Promise.all([page.waitForNavigation(), page.click('button:has-text("Add Selected Accounts")')]);
  });

  await check('The page is reachable from Diagnostics and requires a token to run', async () => {
    await page.goto(`${admin}?option=com_smanlaytics&view=diagnostics`);
    await Promise.all([page.waitForNavigation(), page.locator('#toolbar-validate a, #toolbar-validate button, a:has-text("Validate Integration")').first().click()]);
    assert.match(page.url(), /view=validate/);
    const r = await page.request.post(admin, { form: { option: 'com_smanlaytics', task: 'validate.run', account_id: '1' } });
    assert.match(await r.text(), /invalid token|security token/i);
  });

  let reportText = '';
  await check('A full run against the platform passes every step and shows the values', async () => {
    const refreshesBefore = (await stub('op=stats')).refresh_grants;
    await validate();
    for (const name of ['setup', 'token refresh', 'connection', 'current values', 'daily metrics', 'posts', 'post metrics', 'audience']) {
      assert.match(await row(name), /\bok\b/, name);
    }
    assert.equal((await stub('op=stats')).refresh_grants, refreshesBefore + 1, 'the refresh was not made at the platform');
    assert.match(await row('current values'), /core\.followers = 4321/);
    assert.match(await row('daily metrics'), /core\.impressions: \d\d-\d\d=10\d\d/);
    assert.match(await row('posts'), /2 posts on the first page; more pages: yes/);
    assert.match(await row('post metrics'), /2 of 2 posts returned metrics/);
    assert.match(await row('audience'), /country \/ share: DE=60, FR=40/);
    reportText = await page.inputValue('#validate-text');
    assert.match(reportText, /\[OK\] token refresh/);
    assert.match(reportText, /Package: \d+\.\d+\.\d+/);
  });

  await check('No token or secret appears in the page or the report', async () => {
    const tokens = (await stub('op=stats')).all_tokens;
    const html = await page.content();
    for (const t of tokens) {
      assert.ok(!html.includes(t) && !reportText.includes(t), 'a token was shown');
    }
    assert.ok(!html.includes('stub-client-secret-DO-NOT-LEAK'));
  });

  await check('A refused call fails only its step, with the platform error', async () => {
    await stub('op=fail&api=audience&status=403');
    await validate();
    assert.match(await row('audience'), /failed.*category: permission, HTTP 403/);
    assert.match(await row('daily metrics'), /\bok\b/);
    assert.equal(one(`SELECT status FROM ${P}smanlaytics_accounts WHERE external_id = 'stubuser1-acct-A'`), 'active');
  });

  await check('A rejected refresh is reported and stops the run', async () => {
    await stub('op=revoke_all');
    await validate();
    assert.match(await row('token refresh'), /failed/);
    assert.equal(await page.locator('#validateSteps tbody tr').count(), 2);
  });

  for (const t of ['accounts', 'connections', 'tokens']) {
    sql(`DELETE FROM ${P}smanlaytics_${t}`);
  }
  sql(`DELETE FROM ${P}smanlaytics_platforms WHERE provider = 'stubprovider'`);

  await browser.close();
  const failed = results.filter(([s]) => s === 'FAIL').length;
  console.log(`\n${results.length - failed} passed, ${failed} failed`);
  process.exit(failed ? 1 : 0);
})();
