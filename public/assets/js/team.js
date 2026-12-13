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
