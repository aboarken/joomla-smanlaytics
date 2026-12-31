/**
 * @copyright  (C) 2026 Smanlaytics Project
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
// Copy buttons: data-smanlaytics-copy names the field whose text is copied.
document.addEventListener('click', (event) => {
  const button = event.target.closest('[data-smanlaytics-copy]');

  if (!button) {
    return;
  }

  const field = document.getElementById(button.getAttribute('data-smanlaytics-copy'));

  if (!field) {
    return;
  }

  const done = () => {
    const label = button.querySelector('[data-smanlaytics-copy-label]');

    if (label && button.dataset.copied) {
      label.textContent = button.dataset.copied;
    }
  };

  field.select();

  if (navigator.clipboard && window.isSecureContext) {
    navigator.clipboard.writeText(field.value).then(done).catch(() => {});
  } else if (document.execCommand('copy')) {
    done();
  }
});

// Synchronising and validating can take a while: show that it runs and take no second click.
const showBusy = (button) => {
  if (!button || button.disabled) {
    return;
  }

  const icon = button.querySelector('span[class*="icon-"]') || button.insertBefore(document.createElement('span'), button.firstChild);
  const status = document.createElement('span');

  button.dataset.smanlayticsIcon = icon.className;
  icon.className = 'icon-spinner icon-spin';
  icon.setAttribute('aria-hidden', 'true');
  status.className = 'visually-hidden';
  status.setAttribute('role', 'status');
  button.after(status);
  status.textContent = window.Joomla.Text._('COM_SMANLAYTICS_SYNC_BUSY');
  button.disabled = true;
};

document.addEventListener('click', (event) => {
  const toolbarButton = event.target.closest('joomla-toolbar-button[task^="accounts.sync"]');

  // The toolbar button has sent the form before the click gets here.
  if (toolbarButton) {
    showBusy(toolbarButton.querySelector('button'));
  }
});

document.addEventListener('submit', (event) => {
  if (event.target.matches('[data-smanlaytics-busy]')) {
    showBusy(event.target.querySelector('button[type="submit"]'));
  }
});

// The browser's Back button can show the page as it was left, with the button still busy.
window.addEventListener('pageshow', (event) => {
  if (event.persisted && document.querySelector('[data-smanlaytics-icon]')) {
    window.location.reload();
  }
});
