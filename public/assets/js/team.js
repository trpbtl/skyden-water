/*
 * AI declaration: AI-assisted about 70% · done independently by me (Eyram Awoye) about 30%.
 * AI-assisted: drafted with Claude.
 * Mine: how the form should behave.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/*
 * Team & access: "Owner" greys out the privilege boxes (owners can do everything),
 * and the quick-pick buttons tick a typical set of privileges.
 */
(function () {
  'use strict';
  document.querySelectorAll('[data-perm-form]').forEach((form) => {
    const list = form.querySelector('[data-perm-list]');
    const sync = () => {
      const owner = form.querySelector('[data-role-pick][value="admin"]').checked;
      list.disabled = owner;
      list.classList.toggle('is-off', owner);
      const presets = form.querySelector('[data-presets]');
      if (presets) presets.hidden = owner;
    };
    form.querySelectorAll('[data-role-pick]').forEach((r) => r.addEventListener('change', sync));
    form.querySelectorAll('[data-preset]').forEach((b) => b.addEventListener('click', () => {
      const keys = b.dataset.preset.split(',');
      list.querySelectorAll('input[type="checkbox"]').forEach((c) => { c.checked = keys.includes(c.value); });
    }));
    sync();
  });
})();
