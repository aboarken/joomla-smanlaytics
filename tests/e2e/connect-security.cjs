/**
 * Security regression tests for the findings of the Phase 7 review (stub platform, test fixtures only).
 *
 * Environment: as for oauth-flow.cjs.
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
  const login = async () => {
    const context = await browser.newContext({ ignoreHTTPSErrors: true });
    const page = await context.newPage();
    await page.goto(admin);
    await page.fill('#mod-login-username', 'admin');
    await page.fill('#mod-login-password', process.env.JOOMLA_PASS);
    await Promise.all([page.waitForNavigation(), page.click('#btn-login-submit')]);
    return page;
  };
  const message = async (page) => (await page.locator('#system-message-container').innerText().catch(() => '')).replace(/\s+/g, ' ');

  const page = await login();
  const other = await login();

  const stubPage = await page.context().newPage();
  await stubPage.goto('https://oauthstub.test/control.php?op=reset');
  await stubPage.close();
  for (const t of ['accounts', 'connections', 'tokens', 'platforms']) {
    sql(`DELETE FROM ${P}smanlaytics_${t}`);
  }

  const connect = async (p, user) => {
    await p.goto(`${admin}?option=com_smanlaytics&view=connect`);
    await Promise.all([p.waitForNavigation(), p.locator('.card', { hasText: 'Stub Platform' }).locator('button[type=submit]').click()]);
    await p.waitForSelector('#stub-consent');
    await Promise.all([p.waitForNavigation(), p.click(`#approve-${user}`)]);
  };

  let selectUrl = '';
  await check('Set up: credentials saved, user1 signs in and reaches the selection page', async () => {
    await page.goto(`${admin}?option=com_smanlaytics&view=platforms`);
    await Promise.all([page.waitForNavigation(), page.locator('#platformsList tbody tr', { hasText: 'Stub Platform' }).locator('a', { hasText: 'Configure' }).click()]);
    await page.fill('#jform_client_id', 'stub-client-id');
    await page.fill('#jform_client_secret', 'stub-client-secret-DO-NOT-LEAK');
    await page.check('#jform_enabled1');
    await Promise.all([page.waitForNavigation(), page.evaluate(() => window.Joomla.submitbutton('platform.save'))]);
    await connect(page, 'user1');
    selectUrl = page.url();
    assert.match(selectUrl, /layout=select&connection=\d+/);
  });

  const connectionId = () => Number(new URL(selectUrl).searchParams.get('connection'));

  await check('Another administrator session cannot see the account selection', async () => {
    const r = await other.goto(selectUrl);
    assert.equal(r.status(), 403);
    assert.doesNotMatch(await other.content(), /Stub Page A/);
  });

  await check('Another session cannot confirm or discard the selection', async () => {
    await other.goto(`${admin}?option=com_smanlaytics&view=accounts`);
    const csrf = await other.evaluate(() => window.Joomla.getOptions('csrf.token'));
    const pendingId = one(`SELECT id FROM ${P}smanlaytics_accounts WHERE external_id = 'stubuser1-acct-A'`);
    await other.request.post(admin, { form: { option: 'com_smanlaytics', task: 'oauth.confirm', connection: String(connectionId()), 'cid[]': pendingId, [csrf]: '1' } });
    assert.equal(one(`SELECT COUNT(*) FROM ${P}smanlaytics_accounts WHERE status = 'pending'`), '2');
    await other.request.post(admin, { form: { option: 'com_smanlaytics', task: 'oauth.confirm', connection: String(connectionId()), [csrf]: '1' } });
    assert.equal(one(`SELECT COUNT(*) FROM ${P}smanlaytics_accounts WHERE status = 'pending'`), '2', 'pending accounts were discarded by another session');
    assert.equal(one(`SELECT COUNT(*) FROM ${P}smanlaytics_connections`), '1', 'the connection was removed by another session');
  });

  await check('A pending account cannot be activated with Test Connection', async () => {
    await other.goto(`${admin}?option=com_smanlaytics&view=accounts`);
    const csrf = await other.evaluate(() => window.Joomla.getOptions('csrf.token'));
    const pendingId = one(`SELECT id FROM ${P}smanlaytics_accounts WHERE external_id = 'stubuser1-acct-A'`);
    await other.request.post(admin, { form: { option: 'com_smanlaytics', task: 'accounts.test', 'cid[]': pendingId, [csrf]: '1' } });
    assert.equal(one(`SELECT status FROM ${P}smanlaytics_accounts WHERE id = ${pendingId}`), 'pending');
  });

  await check('The session that signed in can still choose its accounts', async () => {
    await page.goto(selectUrl);
    await page.locator('#pendingList tbody tr', { hasText: 'Stub Page A' }).locator('input[name="cid[]"]').check();
    await Promise.all([page.waitForNavigation(), page.click('button:has-text("Add Selected Accounts")')]);
    assert.match(await message(page), /1 account connected/);
    // Confirming once ends the permission: replaying the confirm is refused.
    await page.goto(`${admin}?option=com_smanlaytics&view=accounts`);
    const csrf = await page.evaluate(() => window.Joomla.getOptions('csrf.token'));
    await page.request.post(admin, { form: { option: 'com_smanlaytics', task: 'oauth.confirm', connection: String(connectionId()), [csrf]: '1' } });
    assert.equal(one(`SELECT COUNT(*) FROM ${P}smanlaytics_accounts WHERE status = 'active'`), '1');
  });

  await check('Connecting with another platform login does not take over an account of a working authorization', async () => {
    // Make user1's page visible to user2 as well (same external id), as when two people manage one page.
    const accountId = one(`SELECT id FROM ${P}smanlaytics_accounts WHERE status = 'active'`);
    const before = one(`SELECT connection_id FROM ${P}smanlaytics_accounts WHERE id = ${accountId}`);
    sql(`UPDATE ${P}smanlaytics_accounts SET external_id = 'stubuser2-acct-A' WHERE id = ${accountId}`);
    await connect(other, 'user2');
    assert.equal(one(`SELECT connection_id FROM ${P}smanlaytics_accounts WHERE id = ${accountId}`), before, 'the account moved to the other login');
    assert.equal(one(`SELECT status FROM ${P}smanlaytics_accounts WHERE id = ${accountId}`), 'active');
    assert.equal(one(`SELECT COUNT(*) FROM ${P}smanlaytics_connections WHERE id = ${before}`), '1', 'the original authorization was removed');
    assert.ok(Number(one(`SELECT COUNT(*) FROM ${P}smanlaytics_tokens WHERE connection_id = ${before}`)) >= 1, 'tokens of the original authorization were deleted');
  });

  await check('An account of a broken authorization can be recovered with another login', async () => {
    const accountId = one(`SELECT id FROM ${P}smanlaytics_accounts WHERE external_id = 'stubuser2-acct-A'`);
    const before = one(`SELECT connection_id FROM ${P}smanlaytics_accounts WHERE id = ${accountId}`);
    sql(`UPDATE ${P}smanlaytics_connections SET status = 'reauth_required' WHERE id = ${before}`);
    await connect(other, 'user2');
    assert.notEqual(one(`SELECT connection_id FROM ${P}smanlaytics_accounts WHERE id = ${accountId}`), before);
    assert.equal(one(`SELECT status FROM ${P}smanlaytics_accounts WHERE id = ${accountId}`), 'active');
  });

  await check('Edit forms cannot be opened with layout "_:edit" without the edit task', async () => {
    const platformId = one(`SELECT id FROM ${P}smanlaytics_platforms`);
    const r = await page.goto(`${admin}?option=com_smanlaytics&view=platform&layout=_:edit&id=${platformId}`);
    assert.doesNotMatch(await page.content(), /jform_client_id/);
    assert.ok(r.status() === 200 || r.status() === 403);
  });

  await check('Helper methods of the export controller are not routable tasks', async () => {
    const r = await page.request.get(`${admin}?option=com_smanlaytics&task=export.reportFilter`);
    assert.notEqual(r.status(), 200);
  });

  // Clean up.
  for (const t of ['accounts', 'connections', 'tokens']) {
    sql(`DELETE FROM ${P}smanlaytics_${t}`);
  }
  sql(`DELETE FROM ${P}smanlaytics_platforms WHERE provider = 'stubprovider'`);

  await browser.close();
  const failed = results.filter(([s]) => s === 'FAIL').length;
  console.log(`\n${results.length - failed} passed, ${failed} failed`);
  process.exit(failed ? 1 : 0);
})();
