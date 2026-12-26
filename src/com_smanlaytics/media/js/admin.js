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
