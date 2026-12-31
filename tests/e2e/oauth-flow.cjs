/**
 * End-to-end test of platform credentials, the OAuth connect flow, token refresh,
 * reauthorization, disconnect, audit logging and the related security checks.
 *
 * It runs against a Joomla 6 site with pkg_smanlaytics and the TEST-ONLY stub provider plugin
 * (tests/fixtures/plg_smanlaytics_stubprovider) installed, and the stub OAuth server
 * (tests/fixtures/oauth-stub) reachable as https://oauthstub.test from both the Joomla server
 * and the browser. See docs/developer-guide.md.
 *
 * Environment:
 *   JOOMLA_URL     e.g. http://localhost:8080
 *   JOOMLA_PASS    administrator password (user "admin")
 *   MANAGER_PASS   password of user "manager1" (Manager group)
 *   STUB_ADDR      host:port the browser uses for oauthstub.test, e.g. 127.0.0.1:8443
 *   DB_EXEC        shell prefix that runs one SQL statement and prints rows tab-separated,
 *                  e.g. "docker exec jdb mysql -N -ujoomla -pjoomla joomla -e"
 *   DB_PREFIX      table prefix, e.g. "joom_"
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */
'use strict';

const { chromium } = require('playwright');
const { execSync } = require('child_process');
const assert = require('assert/strict');

const base = (process.env.JOOMLA_URL || 'http://localhost:8080').replace(/\/$/, '');
const admin = `${base}/administrator/index.php`;
const P = process.env.DB_PREFIX || 'joom_';
const STUB_SECRET = 'stub-client-secret-DO-NOT-LEAK';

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

const message = async (page) => (await page.locator('#system-message-container').innerText().catch(() => '')).replace(/\s+/g, ' ');

async function login(context, user, pass) {
  const page = await context.newPage();
  await page.goto(admin);
  await page.fill('#mod-login-username', user);
  await page.fill('#mod-login-password', pass);
  await Promise.all([page.waitForNavigation(), page.click('#btn-login-submit')]);
  return page;
}

async function stubControl(page, op) {
  const stubPage = await page.context().newPage();
  await stubPage.goto(`https://oauthstub.test/control.php?op=${op}`);
  const json = JSON.parse(await stubPage.locator('body').innerText());
  await stubPage.close();
  return json;
}

/** Selects list rows by account name and runs a toolbar task. */
async function listAction(page, names, task) {
  await page.goto(`${admin}?option=com_smanlaytics&view=accounts`);
  for (const name of names) {
    await page.locator('#accountsList tbody tr', { hasText: name }).locator('input[name="cid[]"]').check();
  }
  page.once('dialog', (d) => d.accept());
  await Promise.all([
    page.waitForNavigation(),
    page.evaluate((t) => window.Joomla.submitbutton(t), task),
  ]);
}

/** Starts connect (or reauthorize) and approves on the stub consent screen. */
async function authorize(page, decision) {
  await page.waitForSelector('#stub-consent');
  assert.equal(await page.locator('#stub-scopes').innerText(), 'stats.read profile.read');
  await Promise.all([page.waitForNavigation(), page.click(`#${decision}`)]);
}

