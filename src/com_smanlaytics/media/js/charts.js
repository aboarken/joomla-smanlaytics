/**
 * com_smanlaytics charts.
 *
 * Renders every <canvas data-smanlaytics-chart="ID"> from the definition the page passed through
 * Joomla script options (Joomla.getOptions('com_smanlaytics.charts')). The data always comes from
 * the component's database; this script never creates data.
 *
 * Definition: { type: 'line'|'bar', labels: [...], horizontal: bool, percent: bool,
 *               datasets: [{ label, slot (1-8, 0 = neutral), data: [number|null] }] }
 *
 * Colours come from CSS custom properties (media/css/admin.css), so light and dark mode each use
 * their own validated palette steps; charts are redrawn when the colour scheme changes.
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */
(() => {
  'use strict';

  const charts = [];

  const css = (name) => getComputedStyle(document.documentElement).getPropertyValue(name).trim()
    || getComputedStyle(document.body).getPropertyValue(name).trim();

  const theme = (root) => {
    const style = getComputedStyle(root);
    const v = (name) => style.getPropertyValue(name).trim() || css(name);
    return {
      series: (slot) => v(`--smanlaytics-series-${slot >= 1 && slot <= 8 ? slot : 0}`),
      ink: v('--smanlaytics-ink'),
      inkSecondary: v('--smanlaytics-ink-secondary'),
      grid: v('--smanlaytics-grid'),
      axis: v('--smanlaytics-axis'),
      surface: v('--smanlaytics-surface'),
    };
  };

  const locale = document.documentElement.lang || undefined;

  const formatter = (percent) => {
    const number = new Intl.NumberFormat(locale, { maximumFractionDigits: 2 });
    const pct = new Intl.NumberFormat(locale, { style: 'percent', maximumFractionDigits: 2 });
    return (value) => (value === null || value === undefined ? '—' : (percent ? pct.format(value) : number.format(value)));
  };

  const compact = new Intl.NumberFormat(locale, { notation: 'compact', maximumFractionDigits: 1 });

  const build = (definition, colors) => {
    const isLine = definition.type === 'line';
    const horizontal = !!definition.horizontal;
    const format = formatter(!!definition.percent);
    const many = definition.datasets.length >= 2;

    const datasets = definition.datasets.map((d) => {
      const color = colors.series(d.slot);
      return isLine
        ? {
          label: d.label,
          data: d.data,
          borderColor: color,
          backgroundColor: color,
          borderWidth: 2,
          // A value with no neighbour on either side would be invisible as a line: draw it as a point.
          pointRadius: (ctx) => {
            const values = ctx.dataset.data;
            const i = ctx.dataIndex;
            return values[i] !== null && values[i] !== undefined
              && (values[i - 1] === null || values[i - 1] === undefined)
              && (values[i + 1] === null || values[i + 1] === undefined) ? 3 : 0;
          },
          pointHoverRadius: 4,
          pointHoverBorderWidth: 2,
          pointHoverBorderColor: colors.surface,
          tension: 0,
          spanGaps: false,
        }
        : {
          label: d.label,
          data: d.data,
          backgroundColor: color,
          borderColor: colors.surface,
          borderWidth: 0,
          borderRadius: 4,
          borderSkipped: 'start',
          maxBarThickness: 28,
          categoryPercentage: 0.8,
          barPercentage: 0.9,
        };
    });

    const valueAxis = {
      beginAtZero: !isLine,
      grid: { color: colors.grid, drawTicks: false },
      border: { display: false },
      ticks: {
        color: colors.inkSecondary,
        padding: 6,
        callback: (v) => {
          if (definition.percent) {
            return format(v);
          }
          // Compact notation only where it cannot merge neighbouring ticks into the same label.
          return Math.abs(v) >= 10000 ? compact.format(v) : format(v);
        },
      },
    };
    const categoryAxis = {
      grid: { display: false },
      border: { color: colors.axis },
      ticks: { color: colors.inkSecondary, autoSkip: true, maxRotation: 0, padding: 6 },
    };

    return {
      type: isLine ? 'line' : 'bar',
      data: { labels: definition.labels, datasets },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        animation: false,
        indexAxis: horizontal ? 'y' : 'x',
        interaction: isLine ? { mode: 'index', intersect: false } : { mode: 'nearest', intersect: true },
        scales: horizontal ? { x: valueAxis, y: categoryAxis } : { x: categoryAxis, y: valueAxis },
        plugins: {
          legend: {
            display: many,
            position: 'top',
            align: 'start',
            labels: { color: colors.ink, usePointStyle: true, pointStyle: isLine ? 'line' : 'rectRounded', boxWidth: 18 },
          },
          tooltip: {
            callbacks: {
              label: (ctx) => {
                const value = horizontal ? ctx.parsed.x : ctx.parsed.y;
                return `${ctx.dataset.label ? `${ctx.dataset.label}: ` : ''}${format(value)}`;
              },
            },
          },
        },
      },
    };
  };

  const render = () => {
    if (typeof window.Chart === 'undefined' || typeof window.Joomla === 'undefined') {
      return;
    }

    const definitions = window.Joomla.getOptions('com_smanlaytics.charts') || {};

    while (charts.length) {
      charts.pop().destroy();
    }

    document.querySelectorAll('canvas[data-smanlaytics-chart]').forEach((canvas) => {
      const definition = definitions[canvas.dataset.smanlayticsChart];

      if (!definition || !Array.isArray(definition.datasets)) {
        return;
      }

      charts.push(new window.Chart(canvas, build(definition, theme(canvas))));
    });
  };

  // Editing a date switches the period to "Custom range".
  const bindFilters = () => {
    document.querySelectorAll('[data-smanlaytics-filters]').forEach((form) => {
      const preset = form.querySelector('select[name="preset"]');
      form.querySelectorAll('input[type="date"]').forEach((input) => {
        input.addEventListener('change', () => {
          if (preset) {
            preset.value = 'custom';
          }
        });
      });
    });
  };

  const bindPrint = () => {
    document.querySelectorAll('[data-smanlaytics-print]').forEach((button) => {
      button.addEventListener('click', () => window.print());
    });
  };

  const start = () => {
    bindFilters();
    bindPrint();
    render();
    // Atum switches between light and dark by changing data-color-scheme on <html>.
    new MutationObserver(render).observe(document.documentElement, { attributes: true, attributeFilter: ['data-color-scheme'] });
    window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', render);
  };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', start);
  } else {
    start();
  }
})();
