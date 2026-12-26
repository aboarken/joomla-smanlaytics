/**
 * Redirect address without a query string, for platforms that do not accept one (e.g. TikTok).
 * Passes the platform's answer on to the OAuth callback in the administrator, which checks it.
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */
(() => {
  'use strict';

  const answer = new URLSearchParams(window.location.search);
  const query = new URLSearchParams({ option: 'com_smanlaytics', task: 'oauth.callback' });

  ['state', 'code', 'auth_code', 'error'].forEach((name) => {
    if (answer.has(name)) {
      query.set(name, answer.get(name));
    }
  });

  const root = window.location.pathname.replace(/\/media\/com_smanlaytics\/oauth\/callback\.html$/, '');

  // replace(): the address with the one-time code does not stay in the browser history.
  window.location.replace(`${window.location.origin}${root}/administrator/index.php?${query}`);
})();