(async () => {
  const proxyServer = process.env.HTTPS_PROXY || process.env.https_proxy;
  const browser = await chromium.launch({
    args: [`--host-resolver-rules=MAP oauthstub.test:443 ${process.env.STUB_ADDR || '127.0.0.1:8443'}`],
    // The test talks only to local services: keep any configured proxy, but bypass it for them.
    ...(proxyServer ? { proxy: { server: proxyServer, bypass: 'oauthstub.test,localhost,127.0.0.1' } } : {}),
  });
  const context = await browser.newContext({ ignoreHTTPSErrors: true, viewport: { width: 1400, height: 1000 } });
  const page = await login(context, 'admin', process.env.JOOMLA_PASS);
  const seenHtml = [];
  page.on('response', async (r) => {
    if (r.url().startsWith(base) && (r.headers()['content-type'] || '').includes('text/html')) {
      seenHtml.push(await r.text().catch(() => ''));
    }
  });

  await stubControl(page, 'reset');
  sql(`DELETE FROM ${P}smanlaytics_platforms WHERE provider = 'stubprovider'`);

  await check('Stub provider is listed as an installed integration', async () => {
    await page.goto(`${admin}?option=com_smanlaytics&view=platforms`);
    const row = page.locator('#platformsList tbody tr', { hasText: 'Stub Platform (test)' });
    assert.equal(await row.count(), 1);
    assert.match(await row.innerText(), /Enabled/);
  });

  await check('Connecting is refused while the platform has no credentials', async () => {
    await page.goto(`${admin}?option=com_smanlaytics&view=connect`);
    const card = page.locator('.card', { hasText: 'Stub Platform (test)' });
    assert.equal(await card.locator('button.btn-success').count(), 0);
  });

  await check('Enabling without a client secret is rejected', async () => {
    await page.goto(`${admin}?option=com_smanlaytics&view=platforms`);
    await Promise.all([page.waitForNavigation(), page.locator('#platformsList tbody tr', { hasText: 'Stub Platform' }).locator('button', { hasText: 'Configure' }).click()]);
    await page.fill('#jform_client_id', 'stub-client-id');
    await page.check('#jform_enabled1');
    await Promise.all([page.waitForNavigation(), page.evaluate(() => window.Joomla.submitbutton('platform.apply'))]);
    assert.match(await message(page), /client ID and the client secret/);
  });

  await check('Credentials are saved; the secret is encrypted at rest and never sent back', async () => {
    await page.fill('#jform_client_id', 'stub-client-id');
    await page.fill('#jform_client_secret', STUB_SECRET);
    await page.check('#jform_enabled1');
    await Promise.all([page.waitForNavigation(), page.evaluate(() => window.Joomla.submitbutton('platform.apply'))]);
    assert.match(await message(page), /saved/i);
    assert.equal(await page.inputValue('#jform_client_secret'), '');
    assert.ok(!(await page.content()).includes(STUB_SECRET), 'secret present in edit form HTML');
    const stored = one(`SELECT client_secret_enc FROM ${P}smanlaytics_platforms WHERE provider = 'stubprovider'`);
    assert.match(stored, /^smv1\.[a-f0-9]{8}\./);
    assert.ok(!stored.includes(STUB_SECRET));
    await Promise.all([page.waitForNavigation(), page.evaluate(() => window.Joomla.submitbutton('platform.save'))]);
  });

  await check('Saving again with an empty secret keeps the stored secret', async () => {
    const before = one(`SELECT client_secret_enc FROM ${P}smanlaytics_platforms WHERE provider = 'stubprovider'`);
    await page.goto(`${admin}?option=com_smanlaytics&view=platforms`);
    await Promise.all([page.waitForNavigation(), page.locator('#platformsList tbody tr', { hasText: 'Stub Platform' }).locator('button', { hasText: 'Configure' }).click()]);
    assert.match(await page.locator('#platform-form').innerText(), /client secret is stored/);
    await Promise.all([page.waitForNavigation(), page.evaluate(() => window.Joomla.submitbutton('platform.save'))]);
    assert.equal(one(`SELECT client_secret_enc FROM ${P}smanlaytics_platforms WHERE provider = 'stubprovider'`), before);
  });

  await check('Connect requires a CSRF token', async () => {
    const r = await page.request.post(admin, { form: { option: 'com_smanlaytics', task: 'oauth.connect', provider: 'stubprovider' } });
    const text = await r.text();
    assert.ok(!text.includes('stub-consent'));
    assert.match(text, /invalid token|security token/i);
  });

  await check('Denying consent returns to the site with an error and stores nothing', async () => {
    await page.goto(`${admin}?option=com_smanlaytics&view=connect`);
    await Promise.all([page.waitForNavigation(), page.locator('.card', { hasText: 'Stub Platform' }).locator('button.btn-success').click()]);
    await authorize(page, 'deny');
    assert.match(await message(page), /did not grant access/);
    assert.equal(one(`SELECT COUNT(*) FROM ${P}smanlaytics_connections`), '0');
  });

  let replayUrl = '';
  await check('Connect flow: consent, PKCE code exchange, account selection page', async () => {
    await page.goto(`${admin}?option=com_smanlaytics&view=connect`);
    await Promise.all([page.waitForNavigation(), page.locator('.card', { hasText: 'Stub Platform' }).locator('button.btn-success').click()]);
    const capture = (req) => { if (req.url().includes('task=oauth.callback')) replayUrl = req.url(); };
    page.on('request', capture);
    await authorize(page, 'approve-user1');
    page.off('request', capture);
    assert.match(page.url(), /view=connect&layout=select/);
    const rows = page.locator('#pendingList tbody tr');
    assert.equal(await rows.count(), 2);
    // Platform-supplied names are escaped.
    assert.match(await page.locator('#pendingList').innerText(), /Stub Channel <b>B<\/b>/);
    const stats = await stubControl(page, 'stats');
    assert.equal(stats.codes_redeemed, 1);
    assert.deepEqual(stats.rejected, []);
  });

  await check('Pending (unconfirmed) accounts are not listed as connected', async () => {
    const listPage = await context.newPage();
    await listPage.goto(`${admin}?option=com_smanlaytics&view=accounts`);
    assert.equal(await listPage.locator('#accountsList').count(), 0);
    await listPage.close();
  });

  await check('Selecting one account connects it and discards the other', async () => {
    await page.locator('#pendingList tbody tr', { hasText: 'Stub Page A' }).locator('input[name="cid[]"]').check();
    await Promise.all([page.waitForNavigation(), page.click('button:has-text("Add Selected Accounts")')]);
    assert.match(await message(page), /1 account connected/);
    assert.equal(one(`SELECT COUNT(*) FROM ${P}smanlaytics_accounts`), '1');
    assert.equal(one(`SELECT status FROM ${P}smanlaytics_accounts`), 'active');
    // Grant token stored for the connection; no token left for the discarded account.
    assert.equal(one(`SELECT COUNT(*) FROM ${P}smanlaytics_tokens`), '1');
  });

  await check('Replaying the OAuth callback is rejected', async () => {
    assert.ok(replayUrl, 'callback URL not captured');
    await page.goto(replayUrl);
    assert.match(await message(page), /could not be verified/);
    assert.equal(one(`SELECT COUNT(*) FROM ${P}smanlaytics_accounts`), '1');
  });

  await check('A forged callback state is rejected', async () => {
    await page.goto(`${admin}?option=com_smanlaytics&task=oauth.callback&state=${'a'.repeat(64)}&code=stub-code-forged`);
    assert.match(await message(page), /could not be verified/);
  });

  await check('Tokens are encrypted at rest', async () => {
    const stats = await stubControl(page, 'stats');
    const stored = sql(`SELECT access_token_enc, refresh_token_enc FROM ${P}smanlaytics_tokens`).join(' ');
    assert.match(stored, /smv1\./);
    for (const token of stats.all_tokens) {
      assert.ok(!stored.includes(token), 'plaintext token in database');
    }
  });

  await check('Connecting the second account later reuses the authorization', async () => {
    await page.goto(`${admin}?option=com_smanlaytics&view=connect`);
    await Promise.all([page.waitForNavigation(), page.locator('.card', { hasText: 'Stub Platform' }).locator('button.btn-success').click()]);
    await authorize(page, 'approve-user1');
    // Only the not-yet-connected account is offered; the connected one is updated.
    assert.equal(await page.locator('#pendingList tbody tr').count(), 1);
    await page.locator('#pendingList input[name="cid[]"]').check();
    await Promise.all([page.waitForNavigation(), page.click('button:has-text("Add Selected Accounts")')]);
    assert.equal(one(`SELECT COUNT(*) FROM ${P}smanlaytics_accounts WHERE status = 'active'`), '2');
    assert.equal(one(`SELECT COUNT(*) FROM ${P}smanlaytics_connections`), '1');
    // Account B has its own account-level token.
    assert.equal(one(`SELECT COUNT(*) FROM ${P}smanlaytics_tokens WHERE account_id > 0`), '1');
  });

  await check('Test Connection succeeds for both accounts (connection token and account token)', async () => {
    await listAction(page, ['Stub Page A', 'Stub Channel'], 'accounts.test');
    const msg = await message(page);
    assert.equal((msg.match(/connection works/g) || []).length, 2, msg);
  });

  await check('An expired access token is refreshed automatically (refresh token rotated)', async () => {
    await stubControl(page, 'expire_access');
    sql(`UPDATE ${P}smanlaytics_tokens SET expires_at = '2000-01-01 00:00:00' WHERE account_id = 0`);
    const before = one(`SELECT refresh_token_enc FROM ${P}smanlaytics_tokens WHERE account_id = 0`);
    await listAction(page, ['Stub Page A'], 'accounts.test');
    assert.match(await message(page), /connection works/);
    assert.equal((await stubControl(page, 'stats')).refresh_grants, 1);
    assert.notEqual(one(`SELECT refresh_token_enc FROM ${P}smanlaytics_tokens WHERE account_id = 0`), before);
    assert.ok(one(`SELECT expires_at FROM ${P}smanlaytics_tokens WHERE account_id = 0`) > '2026');
  });

  await check('A revoked authorization marks the accounts "reauthorisation required"', async () => {
    await stubControl(page, 'revoke_all');
    sql(`UPDATE ${P}smanlaytics_tokens SET expires_at = '2000-01-01 00:00:00' WHERE account_id = 0`);
    await listAction(page, ['Stub Page A'], 'accounts.test');
    assert.match(await message(page), /expired or was revoked/);
    assert.equal(one(`SELECT COUNT(*) FROM ${P}smanlaytics_accounts WHERE status = 'reauth_required'`), '2');
  });

  await check('Reauthorizing as a different platform user is refused', async () => {
    await listAction(page, ['Stub Page A'], 'oauth.reauthorize');
    await authorize(page, 'approve-user2');
    assert.match(await message(page), /different user/);
    assert.equal(one(`SELECT COUNT(*) FROM ${P}smanlaytics_accounts WHERE status = 'reauth_required'`), '2');
    assert.equal(one(`SELECT COUNT(*) FROM ${P}smanlaytics_connections`), '1');
  });

  await check('Reauthorizing as the original user restores both accounts', async () => {
    await listAction(page, ['Stub Page A'], 'oauth.reauthorize');
    await authorize(page, 'approve-user1');
    assert.match(await message(page), /Reauthorisation completed/);
    assert.equal(one(`SELECT COUNT(*) FROM ${P}smanlaytics_accounts WHERE status = 'active'`), '2');
    await listAction(page, ['Stub Page A', 'Stub Channel'], 'accounts.test');
    assert.equal(((await message(page)).match(/connection works/g) || []).length, 2);
  });

  await check('Account settings can be edited; name and platform data are read-only', async () => {
    await page.goto(`${admin}?option=com_smanlaytics&view=accounts`);
    await Promise.all([page.waitForNavigation(), page.locator('#accountsList a', { hasText: 'Stub Page A' }).click()]);
    await page.selectOption('#jform_sync_interval_minutes', '1440');
    await page.evaluate(() => { document.querySelector('#jform_name').removeAttribute('readonly'); document.querySelector('#jform_name').value = 'Hacked'; });
    await Promise.all([page.waitForNavigation(), page.evaluate(() => window.Joomla.submitbutton('account.save'))]);
    assert.equal(one(`SELECT sync_interval_minutes FROM ${P}smanlaytics_accounts WHERE name LIKE 'Stub Page A%'`), '1440');
    assert.equal(one(`SELECT COUNT(*) FROM ${P}smanlaytics_accounts WHERE name = 'Hacked'`), '0');
  });

  await check('Opening an edit form directly (without the edit task) is refused', async () => {
    const id = one(`SELECT id FROM ${P}smanlaytics_accounts ORDER BY id LIMIT 1`);
    await page.goto(`${admin}?option=com_smanlaytics&view=account&layout=edit&id=${id}`);
    assert.match(page.url(), /view=accounts/);
  });

  await check('Disconnecting deletes accounts, tokens and the authorization, and revokes it at the platform', async () => {
    const revocationsBefore = (await stubControl(page, 'stats')).revocations;
    await listAction(page, ['Stub Page A'], 'accounts.delete');
    assert.match(await message(page), /1 account disconnected/);
    assert.equal(one(`SELECT COUNT(*) FROM ${P}smanlaytics_connections`), '1', 'connection still used by account B');
    await listAction(page, ['Stub Channel'], 'accounts.delete');
    assert.equal(one(`SELECT COUNT(*) FROM ${P}smanlaytics_accounts`), '0');
    assert.equal(one(`SELECT COUNT(*) FROM ${P}smanlaytics_tokens`), '0');
    assert.equal(one(`SELECT COUNT(*) FROM ${P}smanlaytics_connections`), '0');
    assert.equal((await stubControl(page, 'stats')).revocations, revocationsBefore + 1);
  });

  await check('Actions are recorded in the Joomla User Actions Log', async () => {
    const keys = sql(`SELECT message_language_key FROM ${P}action_logs WHERE extension LIKE 'com_smanlaytics%'`);
    for (const key of ['CONNECTION_AUTHORIZED', 'CONNECTION_REAUTHORIZED', 'ACCOUNT_CONNECTED', 'ACCOUNT_DISCONNECTED', 'CREDENTIALS_SECRET_UPDATED']) {
      assert.ok(keys.includes(`COM_SMANLAYTICS_ACTIONLOG_${key}`), `missing ${key}`);
    }
    await page.goto(`${admin}?option=com_actionlogs&view=actionlogs&filter[extension]=com_smanlaytics`);
    const text = await page.locator('#j-main-container').innerText();
    assert.match(text, /connected the Stub Platform \(test\) account/);
    assert.ok(!/COM_SMANLAYTICS_/.test(text), 'untranslated key on the User Actions Log page');
  });

  await check('No secret or token ever appeared in an admin page or in the component log table', async () => {
    const tokens = (await stubControl(page, 'stats')).all_tokens;
    const html = seenHtml.join('\n');
    for (const secret of [STUB_SECRET, ...tokens]) {
      assert.ok(!html.includes(secret), `secret in HTML: ${secret.slice(0, 12)}`);
    }
    const logs = sql(`SELECT CONCAT(message, ' ', COALESCE(context, '')) FROM ${P}smanlaytics_logs`).join('\n');
    for (const secret of [STUB_SECRET, ...tokens]) {
      assert.ok(!logs.includes(secret), 'secret in log table');
    }
    assert.ok(logs.length > 0, 'expected activity log entries');
  });

  await browser.close();

  // Permissions with a Manager account that may open the component but not connect accounts.
  const asManager = await chromium.launch();
  const managerContext = await asManager.newContext();
  sql(`UPDATE ${P}assets SET rules = '{"core.manage":{"6":1}}' WHERE name = 'com_smanlaytics'`);

  try {
    const mp = await login(managerContext, 'manager1', process.env.MANAGER_PASS);

    await check('Manager without "Connect Accounts" cannot open the connect screen', async () => {
      const r = await mp.goto(`${admin}?option=com_smanlaytics&view=connect`);
      assert.equal(r.status(), 403);
    });

    await check('Manager without "Connect Accounts" cannot start a connection, even with a valid token', async () => {
      await mp.goto(`${admin}?option=com_smanlaytics&view=accounts`);
      const token = await mp.evaluate(() => window.Joomla.getOptions('csrf.token'));
      assert.ok(token, 'no CSRF token on the page');
      const r = await mp.request.post(admin, { form: { option: 'com_smanlaytics', task: 'oauth.connect', provider: 'stubprovider', [token]: '1' } });
      assert.equal(r.status(), 403);
    });

    await check('Manager without "Manage API Credentials" cannot open platform credentials', async () => {
      await mp.goto(`${admin}?option=com_smanlaytics&view=accounts`);
      const token = await mp.evaluate(() => window.Joomla.getOptions('csrf.token'));
      const r = await mp.request.post(admin, { form: { option: 'com_smanlaytics', task: 'platform.configure', provider: 'stubprovider', [token]: '1' } });
      assert.equal(r.status(), 403);
    });
  } finally {
    sql(`UPDATE ${P}assets SET rules = '{}' WHERE name = 'com_smanlaytics'`);
    await asManager.close();
  }

  const failed = results.filter(([s]) => s === 'FAIL').length;
  console.log(`\n${results.length - failed} passed, ${failed} failed`);
  process.exit(failed ? 1 : 0);
})();
