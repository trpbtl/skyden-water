/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: the add-to-cart without reload fix was debugged with Claude.
 * Mine: the cart, form checks and messages.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/**
 * app.js — the JavaScript layer. The site works fully without it; this adds:
 *  1. instant form validation with clear messages (the server checks again),
 *  2. "loading" feedback and protection against double submits,
 *  3. add-to-cart without a page reload,
 *  4. instant light/dark switch,
 *  5. confirmation prompts before deleting or cancelling,
 *  6. hiding the address box when "pickup" is chosen,
 *  7. one-tap demo logins on the login page.
 */
(function () {
  'use strict';

  // ------------------------------------------------------------------
  // Validation rules (mirror src/classes/Validator.php)
  // ------------------------------------------------------------------
  var RULES = {
    name: function (v) {
      if (!/^[\p{L}][\p{L} .'\-]*$/u.test(v)) return 'can only contain letters, spaces, hyphens, apostrophes and dots.';
      if ((v.match(/\p{L}/gu) || []).length < 2) return 'must contain at least two letters.';
      return '';
    },
    email: function (v) {
      var ok = /^[^\s@]+@([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,24}$/i.test(v);
      return ok ? '' : 'must be a valid email address, like name@example.com.';
    },
    phone: function (v) {
      if (!/^\+?[\d\s\-()]+$/.test(v)) return 'can only contain digits (and an optional + at the start).';
      var d = v.replace(/\D/g, '');
      if (/^0\d{9}$/.test(d)) d = '233' + d.slice(1);
      return /^233[2-5]\d{8}$/.test(d) ? '' : 'must be a Ghana number with 10 digits, like 024 123 4567.';
    },
    'phone-optional': function (v) { return v === '' ? '' : RULES.phone(v); },
    password: function (v, raw) {
      if (raw !== raw.trim()) return 'cannot start or end with a space.';
      if (raw.length < 8) return 'must be at least 8 characters.';
      if (!/\p{L}/u.test(raw) || !/\d/.test(raw)) return 'must include at least one letter and one number.';
      return '';
    }
  };

  /** Collapse whitespace like the server does. */
  function clean(value) {
    return value.replace(/\s+/g, ' ').trim();
  }

  function labelOf(el) {
    return el.dataset.label || (el.labels && el.labels[0] ? el.labels[0].textContent.trim() : 'This field');
  }

  /** Returns an error message for one field, or '' when it is fine. */
  function checkField(el, form) {
    if (el.disabled || el.type === 'hidden' || el.type === 'submit' || el.type === 'button') return '';
    var label = labelOf(el);
    var raw = el.value;
    var value = el.type === 'password' ? raw : clean(raw);
    var required = el.required || (el.hasAttribute('data-required-unless-pickup') && !isPickup(form));

    if (el.type === 'checkbox') return el.required && !el.checked ? 'Please tick this box to continue.' : '';
    if (el.type === 'radio') {
      if (!el.required) return '';
      return form.querySelector('input[name="' + el.name + '"]:checked') ? '' : 'Please choose a ' + label.toLowerCase() + '.';
    }
    if (el.type === 'file') {
      var max = parseInt(el.dataset.maxBytes || '0', 10);
      if (max && el.files && el.files[0] && el.files[0].size > max) return 'The photo is too big. Use one under ' + Math.round(max / 1048576) + ' MB.';
      return '';
    }
    if (value === '') {
      if (required) return raw.length ? label + " can't be only spaces." : label + ' is required.';
      return '';
    }
    if (el.minLength > 0 && value.length < el.minLength) return label + ' must be at least ' + el.minLength + ' characters.';
    if (el.maxLength > 0 && value.length > el.maxLength) return label + ' must be ' + el.maxLength + ' characters or fewer.';

    if (el.type === 'number') {
      if (!/^-?\d+(\.\d+)?$/.test(value)) return label + ' must be a number.';
      var n = parseFloat(value);
      var step = el.getAttribute('step');
      if (step === '1' && !/^-?\d+$/.test(value)) return label + ' must be a whole number.';
      if (step === '0.01' && !/^\d+(\.\d{1,2})?$/.test(value)) return label + ' can have at most 2 decimal places.';
      if (el.min !== '' && n < parseFloat(el.min)) return label + ' must be at least ' + el.min + '.';
      if (el.max !== '' && n > parseFloat(el.max)) return label + ' must be ' + el.max + ' or less.';
    }
    if (el.type === 'date' || el.type === 'datetime-local') {
      if (el.min && value < el.min) return label + ' is too early.';
      if (el.max && value > el.max) return label + ' is too late.';
    }
    if (el.type === 'url' && !/^https:\/\/\S+$/.test(value)) return label + ' must be a link starting with https://';
    if ((el.type === 'email' || el.dataset.rule === 'email') && RULES.email(value)) return label + ' ' + RULES.email(value);
    if (el.dataset.rule && RULES[el.dataset.rule]) {
      var msg = RULES[el.dataset.rule](value, raw);
      if (msg) return label + ' ' + msg;
    }
    if (el.type !== 'password' && el.tagName !== 'SELECT' && el.type !== 'number' && el.type !== 'date' && el.type !== 'color' && !/[\p{L}\p{N}]/u.test(value)) {
      return label + ' must contain letters or numbers, not only symbols.';
    }
    if (el.dataset.match) {
      var other = form.querySelector('[name="' + el.dataset.match + '"]');
      if (other && other.value !== raw) return "Passwords don't match.";
    }
    return '';
  }

  function errorBox(el, form) {
    var key = el.name;
    return form.querySelector('[data-error-for="' + key + '"]') ||
      (el.closest('.field, .add-form, .qty-form, .item-row') || form).querySelector('.field-error');
  }

  function showError(el, form, message) {
    var box = errorBox(el, form);
    var targets = el.type === 'radio' ? form.querySelectorAll('input[name="' + el.name + '"]') : [el];
    Array.prototype.forEach.call(targets, function (t) {
      if (message) t.setAttribute('aria-invalid', 'true'); else t.removeAttribute('aria-invalid');
    });
    if (box) {
      box.textContent = message;
      if (box.id) el.setAttribute('aria-describedby', box.id);
    }
  }

  function isPickup(form) {
    var chosen = form.querySelector('[data-delivery]:checked') || form.querySelector('[data-delivery-select]');
    return !chosen || chosen.value === 'pickup';
  }

  function validateForm(form) {
    var firstBad = null;
    var seenRadio = {};
    Array.prototype.forEach.call(form.elements, function (el) {
      if (!el.name || (el.type === 'radio' && seenRadio[el.name])) return;
      if (el.type === 'radio') seenRadio[el.name] = true;
      var msg = checkField(el, form);
      showError(el, form, msg);
      if (msg && !firstBad) firstBad = el;
    });
    // Cross-field check for price range filters.
    var min = form.querySelector('[name="min"]'), max = form.querySelector('[name="max"]');
    if (!firstBad && min && max && min.value && max.value && parseFloat(min.value) > parseFloat(max.value)) {
      showError(max, form, 'Maximum price must be higher than the minimum.');
      firstBad = max;
    }
    return firstBad;
  }

  // ------------------------------------------------------------------
  // Form submit: validate, confirm, show loading, block double submits
  // ------------------------------------------------------------------
  document.addEventListener('submit', function (e) {
    var form = e.target;
    var submitter = e.submitter;

    if (submitter && submitter.dataset.confirm && !window.confirm(submitter.dataset.confirm)) {
      e.preventDefault();
      return;
    }
    if (form.hasAttribute('data-validate')) {
      var bad = validateForm(form);
      if (bad) {
        e.preventDefault();
        form.dataset.touched = '1';
        bad.focus();
        toast('error', 'Please fix the highlighted field' + (form.querySelectorAll('[aria-invalid="true"]').length > 1 ? 's.' : '.'));
        return;
      }
    }
    if (form.dataset.submitting === '1') {   // second click while the first is still sending
      e.preventDefault();
      return;
    }
    if (form.classList.contains('add-form') && window.fetch) {
      e.preventDefault();
      addToCart(form, submitter);
      return;
    }
    if ((form.getAttribute('method') || 'get').toLowerCase() === 'post') {
      form.dataset.submitting = '1';
      // Don't disable the button: a disabled button's name/value would not be sent.
      var btn = submitter || form.querySelector('[type="submit"]');
      if (btn) {
        btn.setAttribute('aria-busy', 'true');
        if (btn.dataset.loadingText) btn.textContent = btn.dataset.loadingText;
      }
    }
  });

  // Re-check a field as the user fixes it (only after a first failed submit).
  ['input', 'change'].forEach(function (type) {
    document.addEventListener(type, function (e) {
      var form = e.target.form;
      if (!form || !form.hasAttribute('data-validate') || !e.target.name) return;
      if (form.dataset.touched === '1' || e.target.getAttribute('aria-invalid') === 'true') {
        showError(e.target, form, checkField(e.target, form));
      }
    });
  });
  document.addEventListener('focusout', function (e) {
    var el = e.target, form = el.form;
    if (!form || !form.hasAttribute('data-validate') || !el.name || el.value === '' || (form.getAttribute('method') || 'get').toLowerCase() === 'get') return;
    showError(el, form, checkField(el, form));
  });

  // Our own messages replace the browser's bubbles (the HTML rules still apply when JS is off).
  Array.prototype.forEach.call(document.querySelectorAll('form[data-validate]'), function (f) { f.noValidate = true; });

  // ------------------------------------------------------------------
  // Add to cart without reloading
  // ------------------------------------------------------------------
  function addToCart(form, button) {
    form.dataset.submitting = '1';
    var btn = button || form.querySelector('button');
    var label = btn.textContent;
    btn.setAttribute('aria-busy', 'true');
    btn.textContent = btn.dataset.loadingText || 'Adding…';
    // getAttribute, not form.action: the hidden <input name="action"> hides the form's own .action property.
    fetch(form.getAttribute('action'), { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json' }, credentials: 'same-origin' })
      .then(function (r) {
        if (!r.ok || (r.headers.get('Content-Type') || '').indexOf('application/json') === -1) throw new Error('not json');
        return r.json();
      })
      .then(function (data) {
        toast(data.type, data.message);
        var badge = document.querySelector('.cart-count');
        if (badge) {
          badge.textContent = data.count;
          badge.setAttribute('aria-label', data.count + ' packs in cart');
          badge.classList.remove('bump'); void badge.offsetWidth; badge.classList.add('bump');
        }
      })
      .catch(function () { form.dataset.submitting = ''; form.submit(); })   // fall back to a normal post
      .finally(function () {
        form.dataset.submitting = '';
        btn.removeAttribute('aria-busy');
        btn.textContent = label;
      });
  }

  // ------------------------------------------------------------------
  // Toast messages (same look as server flash messages)
  // ------------------------------------------------------------------
  function toast(type, message) {
    var stack = document.querySelector('.flash-stack');
    if (!stack) {
      stack = document.createElement('div');
      stack.className = 'container flash-stack';
      stack.setAttribute('role', 'status');
      stack.setAttribute('aria-live', 'polite');
      var main = document.getElementById('main');
      main.parentNode.insertBefore(stack, main);
    }
    var box = document.createElement('div');
    box.className = 'flash flash-' + (type || 'info');
    var span = document.createElement('span');
    span.textContent = message;
    var close = document.createElement('button');
    close.type = 'button'; close.className = 'flash-close'; close.setAttribute('aria-label', 'Dismiss message'); close.setAttribute('data-dismiss', ''); close.textContent = '×';
    box.appendChild(span); box.appendChild(close);
    stack.innerHTML = '';
    stack.appendChild(box);
    if (type === 'success') setTimeout(function () { box.remove(); }, 5000);
  }

  // ------------------------------------------------------------------
  // Clicks: dismiss messages, confirm links, theme switch
  // ------------------------------------------------------------------
  // Phone browser bar colour (theme-color) follows the page's light or dark mode.
  function paintThemeColor() {
    var root = document.documentElement;
    var dark = root.dataset.theme === 'dark' ||
      (root.dataset.theme === 'auto' && window.matchMedia('(prefers-color-scheme: dark)').matches);
    Array.prototype.forEach.call(document.querySelectorAll('meta[name="theme-color"]'), function (m) {
      m.removeAttribute('media');
      m.setAttribute('content', dark ? '#0b0b0b' : '#f6f6f3');
    });
  }

  // Phones: fold the shop filters so the packs show first (unless a filter is already in use).
  if (window.matchMedia('(max-width: 900px)').matches) {
    Array.prototype.forEach.call(document.querySelectorAll('[data-collapse-on-phone]:not([data-has-filters])'), function (d) {
      d.removeAttribute('open');
    });
  }

  // Close the admin account menu when tapping anywhere else.
  document.addEventListener('click', function (e) {
    Array.prototype.forEach.call(document.querySelectorAll('details.profile-menu[open]'), function (d) {
      if (!d.contains(e.target)) d.removeAttribute('open');
    });
  });

  document.addEventListener('click', function (e) {
    var dismiss = e.target.closest('[data-dismiss]');
    if (dismiss) { dismiss.closest('.flash').remove(); return; }

    var toggle = e.target.closest('[data-theme-toggle]');
    if (toggle) {
      e.preventDefault();
      var root = document.documentElement;
      var current = root.dataset.theme === 'auto'
        ? (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light')
        : root.dataset.theme;
      var next = current === 'dark' ? 'light' : 'dark';
      root.dataset.theme = next;
      document.cookie = 'theme=' + next + '; path=/; max-age=31536000; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
      var other = next === 'dark' ? 'light' : 'dark';
      toggle.setAttribute('aria-label', 'Switch to ' + other + ' mode');
      toggle.title = 'Switch to ' + other + ' mode';
      if (!toggle.classList.contains('icon-btn')) toggle.textContent = other === 'dark' ? 'Dark mode' : 'Light mode';
      paintThemeColor();
    }

    // Admin Light / Dark / Auto switch (the links still work without JavaScript, through theme.php).
    var set = e.target.closest('[data-theme-set]');
    if (set) {
      e.preventDefault();
      var mode = set.dataset.themeSet;
      document.documentElement.dataset.theme = mode;
      document.cookie = mode === 'auto'
        ? 'theme=; path=/; max-age=0; SameSite=Lax'
        : 'theme=' + mode + '; path=/; max-age=31536000; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
      Array.prototype.forEach.call(document.querySelectorAll('[data-theme-set]'), function (a) {
        if (a === set) a.setAttribute('aria-current', 'true'); else a.removeAttribute('aria-current');
      });
      paintThemeColor();
    }
  });

  // ------------------------------------------------------------------
  // Hide the address box when the customer picks up from the shop
  // ------------------------------------------------------------------
  function syncAddress() {
    Array.prototype.forEach.call(document.querySelectorAll('[data-address-field]'), function (box) {
      var form = box.closest('form');
      box.hidden = isPickup(form);
    });
  }
  document.addEventListener('change', function (e) {
    if (e.target.matches('[data-delivery], [data-delivery-select]')) syncAddress();
  });
  syncAddress();

  // ------------------------------------------------------------------
  // Demo logins on the login page: fill the form with one tap
  // ------------------------------------------------------------------
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-demo-email]');
    if (!btn) return;
    var email = document.getElementById('email');
    var pass = document.getElementById('password');
    if (!email || !pass) return;
    email.value = btn.dataset.demoEmail;
    pass.value = btn.dataset.demoPassword;
    email.dispatchEvent(new Event('input', { bubbles: true }));
    pass.focus();
  });
})();

/* Home page brand cards: paint each card in its brand colour, then fan them out
   when they scroll into view. Without JavaScript they are already fanned out. */
(function () {
  var fan = document.getElementById('brand-fan');
  if (!fan) return;
  fan.querySelectorAll('[data-color]').forEach(function (card) {
    if (/^#[0-9a-f]{6}$/i.test(card.dataset.color)) card.style.setProperty('--brand', card.dataset.color);
    // A photo with its own background (not a cut-out bottle) fills the whole card instead.
    var img = card.querySelector('img');
    if (!img) return;
    var check = function () {
      try {
        var c = document.createElement('canvas'); c.width = c.height = 1;
        var g = c.getContext('2d'); g.drawImage(img, 0, 0, 1, 1, 0, 0, 1, 1);
        if (g.getImageData(0, 0, 1, 1).data[3] > 250) card.classList.add('is-photo');
      } catch (e) { /* leave it as a cut-out */ }
    };
    img.loading = 'eager';
    if (img.complete && img.naturalWidth) check(); else img.addEventListener('load', check);
  });
  if (!('IntersectionObserver' in window) || matchMedia('(prefers-reduced-motion: reduce)').matches) return;
  fan.classList.add('is-closed');
  var seen = new IntersectionObserver(function (entries) {
    if (!entries[0].isIntersecting) return;
    setTimeout(function () { fan.classList.remove('is-closed'); }, 150);
    seen.disconnect();
  }, { threshold: 0.2 });
  seen.observe(fan);
})();
