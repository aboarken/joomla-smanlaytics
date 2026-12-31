/**
 * Platform integrations: credentials, the Connect button, and the authorization request each
 * provider sends to its platform. Nothing reaches a platform: the Connect form is submitted without
 * following its redirect, and any browser request to a platform host is aborted.
 *
 * A real end-to-end check needs developer apps; see each docs/providers/<platform>.md, "Validation checklist".
 *
 * Environment: JOOMLA_URL, JOOMLA_PASS (user "admin"), DB_EXEC, DB_PREFIX (see oauth-flow.cjs),
 * PROVIDERS (comma-separated keys, default: all below).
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

// Expected authorization request per platform, from the platform's documentation.
const PLATFORMS = {
  youtube: {
    name: 'YouTube',
    endpoint: 'https://accounts.google.com/o/oauth2/v2/auth',
    params: {
      scope: 'openid https://www.googleapis.com/auth/youtube.readonly https://www.googleapis.com/auth/yt-analytics.readonly',
      access_type: 'offline',
      prompt: 'consent',
    },
    clientId: 'test-client.apps.googleusercontent.com',
    scopeHints: [/youtube\.readonly/, /yt-analytics\.readonly/],
  },
  facebook: {
    name: 'Facebook Pages',
    validated: true,
    endpoint: 'https://www.facebook.com/v27.0/dialog/oauth',
    params: { scope: 'pages_show_list,business_management,pages_read_engagement,pages_read_user_content,read_insights' },
    clientId: '1122334455667788',
    scopeHints: [/read_insights/, /pages_read_engagement/],
  },
  instagram: {
    name: 'Instagram',
    endpoint: 'https://www.facebook.com/v27.0/dialog/oauth',
    params: { scope: 'instagram_basic,instagram_manage_insights,pages_show_list,business_management,pages_read_engagement' },
    clientId: '1122334455667799',
    scopeHints: [/instagram_basic/, /instagram_manage_insights/],
  },
  linkedin: {
    name: 'LinkedIn Pages',
    endpoint: 'https://www.linkedin.com/oauth/v2/authorization',
    params: { scope: 'r_basicprofile rw_organization_admin r_organization_social' },
    clientId: '78abcdlinkedin',
    scopeHints: [/rw_organization_admin/, /r_organization_social/],
  },
  pinterest: {
    name: 'Pinterest',
    endpoint: 'https://www.pinterest.com/oauth/',
    params: { scope: 'user_accounts:read,boards:read,pins:read' },
    clientId: '1234567',
    scopeHints: [/user_accounts:read/, /pins:read/],
  },
  threads: {
    name: 'Threads',
    endpoint: 'https://www.threads.com/oauth/authorize',
    params: { scope: 'threads_basic,threads_manage_insights' },
    clientId: '9988776655443322',
    scopeHints: [/threads_basic/, /threads_manage_insights/],
  },
  tiktok: {
    name: 'TikTok',
    endpoint: 'https://www.tiktok.com/v2/auth/authorize/',
    params: { scope: 'user.info.basic,user.info.profile,user.info.stats,video.list' },
    clientId: 'awtiktokkey123',
    clientIdParam: 'client_key',
    scopeHints: [/user\.info\.stats/, /video\.list/],
  },
  metaads: {
    name: 'Facebook and Instagram (Meta Ads)',
    endpoint: 'https://www.facebook.com/v27.0/dialog/oauth',
    params: { scope: 'ads_read' },
    clientId: '1122334455667788',
    scopeHints: [/ads_read/],
  },
  linkedinads: {
    name: 'LinkedIn (Ads)',
    endpoint: 'https://www.linkedin.com/oauth/v2/authorization',
    params: { scope: 'r_ads r_ads_reporting r_basicprofile' },
    clientId: 'li-ads-client',
    scopeHints: [/r_ads_reporting/],
  },
  tiktokads: {
    name: 'TikTok (Ads)',
    endpoint: 'https://business-api.tiktok.com/portal/auth',
    params: { app_id: '7000000000000000009' },
    clientId: '7000000000000000009',
    scopeHints: [/Advertiser Authorization URL/, /Consolidated Report/],
    ownUrl: true,
  },
  pinterestads: {
    name: 'Pinterest (Ads)',
    endpoint: 'https://www.pinterest.com/oauth/',
    params: { scope: 'ads:read,user_accounts:read' },
    clientId: '1500001',
    scopeHints: [/ads:read/],
  },
  xads: {
    name: 'X (Ads)',
    endpoint: 'https://x.com/i/oauth2/authorize',
    params: { scope: 'ads.read offline.access', code_challenge_method: 'S256' },
    clientId: 'eC1hZHMtY2xpZW50',
    pkce: true,
    scopeHints: [/ads\.read/],
  },
  googleads: {
    name: 'YouTube (Google Ads)',
    endpoint: 'https://accounts.google.com/o/oauth2/v2/auth',
    params: { scope: 'openid https://www.googleapis.com/auth/adwords', access_type: 'offline', prompt: 'consent' },
    clientId: 'ads-client-id.apps.googleusercontent.com',
    scopeHints: [/auth\/adwords/],
  },
  snapchat: {
    name: 'Snapchat Ads',
    endpoint: 'https://accounts.snapchat.com/login/oauth2/authorize',
    params: { scope: 'snapchat-marketing-api' },
    clientId: 'snap-client-id-123',
    scopeHints: [/snapchat-marketing-api/],
  },
  x: {
    name: 'X',
    endpoint: 'https://x.com/i/oauth2/authorize',
    params: { scope: 'tweet.read users.read offline.access', code_challenge_method: 'S256' },
    clientId: 'eC1jbGllbnQtaWQ',
    pkce: true,
    scopeHints: [/tweet\.read/, /offline\.access/],
  },
};
// Matches a heading that starts with the platform name, so "X" does not match "Facebook Pages Experimental".
const startsWith = (name) => new RegExp(`^\\s*${name.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}(\\s+Experimental|\\s*$)`);
const selected = (process.env.PROVIDERS || Object.keys(PLATFORMS).join(',')).split(',');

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
  await page.route(/^https:\/\/([^/]*\.)?(google(apis)?|facebook|threads|instagram|linkedin|pinterest|tiktok|snapchat)\.com\/|^https:\/\/x\.com\//, (route) => route.abort());

  await page.goto(admin);
  await page.fill('#mod-login-username', 'admin');
  await page.fill('#mod-login-password', process.env.JOOMLA_PASS);
  await Promise.all([page.waitForNavigation(), page.click('#btn-login-submit')]);

  for (const key of selected) {
    const p = PLATFORMS[key];
    sql(`DELETE FROM ${P}smanlaytics_platforms WHERE provider = '${key}'`);

    const label = p.validated ? assert.doesNotMatch : assert.match;

    await check(`${p.name} is listed as installed and ${p.validated ? 'no longer' : ''} marked Experimental`, async () => {
      await page.goto(`${admin}?option=com_smanlaytics&view=platforms`);
      const row = page.locator('#platformsList tbody tr', { has: page.locator('th[scope=row]', { hasText: startsWith(p.name) }) });
      const text = await row.innerText();
      label(text, /Experimental/);
      assert.match(text, /Enabled/);
    });

    let redirectUri = '';
    // TikTok refuses a redirect URI with parameters and LinkedIn drops them.
    const isStatic = /^(tiktok|linkedin)/.test(key);
    await check(`${p.name}: credentials form shows the redirect URI and the requested scopes`, async () => {
      await Promise.all([page.waitForNavigation(), page.locator('#platformsList tbody tr', { has: page.locator('th[scope=row]', { hasText: startsWith(p.name) }) }).locator('button', { hasText: 'Configure' }).click()]);
      redirectUri = await page.inputValue('#smanlaytics-redirect-uri');
      assert.match(redirectUri, isStatic ? /\/media\/com_smanlaytics\/oauth\/callback\.html$/ : /\/administrator\/index\.php\?option=com_smanlaytics&task=oauth\.callback$/);
      const text = await page.locator('#platform-form').innerText();
      for (const hint of p.scopeHints) {
        assert.match(text, hint);
      }
      await page.fill('#jform_client_id', p.clientId);
      await page.fill('#jform_client_secret', 'GOCSPX-not-a-real-secret');
      if (p.ownUrl) {
        await page.fill('#jform_settings_authorization_url', `${p.endpoint}?app_id=${p.clientId}&state=your_custom_params&redirect_uri=${encodeURIComponent(redirectUri)}`);
      }
      await page.check('#jform_enabled1');
      await Promise.all([page.waitForNavigation(), page.evaluate(() => window.Joomla.submitbutton('platform.save'))]);
      assert.match(await message(), /saved/i);
    });

    await check(`${p.name}: the Configure screen explains the setup step by step, with links`, async () => {
      await page.goto(`${admin}?option=com_smanlaytics&view=platforms`);
      await Promise.all([page.waitForNavigation(), page.locator('#platformsList tbody tr', { has: page.locator('th[scope=row]', { hasText: startsWith(p.name) }) }).locator('button', { hasText: 'Configure' }).click()]);
      const steps = page.locator('#smanlaytics-setup ol > li');
      assert.ok(await steps.count() >= 7, `${await steps.count()} steps`);
      const text = await page.locator('#smanlaytics-setup').innerText();
      assert.match(text, /OAuth Redirect URI/);
      assert.match(text, /only views statistics/);
      assert.ok(await page.locator('.smanlaytics-permissions tbody tr').count() >= 1, 'permissions explained');
      assert.doesNotMatch(text, /(PLG|COM)_SMANLAYTICS/);
      const links = await page.locator('#smanlaytics-setup a[target=_blank]').evaluateAll((a) => a.map((x) => [x.href, x.rel]));
      assert.ok(links.length >= 1);
      links.forEach(([href, rel]) => { assert.match(href, /^https:\/\//); assert.match(rel, /noopener/); });
    });

    if (isStatic) {
      await check(`${p.name}: the redirect page passes on only the platform's answer`, async () => {
        const [request] = await Promise.all([
          page.waitForRequest((r) => r.url().includes('/administrator/index.php')),
          page.goto(`${redirectUri}?code=a%2Bb%26c&state=${'0'.repeat(64)}&auth_code=x1&option=com_users&task=user.edit&next=https://evil.test`).catch(() => {}),
        ]);
        const target = new URL(request.url());
        assert.equal(target.origin + target.pathname, admin);
        assert.deepEqual(Object.fromEntries(target.searchParams), { option: 'com_smanlaytics', task: 'oauth.callback', state: '0'.repeat(64), code: 'a+b&c', auth_code: 'x1' });
        await page.waitForLoadState();
      });
    }

    let state = '';
    await check(`${p.name}: Connect sends a correct authorization request`, async () => {
      await page.goto(`${admin}?option=com_smanlaytics&view=connect`);
      const card = page.locator('.card', { has: page.locator('.card-title', { hasText: startsWith(p.name) }) });
      label(await card.innerText(), /Experimental/);
      const token = await page.evaluate(() => window.Joomla.getOptions('csrf.token'));
      const response = await page.request.post(admin, {
        form: { option: 'com_smanlaytics', task: 'oauth.connect', provider: key, [token]: '1' },
        maxRedirects: 0,
      });
      assert.equal(response.status(), 303);
      const url = new URL(response.headers().location);
      assert.equal(url.origin + url.pathname, p.endpoint);
      const q = url.searchParams;
      if (!p.ownUrl) {
        assert.equal(q.get('response_type'), 'code');
        assert.equal(q.get(p.clientIdParam || 'client_id'), p.clientId);
      }
      assert.equal(q.get('redirect_uri'), redirectUri);
      for (const [name, value] of Object.entries(p.params)) {
        assert.equal(q.get(name), value, name);
      }
      assert.match(q.get('state'), /^[a-f0-9]{64}$/);
      if (p.pkce) {
        assert.match(q.get('code_challenge'), /^[A-Za-z0-9_-]{43}$/);
      } else {
        assert.equal(q.get('code_challenge'), null);
      }
      assert.equal(q.get('client_secret'), null);
      state = q.get('state');
    });

    await check(`${p.name}: an "access denied" redirect is handled and stores nothing`, async () => {
      await page.goto(`${redirectUri}${isStatic ? '?' : '&'}error=access_denied&state=${state}`);
      await page.waitForURL(/view=accounts/);
      assert.match(await message(), new RegExp(`${p.name.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')} did not grant access`));
      assert.equal(sql(`SELECT COUNT(*) FROM ${P}smanlaytics_connections WHERE provider = '${key}'`)[0], '0');
    });

    sql(`DELETE FROM ${P}smanlaytics_platforms WHERE provider = '${key}'`);
  }

  await browser.close();

  const failed = results.filter((r) => !r).length;
  console.log(`\n${results.length - failed} passed, ${failed} failed`);
  process.exit(failed ? 1 : 0);
})();
