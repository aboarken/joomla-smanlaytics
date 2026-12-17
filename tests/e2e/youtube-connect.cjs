/**
 * YouTube integration: credentials, the Connect button, and the authorization request sent to Google.
 *
 * No request reaches Google: the browser's request to accounts.google.com is intercepted and its
 * parameters are checked. A real end-to-end check needs a Google Cloud OAuth client and a test
 * channel; see docs/providers/youtube.md, "Validation checklist".
 *
 * Environment: JOOMLA_URL, JOOMLA_PASS (user "admin"), DB_EXEC, DB_PREFIX (see oauth-flow.cjs).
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
const sql = (s) => execSync(`${process.env.DB_EXEC} ${JSON.stringify(s)}`, { encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore'] })
  .split('\n').map((l) => l.trim()).filter(Boolean);

const results = [];
const check = async (name, fn) => {
  try {
    await fn();
    results.push(true);
    console.log(`ok   ${name}`);
  } catch (e) {
    results.push(false);
    console.log(`FAIL ${name}\n       ${String(e.message).split('\n').slice(0, 5).join('\n       ')}`);
  }
};

(async () => {
  const browser = await chromium.launch();
  const page = await browser.newPage();
  const message = async () => (await page.locator('#system-message-container').innerText().catch(() => '')).replace(/\s+/g, ' ');

  // Nothing may leave for Google during this test: any browser request to Google is aborted, and the
  // Connect form is submitted without following its redirect.
  await page.route(/^https:\/\/[^/]*google(apis)?\.com\//, (route) => route.abort());

  sql(`DELETE FROM ${P}smanlaytics_platforms WHERE provider = 'youtube'`);

  await page.goto(admin);
  await page.fill('#mod-login-username', 'admin');
  await page.fill('#mod-login-password', process.env.JOOMLA_PASS);
  await Promise.all([page.waitForNavigation(), page.click('#btn-login-submit')]);

  await check('YouTube is listed as installed and marked Experimental', async () => {
    await page.goto(`${admin}?option=com_smanlaytics&view=platforms`);
    const row = page.locator('#platformsList tbody tr', { hasText: 'YouTube' });
    const text = await row.innerText();
    assert.match(text, /Experimental/);
    assert.match(text, /Enabled/);
  });

  let redirectUri = '';
  await check('Credentials form shows the redirect URI and the requested scopes', async () => {
    await Promise.all([page.waitForNavigation(), page.locator('#platformsList tbody tr', { hasText: 'YouTube' }).locator('a', { hasText: 'Configure' }).click()]);
    redirectUri = await page.inputValue('#smanlaytics-redirect-uri');
    assert.match(redirectUri, /\/administrator\/index\.php\?option=com_smanlaytics&task=oauth\.callback$/);
    const text = await page.locator('#platform-form').innerText();
    assert.match(text, /youtube\.readonly/);
    assert.match(text, /yt-analytics\.readonly/);
    await page.fill('#jform_client_id', 'test-client.apps.googleusercontent.com');
    await page.fill('#jform_client_secret', 'GOCSPX-not-a-real-secret');
    await page.check('#jform_enabled1');
    await Promise.all([page.waitForNavigation(), page.evaluate(() => window.Joomla.submitbutton('platform.save'))]);
    assert.match(await message(), /saved/i);
  });

  let state = '';
  await check('Connect sends a correct Google authorization request', async () => {
    await page.goto(`${admin}?option=com_smanlaytics&view=connect`);
    const card = page.locator('.card', { hasText: 'YouTube' });
    assert.match(await card.innerText(), /Experimental/);
    const token = await page.evaluate(() => window.Joomla.getOptions('csrf.token'));
    const response = await page.request.post(admin, {
      form: { option: 'com_smanlaytics', task: 'oauth.connect', provider: 'youtube', [token]: '1' },
      maxRedirects: 0,
    });
    assert.equal(response.status(), 303);
    const url = new URL(response.headers().location);
    assert.equal(url.origin + url.pathname, 'https://accounts.google.com/o/oauth2/v2/auth');
    const q = url.searchParams;
    assert.equal(q.get('response_type'), 'code');
    assert.equal(q.get('client_id'), 'test-client.apps.googleusercontent.com');
    assert.equal(q.get('redirect_uri'), redirectUri);
    assert.equal(q.get('scope'), 'openid https://www.googleapis.com/auth/youtube.readonly https://www.googleapis.com/auth/yt-analytics.readonly');
    assert.equal(q.get('access_type'), 'offline');
    assert.equal(q.get('prompt'), 'consent');
    assert.match(q.get('state'), /^[a-f0-9]{64}$/);
    assert.equal(q.get('code_challenge'), null);
    assert.equal(q.get('client_secret'), null);
    state = q.get('state');
  });

  await check('Google "access denied" redirect is handled and stores nothing', async () => {
    await page.goto(`${redirectUri}&error=access_denied&state=${state}`);
    assert.match(await message(), /YouTube did not grant access/);
    assert.equal(sql(`SELECT COUNT(*) FROM ${P}smanlaytics_connections WHERE provider = 'youtube'`)[0], '0');
  });

  sql(`DELETE FROM ${P}smanlaytics_platforms WHERE provider = 'youtube'`);
  await browser.close();

  const failed = results.filter((r) => !r).length;
  console.log(`\n${results.length - failed} passed, ${failed} failed`);
  process.exit(failed ? 1 : 0);
})();
