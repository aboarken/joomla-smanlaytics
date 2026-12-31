/**
 * End-to-end test of synchronisation against the stub platform (tests/fixtures/oauth-stub) and the
 * test-only stub provider plugin. All analytics values come from the stub and are FIXTURE values.
 *
 * Covers: manual "Sync now", the first (backfill) and an incremental run, missing values not stored
 * as 0, posts, post metrics and audience, a rate limit pausing the platform, a temporary failure
 * being retried, a permission failure in one step leaving the rest, an authorization failure
 * marking the account, the scheduled tasks run from the CLI, the clean-up task, escaping of
 * platform text, and disconnect deleting the data.
 *
 * Environment: as for oauth-flow.cjs, plus CONTAINER (the Joomla container, e.g. j6).
 */
'use strict';

const assert = require('node:assert/strict');
const { execSync } = require('node:child_process');
const { chromium } = require('playwright');

const base = (process.env.JOOMLA_URL || 'http://localhost:8080').replace(/\/$/, '');
const admin = `${base}/administrator/index.php`;
const P = process.env.DB_PREFIX || 'joom_';
const CONTAINER = process.env.CONTAINER || 'j6';

const sql = (statement) => execSync(`${process.env.DB_EXEC} ${JSON.stringify(statement)}`, { encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore'] })
  .split('\n').map((l) => l.trim()).filter((l) => l && !l.startsWith('mysql:'));
const one = (statement) => sql(statement)[0];
const cli = (args) => execSync(`docker exec -u www-data ${CONTAINER} php cli/joomla.php ${args}`, { encoding: 'utf8' });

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

const utcDate = (offsetDays) => {
  const d = new Date(Date.now() + offsetDays * 86400000);
  return d.toISOString().slice(0, 10);
};

(async () => {
  const proxyServer = process.env.HTTPS_PROXY || process.env.https_proxy;
  const browser = await chromium.launch({
    args: [`--host-resolver-rules=MAP oauthstub.test:443 ${process.env.STUB_ADDR || '127.0.0.1:8443'}`],
    ...(proxyServer ? { proxy: { server: proxyServer, bypass: 'oauthstub.test,localhost,127.0.0.1' } } : {}),
  });
  const context = await browser.newContext({ ignoreHTTPSErrors: true, viewport: { width: 1400, height: 1000 } });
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

  const syncNow = async (name = 'Stub Page A') => {
    await page.goto(`${admin}?option=com_smanlaytics&view=accounts`);
    await page.locator('#accountsList tbody tr', { hasText: name }).locator('input[name="cid[]"]').check();
    await Promise.all([page.waitForNavigation(), page.evaluate(() => window.Joomla.submitbutton('accounts.sync'))]);
    return message(page);
  };

  const accountId = () => one(`SELECT id FROM ${P}smanlaytics_accounts WHERE external_id = 'stubuser1-acct-A'`);
  const lastJob = () => sql(`SELECT status, attempts, error_code, trigger_src FROM ${P}smanlaytics_sync_jobs ORDER BY id DESC`)[0].split('\t');
  const releaseQueue = () => {
    sql(`UPDATE ${P}smanlaytics_sync_jobs SET next_run_at = '2000-01-01 00:00:00' WHERE status = 'queued'`);
    sql(`DELETE FROM ${P}smanlaytics_rate_limits`);
  };

  // Clean start: no accounts, no stub state, credentials for the stub platform.
  await stub('op=reset');
  for (const t of ['accounts', 'connections', 'tokens', 'metrics_daily', 'posts', 'post_metrics', 'audience', 'sync_jobs', 'rate_limits', 'platforms']) {
    sql(`DELETE FROM ${P}smanlaytics_${t}`);
  }

  await check('Set up: credentials saved and account "Stub Page A" connected', async () => {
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
    await page.locator('#pendingList tbody tr', { hasText: 'Stub Page A' }).locator('input[name="cid[]"]').check();
    await Promise.all([page.waitForNavigation(), page.click('button:has-text("Add Selected Accounts")')]);
    assert.equal(one(`SELECT status FROM ${P}smanlaytics_accounts`), 'active');
  });

  await check('Sync now: first run back-fills 90 days and reports one job', async () => {
    const msg = await syncNow();
    assert.match(msg, /Stub Page A[^:]*: synchronised\./);
    assert.match(page.url(), /view=syncjobs/);
    assert.deepEqual(lastJob().slice(0, 1), ['done']);
    const id = accountId();
    assert.equal(one(`SELECT COUNT(*) FROM ${P}smanlaytics_metrics_daily WHERE account_id = ${id} AND metric_key = 'core.impressions'`), '90');
    assert.equal(one(`SELECT MIN(metric_date) FROM ${P}smanlaytics_metrics_daily WHERE account_id = ${id} AND metric_key = 'core.impressions'`), utcDate(-90));
    assert.equal(one(`SELECT MAX(metric_date) FROM ${P}smanlaytics_metrics_daily WHERE account_id = ${id} AND metric_key = 'core.impressions'`), utcDate(-1));
    const day = utcDate(-5);
    assert.equal(Number(one(`SELECT value FROM ${P}smanlaytics_metrics_daily WHERE account_id = ${id} AND metric_key = 'core.impressions' AND metric_date = '${day}'`)), 1000 + Number(day.slice(8)));
    assert.equal(Number(one(`SELECT value FROM ${P}smanlaytics_metrics_daily WHERE account_id = ${id} AND metric_key = 'core.followers' AND metric_date = '${utcDate(0)}'`)), 4321);
  });

  await check('A value the platform did not report is missing, not 0', async () => {
    const id = accountId();
    // Every 15th of a month in the back-filled range, as a portable IN list.
    const days = Array.from({ length: 90 }, (_, i) => utcDate(-1 - i)).filter((d) => d.endsWith('-15')).map((d) => `'${d}'`).join(',');
    const fifteenths = Number(one(`SELECT COUNT(*) FROM ${P}smanlaytics_metrics_daily WHERE account_id = ${id} AND metric_key = 'core.impressions' AND metric_date IN (${days})`));
    const engagements15 = Number(one(`SELECT COUNT(*) FROM ${P}smanlaytics_metrics_daily WHERE account_id = ${id} AND metric_key = 'core.engagements' AND metric_date IN (${days})`));
    assert.ok(fifteenths >= 2, 'expected at least two 15ths in 90 days');
    assert.equal(engagements15, 0);
    assert.equal(one(`SELECT COUNT(*) FROM ${P}smanlaytics_metrics_daily WHERE account_id = ${id} AND value = 0`), '0');
  });

  await check('Posts (two pages), post metrics and audience are stored', async () => {
    const id = accountId();
    assert.equal(one(`SELECT COUNT(*) FROM ${P}smanlaytics_posts WHERE account_id = ${id}`), '3');
    assert.equal(Number(one(`SELECT pm.value FROM ${P}smanlaytics_post_metrics pm JOIN ${P}smanlaytics_posts p ON p.id = pm.post_id WHERE p.external_id = 'p1' AND pm.metric_key = 'core.video_views'`)), 150);
    assert.equal(one(`SELECT COUNT(*) FROM ${P}smanlaytics_audience WHERE account_id = ${id}`), '2');
    assert.ok(one(`SELECT last_success_at FROM ${P}smanlaytics_accounts WHERE id = ${id}`));
  });

  await check('Incremental run re-fetches only the trailing days and adds no duplicates', async () => {
    const before = await stub('op=stats');
    const callsBefore = before.api_calls.length;
    await new Promise((r) => setTimeout(r, 1100));
    const msg = await syncNow();
    assert.match(msg, /Stub Page A[^:]*: synchronised\./);
    const id = accountId();
    assert.equal(one(`SELECT COUNT(*) FROM ${P}smanlaytics_metrics_daily WHERE account_id = ${id} AND metric_key = 'core.impressions'`), '90');
    assert.equal(one(`SELECT COUNT(*) FROM ${P}smanlaytics_posts WHERE account_id = ${id}`), '3');
    const calls = (await stub('op=stats')).api_calls.slice(callsBefore);
    assert.deepEqual(calls.filter((c) => c === 'daily').length, 1);
    // Only the three trailing days were written again.
    const latest = one(`SELECT MAX(fetched_at) FROM ${P}smanlaytics_metrics_daily WHERE account_id = ${id} AND metric_key = 'core.impressions'`);
    const rewritten = sql(`SELECT metric_date FROM ${P}smanlaytics_metrics_daily WHERE account_id = ${id} AND metric_key = 'core.impressions' AND fetched_at = '${latest}' ORDER BY metric_date`);
    assert.deepEqual(rewritten, [utcDate(-3), utcDate(-2), utcDate(-1)]);
  });

  await check('Rate limit: the job waits, the platform is paused, nothing else is called', async () => {
    await stub('op=fail&api=daily&status=429&retry_after=600');
    const msg = await syncNow();
    assert.match(msg, /Stub Page A[^:]*: not finished\. The platform's request limit was reached\. Next attempt/);
    assert.equal(lastJob()[0], 'queued');
    assert.ok(one(`SELECT paused_until FROM ${P}smanlaytics_rate_limits WHERE provider = 'stubprovider'`));
    const callsBefore = (await stub('op=stats')).api_calls.length;
    sql(`UPDATE ${P}smanlaytics_sync_jobs SET next_run_at = '2000-01-01 00:00:00' WHERE status = 'queued'`);
    await syncNow();
    assert.equal(lastJob()[0], 'queued', 'job ran while the platform was paused');
    assert.equal((await stub('op=stats')).api_calls.length, callsBefore);
    releaseQueue();
    await syncNow();
    assert.equal(lastJob()[0], 'done');
  });

  await check('A job stopped by a rate limit continues where it stopped (platforms read in steps)', async () => {
    const steps = 'tmp/smanlaytics-stub-steps';
    execSync(`docker exec -u www-data ${process.env.CONTAINER} touch ${steps}`);
    try {
      const id = accountId();
      const days = () => one(`SELECT COUNT(*) FROM ${P}smanlaytics_metrics_daily WHERE account_id = ${id} AND metric_key = 'core.impressions'`);
      sql(`DELETE FROM ${P}smanlaytics_metrics_daily WHERE account_id = ${id}`);
      // As for an account that was never read: no stored position either.
      sql(`UPDATE ${P}smanlaytics_accounts SET params = '{}' WHERE id = ${id}`);
      await new Promise((r) => setTimeout(r, 1100));
      const start = (await stub('op=stats')).api_calls.length;
      const count = async (op) => (await stub('op=stats')).api_calls.slice(start).filter((c) => c === op).length;
      await stub('op=fail&api=daily&status=429&retry_after=600&after=1');
      await syncNow();
      assert.equal(lastJob()[0], 'queued');
      assert.equal(days(), '30', 'the first step was not kept');
      releaseQueue();
      await stub('op=fail&api=audience&status=429&retry_after=600');
      await syncNow();
      assert.equal(lastJob()[0], 'queued');
      assert.equal(days(), '90');
      assert.equal(await count('daily'), 4, 'stored days were read again');
      releaseQueue();
      await syncNow();
      assert.equal(lastJob()[0], 'done');
      assert.equal(await count('daily'), 4);
      assert.equal(await count('postmetrics'), 1, 'stored post figures were read again');
    } finally {
      execSync(`docker exec ${process.env.CONTAINER} rm -f ${steps}`);
    }
  });

  await check('A job that keeps crashing is failed instead of starting again for ever', async () => {
    const job = one(`SELECT MAX(id) FROM ${P}smanlaytics_sync_jobs`);
    const state = () => one(`SELECT status FROM ${P}smanlaytics_sync_jobs WHERE id = ${job}`);
    const crash = (attempts) => sql(`UPDATE ${P}smanlaytics_sync_jobs SET status = 'running', attempts = ${attempts}, started_at = '2020-01-01 00:00:00' WHERE id = ${job}`);
    crash(4);
    await syncNow();
    assert.equal(state(), 'failed');
    assert.match(one(`SELECT error_message FROM ${P}smanlaytics_sync_jobs WHERE id = ${job}`), /stopped unexpectedly/);
    assert.equal(lastJob()[0], 'done', 'the click did not start a new job');
    crash(0);
    await syncNow();
    assert.equal(state(), 'done');
  });

  await check('Temporary failure: retried later with one attempt counted, then succeeds', async () => {
    await stub('op=fail&api=posts&status=503');
    await syncNow();
    const [status, attempts] = lastJob();
    assert.equal(status, 'queued');
    assert.equal(attempts, '1');
    const next = one(`SELECT next_run_at FROM ${P}smanlaytics_sync_jobs ORDER BY id DESC`);
    assert.ok(new Date(`${next.replace(' ', 'T')}Z`) > new Date(Date.now() + 4 * 60000), `retry too early: ${next}`);
    releaseQueue();
    await syncNow();
    assert.equal(lastJob()[0], 'done');
  });

  const behave = (what) => execSync(`docker exec -u www-data ${CONTAINER} sh -c ${JSON.stringify(what ? `echo ${what} > tmp/smanlaytics-stub-behaviour` : 'rm -f tmp/smanlaytics-stub-behaviour')}`);

  await check('Sync now starts a job that waits for its next attempt', async () => {
    await stub('op=fail&api=posts&status=503');
    assert.match(await syncNow(), /Stub Page A[^:]*: not finished\. .+ Next attempt/);
    assert.equal(lastJob()[0], 'queued');
    assert.match(await syncNow(), /Stub Page A[^:]*: synchronised\./);
    assert.equal(lastJob()[0], 'done');
  });

  await check('A sync the server stopped does not block the account and continues where it stopped', async () => {
    const start = (await stub('op=stats')).api_calls.length;
    try {
      behave('exit:posts');
      await page.goto(`${admin}?option=com_smanlaytics&view=accounts`);
      await page.locator('#accountsList tbody tr', { hasText: 'Stub Page A' }).locator('input[name="cid[]"]').check();
      await Promise.all([page.waitForNavigation(), page.evaluate(() => window.Joomla.submitbutton('accounts.sync'))]);
      assert.deepEqual(lastJob().slice(0, 3), ['queued', '1', 'interrupted']);
    } finally {
      behave('');
    }
    assert.match(await syncNow(), /Stub Page A[^:]*: synchronised\./);
    assert.equal((await stub('op=stats')).api_calls.slice(start).filter((c) => c === 'daily').length, 1, 'daily figures were read again');
  });

  await check('A sync that was killed: taken over after 5 minutes, before that the message says it is running', async () => {
    const job = one(`SELECT MAX(id) FROM ${P}smanlaytics_sync_jobs`);
    const ago = (minutes) => new Date(Date.now() - minutes * 60000).toISOString().slice(0, 19).replace('T', ' ');
    const kill = (minutes) => sql(`UPDATE ${P}smanlaytics_sync_jobs SET status = 'running', claimed_by = 'manual:test', started_at = '${ago(minutes)}' WHERE id = ${job}`);
    kill(2);
    assert.match(await syncNow(), /already running since/);
    kill(6);
    assert.match(await syncNow(), /Stub Page A[^:]*: synchronised\./);
  });

  await check('A program error is named, keeps secrets out and does not block the account', async () => {
    try {
      behave('error:snapshot');
      const msg = await syncNow();
      assert.match(msg, /Stub Page A[^:]*: not synchronised\. Unexpected error \(TypeError, StubOAuthProvider\.php:\d+\)/);
      assert.doesNotMatch(msg, /STUB-SECRET/);
      assert.equal(one(`SELECT COUNT(*) FROM ${P}smanlaytics_logs WHERE message LIKE '%STUB-SECRET%'`), '0');
    } finally {
      behave('');
    }
    assert.match(await syncNow(), /Stub Page A[^:]*: synchronised\./);
  });

  await check('A sync longer than the time limit stores its progress and continues with the next click', async () => {
    const start = (await stub('op=stats')).api_calls.length;
    try {
      behave('slow:daily');
      assert.match(await syncNow(), /first part is stored/);
      assert.deepEqual(lastJob().slice(0, 3), ['queued', '0', 'continues']);
    } finally {
      behave('');
    }
    assert.match(await syncNow(), /Stub Page A[^:]*: synchronised\./);
    const calls = (await stub('op=stats')).api_calls.slice(start);
    assert.equal(calls.filter((c) => c === 'daily').length, 1);
    assert.equal(calls.filter((c) => c === 'snapshot').length, 1);
    assert.equal(calls.filter((c) => c === 'audience').length, 1);
  });

  await check('A disabled account: the message says so', async () => {
    sql(`UPDATE ${P}smanlaytics_accounts SET state = 0`);
    assert.match(await syncNow(), /Stub Page A[^:]*: not synchronised\. The account is disabled/);
    await page.goto(`${admin}?option=com_smanlaytics&view=syncjobs`);
    await Promise.all([page.waitForNavigation(), page.locator('#toolbar-sync button').click()]);
    assert.match(await message(page), /no enabled account/);
    sql(`UPDATE ${P}smanlaytics_accounts SET state = 1`);
  });

  await check('Synchronization screen: "Sync All Accounts Now" works, also while the list is empty', async () => {
    for (const empty of [false, true]) {
      if (empty) sql(`DELETE FROM ${P}smanlaytics_sync_jobs`);
      await page.goto(`${admin}?option=com_smanlaytics&view=syncjobs`);
      // The answer is held back until the button was looked at: it must show that work is going on.
      let release;
      const held = new Promise((resolve) => { release = resolve; });
      await page.route('**/administrator/index.php**', async (route) => {
        if (route.request().method() === 'POST') await held;
        await route.continue();
      });
      const done = page.waitForNavigation();
      await page.locator('#toolbar-sync button').click({ noWaitAfter: true });
      const button = await page.evaluate(() => {
        const b = document.querySelector('#toolbar-sync button');
        return [b.disabled, document.querySelector('#toolbar-sync [role="status"]')?.textContent ?? ''];
      });
      release();
      await done;
      await page.unroute('**/administrator/index.php**');
      assert.equal(button[0], true, 'the button can be clicked twice');
      assert.match(button[1], /Working/);
      assert.match(await message(page), /Stub Page A[^:]*: synchronised\./);
    }
  });

  await check('An account with more posts than one run reads gets the older ones in the next runs', async () => {
    const id = accountId();
    const posts = () => one(`SELECT COUNT(*) FROM ${P}smanlaytics_posts WHERE account_id = ${id} AND external_id LIKE 'q%'`);
    const cursor = () => one(`SELECT params FROM ${P}smanlaytics_accounts WHERE id = ${id}`);
    await stub('op=many_posts');
    await syncNow();
    assert.equal(posts(), '5');
    assert.match(cursor(), /"posts_cursor":"6"/);
    await syncNow();
    assert.equal(posts(), '8');
    assert.doesNotMatch(cursor(), /posts_cursor/);
    const before = (await stub('op=stats')).api_calls.filter((c) => c === 'posts').length;
    await syncNow();
    assert.equal((await stub('op=stats')).api_calls.filter((c) => c === 'posts').length - before, 2, 'a caught-up account reads two pages');
    await stub('op=reset_posts');
    sql(`DELETE FROM ${P}smanlaytics_posts WHERE account_id = ${id} AND external_id LIKE 'q%'`);
  });

  await check('The account time zone does not move the days of a platform that reports in UTC', async () => {
    const id = accountId();
    // A zone in which "yesterday" differs from yesterday in UTC at this hour.
    const zone = new Date().getUTCHours() >= 10 ? 'Pacific/Kiritimati' : 'Pacific/Pago_Pago';
    sql(`UPDATE ${P}smanlaytics_accounts SET timezone = '${zone}' WHERE id = ${id}`);
    sql(`DELETE FROM ${P}smanlaytics_metrics_daily WHERE account_id = ${id} AND metric_key = 'core.impressions'`);
    await new Promise((r) => setTimeout(r, 1100));
    await syncNow();
    assert.equal(one(`SELECT MAX(metric_date) FROM ${P}smanlaytics_metrics_daily WHERE account_id = ${id} AND metric_key = 'core.impressions'`), utcDate(-1));
    sql(`UPDATE ${P}smanlaytics_accounts SET timezone = 'UTC' WHERE id = ${id}`);
  });

  await check('Two jobs of one account never run at the same time', async () => {
    const id = accountId();
    sql(`INSERT INTO ${P}smanlaytics_sync_jobs (account_id, job_type, status, trigger_src, next_run_at, started_at, created, created_by, cursor_data, claimed_by) VALUES (${id}, 'full', 'running', 'scheduled', '2000-01-01 00:00:00', '${new Date().toISOString().slice(0, 19).replace('T', ' ')}', '2000-01-01 00:00:00', 0, '', 'other-worker')`);
    const running = one(`SELECT MAX(id) FROM ${P}smanlaytics_sync_jobs`);
    sql(`INSERT INTO ${P}smanlaytics_sync_jobs (account_id, job_type, status, trigger_src, next_run_at, created, created_by, cursor_data) VALUES (${id}, 'full', 'queued', 'scheduled', '2000-01-01 00:00:00', '2000-01-01 00:00:00', 0, '')`);
    const waiting = one(`SELECT MAX(id) FROM ${P}smanlaytics_sync_jobs`);
    try {
      assert.match(await syncNow(), /already running since/);
      assert.equal(one(`SELECT status FROM ${P}smanlaytics_sync_jobs WHERE id = ${waiting}`), 'queued');
    } finally {
      sql(`DELETE FROM ${P}smanlaytics_sync_jobs WHERE id IN (${running}, ${waiting})`);
    }
  });

  await check('Permission failure in one step: job partly done, other data stored, account stays active', async () => {
    await stub('op=fail&api=audience&status=403');
    const fetchedBefore = one(`SELECT MAX(fetched_at) FROM ${P}smanlaytics_metrics_daily`);
    await new Promise((r) => setTimeout(r, 1100));
    await syncNow();
    const [status, , code] = lastJob();
    assert.equal(status, 'partial');
    assert.equal(code, 'partial');
    assert.ok(one(`SELECT MAX(fetched_at) FROM ${P}smanlaytics_metrics_daily`) > fetchedBefore);
    const id = accountId();
    assert.equal(one(`SELECT status FROM ${P}smanlaytics_accounts WHERE id = ${id}`), 'active');
    assert.match(one(`SELECT last_error_message FROM ${P}smanlaytics_accounts WHERE id = ${id}`), /audience/);
    await page.goto(`${admin}?option=com_smanlaytics&view=syncjobs`);
    assert.match(await page.locator('#j-main-container').innerText(), /Partly done/);
  });

  await check('Platform text is escaped on the Content Performance screen', async () => {
    await page.goto(`${admin}?option=com_smanlaytics&view=posts`);
    const text = await page.locator('#j-main-container').innerText();
    assert.match(text, /Fixture post <b>one<\/b>/);
  });

  let taskId = '';
  await check('The three scheduled task types are offered in System > Scheduled Tasks', async () => {
    await page.goto(`${base}/administrator/index.php?option=com_scheduler&view=select`);
    const text = await page.locator('#content').innerText();
    for (const t of ['Synchronise accounts', 'Refresh access tokens', 'Delete old data']) {
      assert.match(text, new RegExp(t));
    }
  });

  await check('Scheduled sync task created in the UI and run from the CLI', async () => {
    await page.goto(`${base}/administrator/index.php?option=com_scheduler&task=task.add&type=smanlaytics.sync`);
    await page.fill('#jform_title', 'Smanlaytics sync (test)');
    await page.fill('#jform_execution_rules_interval_minutes', '15');
    await Promise.all([page.waitForNavigation(), page.evaluate(() => window.Joomla.submitbutton('task.save'))]);
    taskId = one(`SELECT id FROM ${P}scheduler_tasks WHERE type = 'smanlaytics.sync' ORDER BY id DESC`);
    assert.ok(taskId, 'task not saved');
    sql(`UPDATE ${P}smanlaytics_accounts SET last_sync_at = NULL`);
    const jobsBefore = Number(one(`SELECT COUNT(*) FROM ${P}smanlaytics_sync_jobs`));
    const out = cli(`scheduler:run --id=${taskId}`);
    assert.match(out, /processed in [0-9.]+ seconds/);
    assert.equal(Number(one(`SELECT COUNT(*) FROM ${P}smanlaytics_sync_jobs`)), jobsBefore + 1);
    const [status, , , trigger] = lastJob();
    assert.equal(trigger, 'scheduled');
    assert.equal(status, 'done');
    assert.match(one(`SELECT last_exit_code FROM ${P}scheduler_tasks WHERE id = ${taskId}`), /^0$/);
  });

  await check('An account that is not due is not queued by the scheduled task', async () => {
    const jobsBefore = Number(one(`SELECT COUNT(*) FROM ${P}smanlaytics_sync_jobs`));
    cli(`scheduler:run --id=${taskId}`);
    assert.equal(Number(one(`SELECT COUNT(*) FROM ${P}smanlaytics_sync_jobs`)), jobsBefore);
  });

  await check('Clean-up task deletes old jobs, and LinkedIn data after the year LinkedIn allows', async () => {
    const NOW = '2026-01-01 00:00:00';
    for (const [id, provider] of [[981, 'linkedin'], [982, 'linkedinads'], [983, 'youtube']]) {
      sql(`INSERT INTO ${P}smanlaytics_accounts (id, provider, network, currency, external_id, name, status, params, created, modified) VALUES (${id}, '${provider}', '${provider}', '', 'fixture-${id}', 'Fixture ${id}', 'disabled', '{}', '${NOW}', '${NOW}')`);
      sql(`INSERT INTO ${P}smanlaytics_posts (id, account_id, external_id, post_type, title) VALUES (${id}, ${id}, 'fixture', 'post', 'Fixture')`);
      for (const date of [utcDate(-400), utcDate(-300)]) {
        sql(`INSERT INTO ${P}smanlaytics_metrics_daily (account_id, metric_date, metric_key, value, kind, origin, source_metric, fetched_at) VALUES (${id}, '${date}', 'core.impressions', 1, 'counter', 'organic', 'fixture', '${NOW}')`);
        sql(`INSERT INTO ${P}smanlaytics_post_metrics (post_id, capture_date, metric_key, value) VALUES (${id}, '${date}', 'core.impressions', 1)`);
      }
    }
    sql(`UPDATE ${P}smanlaytics_sync_jobs SET created = '2020-01-01 00:00:00' WHERE id = (SELECT id FROM (SELECT MIN(id) AS id FROM ${P}smanlaytics_sync_jobs) x)`);
    const before = Number(one(`SELECT COUNT(*) FROM ${P}smanlaytics_sync_jobs`));
    await page.goto(`${base}/administrator/index.php?option=com_scheduler&task=task.add&type=smanlaytics.cleanup`);
    await page.fill('#jform_title', 'Smanlaytics clean-up (test)');
    await page.fill('#jform_execution_rules_interval_minutes', '15');
    await Promise.all([page.waitForNavigation(), page.evaluate(() => window.Joomla.submitbutton('task.save'))]);
    const id = one(`SELECT id FROM ${P}scheduler_tasks WHERE type = 'smanlaytics.cleanup' ORDER BY id DESC`);
    cli(`scheduler:run --id=${id}`);
    assert.equal(Number(one(`SELECT COUNT(*) FROM ${P}smanlaytics_sync_jobs`)), before - 1);
    const kept = (table, column) => [981, 982, 983].map((x) => Number(one(`SELECT COUNT(*) FROM ${P}smanlaytics_${table} WHERE ${column} = ${x}`)));
    assert.deepEqual(kept('metrics_daily', 'account_id'), [1, 1, 2]);
    assert.deepEqual(kept('post_metrics', 'post_id').slice(0, 2), [1, 1]);
    for (const [table, column] of [['post_metrics', 'post_id'], ['posts', 'account_id'], ['metrics_daily', 'account_id'], ['accounts', 'id']]) {
      sql(`DELETE FROM ${P}smanlaytics_${table} WHERE ${column} IN (981, 982, 983)`);
    }
    sql(`DELETE FROM ${P}scheduler_tasks WHERE id = ${id}`);
  });

  await check('Authorization failure during sync marks the account "Reauthorisation required"', async () => {
    await stub('op=fail&api=snapshot&status=401');
    await syncNow();
    assert.equal(lastJob()[0], 'failed');
    assert.equal(one(`SELECT status FROM ${P}smanlaytics_accounts WHERE id = ${accountId()}`), 'reauth_required');
    // Not queued again by the scheduled task while it needs reauthorisation.
    sql(`UPDATE ${P}smanlaytics_accounts SET last_sync_at = NULL`);
    const jobsBefore = Number(one(`SELECT COUNT(*) FROM ${P}smanlaytics_sync_jobs`));
    cli(`scheduler:run --id=${taskId}`);
    assert.equal(Number(one(`SELECT COUNT(*) FROM ${P}smanlaytics_sync_jobs`)), jobsBefore);
  });

  await check('Search ignores upper and lower case and takes % literally', async () => {
    const rows = async (term) => {
      await page.goto(`${admin}?option=com_smanlaytics&view=accounts&filter[search]=${encodeURIComponent(term)}`);
      return page.locator('#accountsList tbody tr').count();
    };
    assert.equal(await rows('STUB page a'), 1);
    assert.equal(await rows('100%'), 0);
    await rows('');
  });

  await check('An account left open by another user can be checked in from the list', async () => {
    const id = accountId();
    const other = one(`SELECT id FROM ${P}users WHERE username = 'manager1'`);
    sql(`UPDATE ${P}smanlaytics_accounts SET checked_out = ${other}, checked_out_time = '2026-01-01 00:00:00' WHERE id = ${id}`);
    await page.goto(`${admin}?option=com_smanlaytics&view=accounts`);
    const button = page.locator('#accountsList tbody tr', { hasText: 'Stub Page A' }).locator('[data-item-task="accounts.checkin"]');
    assert.equal(await button.count(), 1, 'no check-in button');
    await Promise.all([page.waitForNavigation(), button.click()]);
    assert.match(await message(page), /checked in/i);
    assert.ok(['NULL', '0', '', undefined].includes(one(`SELECT checked_out FROM ${P}smanlaytics_accounts WHERE id = ${id}`)));
  });

  await check('Disconnecting deletes the account\'s analytics, posts and jobs', async () => {
    const id = accountId();
    await page.goto(`${admin}?option=com_smanlaytics&view=accounts`);
    await page.locator('#accountsList tbody tr', { hasText: 'Stub Page A' }).locator('input[name="cid[]"]').check();
    page.once('dialog', (d) => d.accept());
    await Promise.all([page.waitForNavigation(), page.evaluate(() => window.Joomla.submitbutton('accounts.delete'))]);
    for (const t of ['metrics_daily', 'posts', 'audience', 'sync_jobs']) {
      assert.equal(one(`SELECT COUNT(*) FROM ${P}smanlaytics_${t} WHERE account_id = ${id}`), '0', t);
    }
    assert.equal(one(`SELECT COUNT(*) FROM ${P}smanlaytics_post_metrics`), '0');
  });

  if (taskId) {
    sql(`DELETE FROM ${P}scheduler_tasks WHERE id = ${taskId}`);
  }
  sql(`DELETE FROM ${P}smanlaytics_platforms WHERE provider = 'stubprovider'`);

  await browser.close();
  const failed = results.filter(([s]) => s === 'FAIL').length;
  console.log(`\n${results.length - failed} passed, ${failed} failed`);
  process.exit(failed ? 1 : 0);
})();
