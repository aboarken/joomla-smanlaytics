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

  const stub = async (query) => {
    const p = await page.context().newPage();
    await p.goto(`https://oauthstub.test/control.php?${query}`);
    const json = JSON.parse(await p.locator('body').innerText());
    await p.close();
    return json;
  };
  const csrfOf = async (p) => {
    await p.goto(`${admin}?option=com_smanlaytics&view=accounts`);
    return p.evaluate(() => window.Joomla.getOptions('csrf.token'));
  };

  const connect = async (p, user) => {
    await p.goto(`${admin}?option=com_smanlaytics&view=connect`);
    await Promise.all([p.waitForNavigation(), p.locator('.card', { hasText: 'Stub Platform' }).locator('button.btn-success').click()]);
    await p.waitForSelector('#stub-consent');
    await Promise.all([p.waitForNavigation(), p.click(`#approve-${user}`)]);
  };

  let selectUrl = '';
  await check('Set up: credentials saved, user1 signs in and reaches the selection page', async () => {
    await page.goto(`${admin}?option=com_smanlaytics&view=platforms`);
    await Promise.all([page.waitForNavigation(), page.locator('#platformsList tbody tr', { hasText: 'Stub Platform' }).locator('button', { hasText: 'Configure' }).click()]);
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

  await check('A pending account cannot be validated or opened for editing by anyone', async () => {
    const pending = one(`SELECT id FROM ${P}smanlaytics_accounts WHERE status = 'pending' ORDER BY id`);
    const calls = async () => (await stub('op=stats')).api_calls.length;
    const before = await calls();
    const token = await csrfOf(other);
    await other.request.post(`${admin}?option=com_smanlaytics&task=validate.run`, { form: { account_id: pending, [token]: '1' } });
    assert.equal(await calls(), before, 'the platform was called for a pending account');
    assert.equal(one(`SELECT status FROM ${P}smanlaytics_accounts WHERE id = ${pending}`), 'pending');
    await other.goto(`${admin}?option=com_smanlaytics&task=account.edit&id=${pending}`);
    assert.doesNotMatch(await other.content(), /jform_sync_interval_minutes/);
  });

  await check('Sync Now ignores IDs that are not accounts', async () => {
    const jobs = () => one(`SELECT COUNT(*) FROM ${P}smanlaytics_sync_jobs`);
    const before = jobs();
    const token = await csrfOf(other);
    await other.request.post(`${admin}?option=com_smanlaytics&task=accounts.sync`, { form: { 'cid[0]': '999991', 'cid[1]': '999992', [token]: '1' } });
    assert.equal(jobs(), before);
  });

  await check('A pending account cannot be edited, enabled, reauthorised or disconnected by another session', async () => {
    const pendingId = one(`SELECT id FROM ${P}smanlaytics_accounts WHERE external_id = 'stubuser1-acct-A'`);
    const row = () => sql(`SELECT status, state, name FROM ${P}smanlaytics_accounts WHERE id = ${pendingId}`).join();
    const before = row();
    const csrf = await csrfOf(other);
    for (const form of [
      { task: 'accounts.unpublish', 'cid[]': pendingId },
      { task: 'accounts.publish', 'cid[]': pendingId },
      { task: 'accounts.delete', 'cid[]': pendingId },
      { task: 'account.save', id: pendingId, 'jform[id]': pendingId, 'jform[name]': 'Changed', 'jform[state]': '0' },
    ]) {
      await other.request.post(admin, { form: { option: 'com_smanlaytics', ...form, [csrf]: '1' } });
      assert.equal(row(), before, `${form.task} changed a pending account`);
    }
    const r = await other.request.post(admin, { form: { option: 'com_smanlaytics', task: 'oauth.reauthorize', id: pendingId, [csrf]: '1' }, maxRedirects: 0 });
    assert.doesNotMatch(r.headers().location || '', /oauthstub\.test/, 'a sign-in was started for a pending account');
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

  await check('Characters that Joomla drops from the layout name do not open an edit form', async () => {
    const platformId = one(`SELECT id FROM ${P}smanlaytics_platforms`);
    for (const layout of ['ed!it', 'e%20dit', '_:ed!it', 'EDIT']) {
      await page.goto(`${admin}?option=com_smanlaytics&view=platform&layout=${layout}&id=${platformId}`);
      assert.doesNotMatch(await page.content(), /jform_client_id/, `layout=${layout} opened the form`);
    }
  });

  await check('A platform record is created only by a form, not by a link', async () => {
    const csrf = await csrfOf(page);
    const record = () => one(`SELECT COUNT(*) FROM ${P}smanlaytics_platforms WHERE provider = 'tiktok'`);
    sql(`DELETE FROM ${P}smanlaytics_platforms WHERE provider = 'tiktok' AND client_id = ''`);
    const before = record();
    await page.goto(`${admin}?option=com_smanlaytics&task=platform.configure&provider=tiktok&${csrf}=1`).catch(() => null);
    assert.equal(record(), before);
  });

  await check('A sign-in that offers no account keeps no token', async () => {
    const connections = () => one(`SELECT COUNT(*) FROM ${P}smanlaytics_connections`);
    const tokens = () => one(`SELECT COUNT(*) FROM ${P}smanlaytics_tokens`);
    const before = [connections(), tokens()];
    await stub('op=no_accounts');
    sql(`UPDATE ${P}smanlaytics_connections SET status = 'active'`);
    await connect(other, 'user1');
    assert.match(await message(other), /no accounts/i);
    assert.deepEqual([connections(), tokens()], before, 'the existing sign-in of the same user must stay, and nothing new');
    sql(`DELETE FROM ${P}smanlaytics_accounts`);
    sql(`DELETE FROM ${P}smanlaytics_connections`);
    sql(`DELETE FROM ${P}smanlaytics_tokens`);
    await connect(other, 'user2');
    assert.match(await message(other), /no accounts/i);
    assert.deepEqual([connections(), tokens()], ['0', '0'], 'a sign-in without accounts was kept');
  });

  await check('The client secret does not stay in the session after a failed save', async () => {
    const platformId = one(`SELECT id FROM ${P}smanlaytics_platforms`);
    await page.goto(`${admin}?option=com_smanlaytics&view=platforms`);
    await Promise.all([page.waitForNavigation(), page.locator('#platformsList tbody tr', { hasText: 'Stub Platform' }).locator('button', { hasText: 'Configure' }).click()]);
    await page.fill('#jform_client_id', '');
    const marker = `SESSION-SECRET-${Date.now()}`; // unique, so sessions of earlier runs cannot match
    await page.fill('#jform_client_secret', marker);
    await page.evaluate(() => { document.getElementById('platform-form').noValidate = true; document.getElementById('platform-form').classList.remove('form-validate'); });
    await Promise.all([page.waitForNavigation(), page.evaluate(() => { const f = document.getElementById('platform-form'); f.task.value = 'platform.apply'; f.submit(); })]);
    assert.match(await message(page), /error|invalid|required|client id/i, 'the save was expected to fail');
    // Joomla stores the session as base64 inside the row.
    const leaked = sql(`SELECT data FROM ${P}session`).some((row) => (row.match(/[A-Za-z0-9+/=]{40,}/g) || [])
      .some((part) => Buffer.from(part, 'base64').toString('latin1').includes(marker)) || row.includes(marker));
    assert.equal(leaked, false, 'the client secret is in the session');
    assert.ok(platformId);
    // The same for the "reload" task, which redraws the form.
    const second = `RELOAD-SECRET-${Date.now()}`;
    await page.fill('#jform_client_secret', second);
    await Promise.all([page.waitForNavigation(), page.evaluate(() => { const f = document.getElementById('platform-form'); f.task.value = 'platform.reload'; f.submit(); })]);
    const kept = sql(`SELECT data FROM ${P}session`).some((row) => (row.match(/[A-Za-z0-9+/=]{40,}/g) || [])
      .some((part) => Buffer.from(part, 'base64').toString('latin1').includes(second)) || row.includes(second));
    assert.equal(kept, false, 'the client secret is in the session after a reload');
    await Promise.all([page.waitForNavigation(), page.evaluate(() => window.Joomla.submitbutton('platform.cancel'))]);
  });

  await check('Screens cannot be opened through the display task of another controller', async () => {
    sql(`UPDATE ${P}assets SET rules = '{"core.manage":{"6":1}}' WHERE name = 'com_smanlaytics'`);
    const context = await browser.newContext({ ignoreHTTPSErrors: true });
    const mp = await context.newPage();
    try {
      await mp.goto(admin);
      await mp.fill('#mod-login-username', 'manager1');
      await mp.fill('#mod-login-password', process.env.MANAGER_PASS);
      await Promise.all([mp.waitForNavigation(), mp.click('#btn-login-submit')]);
      assert.equal((await mp.goto(`${admin}?option=com_smanlaytics&view=dashboard`)).status(), 200, 'the Manager cannot open the component');
      const reportId = one(`SELECT COALESCE(MAX(id), 1) FROM ${P}smanlaytics_reports`);
      for (const url of [
        'task=accounts.display&view=logs', 'task=export.display&view=logs', 'controller=export&view=logs', 'task=oauth.display&view=diagnostics',
        'task=platform.display&view=validate', 'view=logs', 'view=diagnostics', 'view=validate',
        `task=accounts.display&view=report&layout=edit&id=${reportId}`, `view=report&layout=_:edit:x&id=${reportId}`,
      ]) {
        const r = await mp.goto(`${admin}?option=com_smanlaytics&${url}`);
        const html = await mp.content();
        assert.ok(r.status() === 403 || !/id="logsList"|id="diagnosticsList"|name="account_id"|jform_title/.test(html), `${url} was shown (HTTP ${r.status()})`);
        assert.notEqual(r.status(), 500, `${url} failed with HTTP 500`);
      }
    } finally {
      await context.close();
      sql(`UPDATE ${P}assets SET rules = '{}' WHERE name = 'com_smanlaytics'`);
    }
  });

  await check('Helper methods of the export controller are not routable tasks', async () => {
    const r = await page.request.get(`${admin}?option=com_smanlaytics&task=export.reportFilter`);
    assert.notEqual(r.status(), 200);
  });

  await check('After a key change, "Encrypt Again" makes every stored value readable with the new key alone', async () => {
    const setParams = (json) => sql(`UPDATE ${P}extensions SET params = '${json}' WHERE element = 'com_smanlaytics' AND type = 'component'`);
    const saved = one(`SELECT params FROM ${P}extensions WHERE element = 'com_smanlaytics' AND type = 'component'`);
    const keyIds = () => sql(`SELECT access_token_enc FROM ${P}smanlaytics_tokens`)
      .concat(sql(`SELECT client_secret_enc FROM ${P}smanlaytics_platforms WHERE client_secret_enc <> ''`)).map((v) => v.split('.')[1]);
    const file = '/var/www/smanlaytics-test.key';
    const container = process.env.CONTAINER;
    const reencrypt = async () => {
      await page.goto(`${admin}?option=com_smanlaytics&view=diagnostics`);
      await Promise.all([page.waitForNavigation(), page.locator('#reencrypt-form button').click()]);
      assert.match(await message(page), /encrypted with the current key/);
      assert.equal(await page.locator('#reencrypt-form').count(), 0, 'values with the earlier key are left');
    };
    await stub('op=reset');
    await connect(page, 'user1');
    const after = page.url() + ' ' + await message(page);
    const before = keyIds();
    assert.ok(before.length > 1 && new Set(before).size === 1, `stored values: ${before} at ${after}`);
    execSync(`docker exec ${container} sh -c "head -c 32 /dev/urandom | base64 > ${file}; chown www-data ${file}; chmod 600 ${file}"`);
    try {
      setParams(JSON.stringify({ key_file: file }));
      await reencrypt();
      assert.ok(keyIds().every((id) => id !== before[0]), 'still encrypted with the earlier key');
      setParams(JSON.stringify({ key_file_previous: file }));
      await reencrypt();
      assert.deepEqual(keyIds(), before);
      const r = await page.request.get(`${admin}?option=com_smanlaytics&task=diagnostics.reencrypt`);
      assert.doesNotMatch(await r.text(), /encrypted with the current key/, 'the task ran without a form token');
    } finally {
      setParams(saved);
      execSync(`docker exec ${container} rm -f ${file}`);
    }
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
