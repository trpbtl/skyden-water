/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: debugging help and code review from Claude (Anthropic).
 * Mine: the feature, how the page works and looks, and the business rules; I tested it in the browser.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/*
 * Owner dashboard: hover and keyboard details for the charts.
 * The charts themselves are drawn by the server (public/admin/index.php), so everything
 * still shows without JavaScript; this only adds the tooltip, the crosshair on the
 * revenue line, highlighting on the brand donut, (the bars grow in with CSS).
 */
(function () {
  'use strict';
  const tip = document.getElementById('chart-tip');
  if (!tip) return;
  const money = (v) => 'GH₵ ' + Number(v).toLocaleString('en-GH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

  function show(x, y, html) {
    tip.innerHTML = html;
    tip.hidden = false;
    // Keep the tooltip inside the window.
    const w = tip.offsetWidth / 2 + 8;
    tip.style.left = Math.min(Math.max(x, w), window.innerWidth - w) + 'px';
    tip.style.top = Math.max(y, tip.offsetHeight + 16) + 'px';
  }
  function hide() { tip.hidden = true; }
  function text(s) { const d = document.createElement('div'); d.textContent = s; return d.innerHTML; }

  // --- Anything with data-tip: bars, heatmap cells, donut slices, payment split.
  document.querySelectorAll('[data-tip]').forEach((el) => {
    el.addEventListener('pointermove', (e) => { if (e.pointerType === 'mouse') show(e.clientX, e.clientY, text(el.dataset.tip)); });
    el.addEventListener('pointerleave', (e) => { if (e.pointerType === 'mouse') hide(); });
    // Phones: a tap shows the details (there is no hover on a touch screen).
    el.addEventListener('click', (e) => { show(e.clientX, e.clientY, text(el.dataset.tip)); e.stopPropagation(); });
    el.addEventListener('focus', () => { const r = el.getBoundingClientRect(); show(r.left + r.width / 2, r.top, text(el.dataset.tip)); });
    el.addEventListener('blur', hide);
  });

  // --- Revenue line: crosshair snaps to the nearest day.
  document.querySelectorAll('[data-line-chart]').forEach((box) => {
    const pts = JSON.parse(box.dataset.points || '[]');
    const svg = box.querySelector('svg');
    const hit = box.querySelector('[data-hit]');
    const cross = box.querySelector('[data-cross]');
    const dot = box.querySelector('[data-dot]');
    if (!pts.length || !hit) return;
    const n = (k) => Number(hit.dataset[k]);
    const W = n('w'), H = n('h'), L = n('padL'), R = n('padR'), T = n('padT'), B = n('padB'), yMax = n('ymax');
    const xOf = (i) => L + (W - L - R) * (i / Math.max(1, pts.length - 1));
    const yOf = (v) => T + (H - T - B) * (1 - v / yMax);

    function at(i) {
      const p = pts[i];
      const x = xOf(i), y = yOf(p.r);
      cross.setAttribute('x1', x); cross.setAttribute('x2', x); cross.setAttribute('visibility', 'visible');
      dot.setAttribute('cx', x); dot.setAttribute('cy', y); dot.setAttribute('visibility', 'visible');
      const box = svg.getBoundingClientRect();
      show(box.left + x / W * box.width, box.top + y / H * box.height,
        text(money(p.r)) + '<small>' + text(p.d) + ' · ' + p.o + ' order' + (p.o === 1 ? '' : 's') + '</small>');
    }
    function off() { cross.setAttribute('visibility', 'hidden'); dot.setAttribute('visibility', 'hidden'); hide(); }

    hit.addEventListener('pointerdown', (e) => hit.dispatchEvent(new PointerEvent('pointermove', e)));
    hit.addEventListener('pointermove', (e) => {
      const box = svg.getBoundingClientRect();
      const x = (e.clientX - box.left) / box.width * W;
      at(Math.round(Math.min(Math.max((x - L) / (W - L - R), 0), 1) * (pts.length - 1)));
    });
    hit.addEventListener('pointerleave', (e) => { if (e.pointerType === 'mouse') off(); });
    document.addEventListener('click', (e) => { if (!box.contains(e.target)) off(); });
    // Keyboard: focus the chart and use the arrow keys.
    let cur = pts.length - 1;
    svg.setAttribute('tabindex', '0');
    svg.addEventListener('focus', () => at(cur));
    svg.addEventListener('blur', off);
    svg.addEventListener('keydown', (e) => {
      if (e.key === 'ArrowLeft' || e.key === 'ArrowRight') {
        e.preventDefault();
        cur = Math.min(Math.max(cur + (e.key === 'ArrowRight' ? 1 : -1), 0), pts.length - 1);
        at(cur);
      }
    });
  });

  // Tapping elsewhere or scrolling hides the details on phones.
  document.addEventListener('click', (e) => { if (!e.target.closest('[data-tip], [data-line-chart]')) hide(); });
  window.addEventListener('scroll', hide, { passive: true });

  // --- Donut: hovering a slice or its legend row highlights it and shows it in the middle.
  document.querySelectorAll('[data-donut]').forEach((wrap) => {
    const big = wrap.querySelector('[data-donut-big]'), small = wrap.querySelector('[data-donut-small]');
    const big0 = big.textContent, small0 = small.textContent;
    const slices = wrap.querySelectorAll('.slice');
    function focus(name) {
      wrap.classList.add('is-focus');
      slices.forEach((s) => {
        const on = s.dataset.name === name;
        s.classList.toggle('on', on);
        if (on) { big.textContent = s.dataset.pct; small.textContent = name; }
      });
      wrap.querySelectorAll('[data-legend]').forEach((li) => li.classList.toggle('on', li.dataset.legend === name));
    }
    function clear() {
      wrap.classList.remove('is-focus');
      slices.forEach((s) => s.classList.remove('on'));
      wrap.querySelectorAll('[data-legend]').forEach((li) => li.classList.remove('on'));
      big.textContent = big0; small.textContent = small0;
    }
    slices.forEach((s) => {
      s.addEventListener('pointerenter', () => focus(s.dataset.name));
      s.addEventListener('click', () => focus(s.dataset.name));
      s.addEventListener('focus', () => focus(s.dataset.name));
      s.addEventListener('pointerleave', (e) => { if (e.pointerType === 'mouse') clear(); });
      s.addEventListener('blur', clear);
    });
    wrap.querySelectorAll('[data-legend]').forEach((li) => {
      li.addEventListener('mouseenter', () => focus(li.dataset.legend));
      li.addEventListener('mouseleave', clear);
    });
  });

})();
