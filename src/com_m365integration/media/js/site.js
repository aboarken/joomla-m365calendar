/**
 * com_m365integration - page behaviour.
 *
 * 1. Filter box: a field is applied as soon as it changes (there are no buttons).
 * 2. Accent colour taken from the template:
 *
 * Many templates give .btn-primary their own colour without changing the
 * Bootstrap variables, so CSS alone cannot know it. The colour of a hidden
 * primary button is read once and used for the extension's outline buttons,
 * page numbers and calendar markers.
 *
 * @copyright  (C) 2026 Open Source Matters, Inc.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
(() => {
  const transparent = (color) => !color || color === 'transparent' || /,\s*0\)$/.test(color);

  const apply = () => {
    document.querySelectorAll('.m365integration').forEach((root) => {
      const probe = document.createElement('span');
      // Not styled by site.css: the colour read is the template's own.
      probe.className = 'btn btn-primary m365integration-probe';
      probe.setAttribute('aria-hidden', 'true');
      probe.style.cssText = 'position:absolute;visibility:hidden;pointer-events:none;transition:none';
      root.appendChild(probe);

      const style = getComputedStyle(probe);
      const accent = style.backgroundColor;
      const text = style.color;
      probe.remove();

      if (!transparent(accent)) {
        root.style.setProperty('--m365integration-accent', accent);

        if (!transparent(text)) {
          root.style.setProperty('--m365integration-on-accent', text);
        }
      }
    });
  };

  const autoSubmit = () => {
    document.querySelectorAll('form[data-m365integration-autosubmit]').forEach((form) => {
      const submit = () => {
        if (form.dataset.m365integrationBusy) {
          return;
        }

        form.dataset.m365integrationBusy = '1';
        form.setAttribute('aria-busy', 'true');
        form.submit();
      };

      // Selects, dates and text fields (a text field "changes" when it is left).
      form.addEventListener('change', (event) => {
        const field = event.target;

        // A date typed by hand is "valid" after the first digit of the year (0002): wait for a real year.
        if (field instanceof HTMLInputElement && field.type === 'date' && field.value !== '' && field.value < '1900-01-01') {
          return;
        }

        submit();
      });

      // Enter in a text field applies it at once.
      form.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' && event.target instanceof HTMLInputElement) {
          event.preventDefault();
          submit();
        }
      });
    });
  };

  // A page restored from the back/forward cache must accept changes again.
  window.addEventListener('pageshow', () => {
    document.querySelectorAll('form[data-m365integration-autosubmit]').forEach((form) => {
      delete form.dataset.m365integrationBusy;
      form.removeAttribute('aria-busy');
    });
  });

  const start = () => {
    apply();
    autoSubmit();
  };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', start);
  } else {
    start();
  }
})();
