/**
 * com_smanlaytics chart bootstrap.
 *
 * Renders every <canvas data-smanlaytics-chart="KEY"> with the chart definition passed from PHP
 * through Joomla script options (Joomla.getOptions('com_smanlaytics.charts')). The data always
 * comes from the component's database; this script never creates data of its own.
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */
(() => {
  'use strict';

  const render = () => {
    if (typeof window.Chart === 'undefined' || typeof window.Joomla === 'undefined') {
      return;
    }

    const definitions = window.Joomla.getOptions('com_smanlaytics.charts') || {};

    document.querySelectorAll('canvas[data-smanlaytics-chart]').forEach((canvas) => {
      const definition = definitions[canvas.dataset.smanlayticsChart];

      if (!definition) {
        return;
      }

      // eslint-disable-next-line no-new
      new window.Chart(canvas, definition);
    });
  };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', render);
  } else {
    render();
  }
})();
