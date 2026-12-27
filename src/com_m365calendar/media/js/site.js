/**
 * com_m365calendar - take the accent colour from the template.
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
    document.querySelectorAll('.m365calendar').forEach((root) => {
      const probe = document.createElement('span');
      probe.className = 'btn btn-primary';
      probe.setAttribute('aria-hidden', 'true');
      probe.style.cssText = 'position:absolute;visibility:hidden;pointer-events:none;transition:none';
      root.appendChild(probe);

      const style = getComputedStyle(probe);
      const accent = style.backgroundColor;
      const text = style.color;
      probe.remove();

      if (!transparent(accent)) {
        root.style.setProperty('--m365calendar-accent', accent);

        if (!transparent(text)) {
          root.style.setProperty('--m365calendar-on-accent', text);
        }
      }
    });
  };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', apply);
  } else {
    apply();
  }
})();
