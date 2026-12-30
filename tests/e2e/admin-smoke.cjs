/**
 * Administrator smoke test for com_smanlaytics.
 *
 * Logs in to a Joomla administrator, opens every component screen and fails if a page
 * returns an error, shows PHP warnings/notices/deprecations, or shows an untranslated
 * COM_SMANLAYTICS_ language key. Also opens Joomla's Scheduled Tasks screens.
 *
 * Usage:
 *   JOOMLA_URL=http://localhost:8080 JOOMLA_USER=admin JOOMLA_PASS=secret \
 *   [SCREENSHOT_DIR=/path] node tests/e2e/admin-smoke.cjs
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */
'use strict';

const { chromium } = require('playwright');

const base = (process.env.JOOMLA_URL || 'http://localhost:8080').replace(/\/$/, '');
const user = process.env.JOOMLA_USER || 'admin';
const pass = process.env.JOOMLA_PASS;
const shots = process.env.SCREENSHOT_DIR || '';

if (!pass) {
  console.error('JOOMLA_PASS is required');
  process.exit(2);
}

const views = [
  'dashboard', 'accounts', 'platforms', 'analytics', 'ads', 'posts',
  'audience', 'reports', 'syncjobs', 'logs', 'diagnostics', 'connect', 'validate',
];

const phpProblem = /<b>(Warning|Notice|Deprecated|Fatal error|Parse error)<\/b>|(Warning|Deprecated|Notice): .+ in \/.+ on line \d+/;

(async () => {
  const browser = await chromium.launch();
  const page = await browser.newPage({ viewport: { width: 1400, height: 1000 } });
  const failures = [];
  const consoleErrors = [];

  page.on('console', (msg) => {
    if (msg.type() === 'error') {
      consoleErrors.push(`${page.url()}: ${msg.text()}`);
    }
  });

  await page.goto(`${base}/administrator/index.php`);
  await page.fill('#mod-login-username', user);
  await page.fill('#mod-login-password', pass);
  await Promise.all([page.waitForNavigation(), page.click('#btn-login-submit')]);

  if (!(await page.locator('#header').count())) {
    console.error('Login failed');
    await browser.close();
    process.exit(1);
  }

  const targets = views.map((v) => [v, `${base}/administrator/index.php?option=com_smanlaytics&view=${v}`]);
  targets.push(['options', `${base}/administrator/index.php?option=com_config&view=component&component=com_smanlaytics`]);

  // Joomla's own screens that load this package's task plugin: an error there stops every scheduled task.
  targets.push(['scheduled tasks', `${base}/administrator/index.php?option=com_scheduler&view=tasks`, 'Scheduled Tasks']);
  targets.push(['new scheduled task', `${base}/administrator/index.php?option=com_scheduler&view=select&layout=default`, 'Scheduled Tasks', 'Social Media Analytics']);

  for (const [name, url, coreTitle, mustShow] of targets) {
    const response = await page.goto(url, { waitUntil: 'networkidle' });
    const status = response ? response.status() : 0;
    const html = await page.content();
    const text = await page.locator('body').innerText();
    const problems = [];

    if (status !== 200) {
      problems.push(`HTTP ${status}`);
    }

    // A redirect (for example to the login page or the home dashboard) means the screen was not shown.
    if (page.url() !== url) {
      problems.push(`Redirected to ${page.url()}`);
    }

    const expectedTitle = coreTitle || (name === 'options' ? 'Social Media Analytics' : 'Social Media Analytics:');
    const title = await page.locator('.page-title').first().innerText().catch(() => '');
    if (!title.includes(expectedTitle)) {
      problems.push(`Unexpected page title "${title}"`);
    }

    if (mustShow && !text.includes(mustShow)) {
      problems.push(`"${mustShow}" is not shown`);
    }

    const php = html.match(phpProblem);
    if (php) {
      problems.push(`PHP message: ${php[0].slice(0, 200)}`);
    }

    const untranslated = text.match(/COM_SMANLAYTICS_[A-Z0-9_]+/gi);
    if (untranslated) {
      problems.push(`Untranslated keys: ${[...new Set(untranslated)].join(', ')}`);
    }

    if (await page.locator('.alert-danger, #system-message-container .alert-error').count()) {
      problems.push(`Error message: ${(await page.locator('.alert-danger').first().innerText()).slice(0, 200)}`);
    }

    if (shots) {
      await page.screenshot({ path: `${shots}/${name}.png`, fullPage: true });
    }

    console.log(`${problems.length ? 'FAIL' : 'ok  '} ${name}${problems.length ? ' - ' + problems.join(' | ') : ''}`);

    if (problems.length) {
      failures.push(name);
    }
  }

  if (consoleErrors.length) {
    console.log('Browser console errors:\n  ' + consoleErrors.join('\n  '));
  }

  await browser.close();
  process.exit(failures.length || consoleErrors.length ? 1 : 0);
})();
