/*
 * AI declaration: AI-assisted about 70% · done independently by me (Eyram Awoye) about 30%.
 * AI-assisted: drafted with Claude for the stock board.
 * Mine: how the filters and restock button should work; testing.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/*
 * Admin stock board: live search, filters and sorting for the pack cards, and
 * one-click restocking (fills in the "Receive new stock" form for a pack and shop).
 * The board is drawn by the server (public/admin/stock.php), so it still shows,
 * and the restock links still work, without JavaScript.
 */
(function () {
  'use strict';
  const board = document.querySelector('[data-stock-board]');
  if (!board) return;

  const toolbar = document.querySelector('[data-stock-toolbar]');
  const cards = Array.from(board.children);
  const q = document.getElementById('stock-q');
  const shopSel = document.getElementById('stock-shop');
  const sortSel = document.getElementById('stock-sort');
  const countEl = document.querySelector('[data-stock-count]');
  const emptyEl = document.querySelector('[data-stock-empty]');
  const statusBtns = document.querySelectorAll('[data-status-pick]');
  const brandBtns = document.querySelectorAll('[data-brand-pick]');
  const rank = { out: 0, low: 1, ok: 2 };

  const state = { q: '', status: 'all', brands: new Set(), shop: '', sort: 'attention' };
  toolbar.hidden = false;

  // Stock for the chosen shop only, or the total.
  const qtyOf = (card) => state.shop ? (JSON.parse(card.dataset.shops)[state.shop] || 0) : Number(card.dataset.total);

  function apply() {
    const words = state.q.toLowerCase().split(/\s+/).filter(Boolean);
    let shown = 0;
    cards.forEach((card) => {
      const ok = words.every((w) => card.dataset.name.includes(w.replace(/l$/, ''))) &&
        (state.status === 'all' || card.dataset.status === state.status) &&
        (state.brands.size === 0 || state.brands.has(card.dataset.brand));
      card.hidden = !ok;
      if (ok) shown++;
      card.querySelectorAll('[data-shop]').forEach((m) => {
        m.classList.toggle('is-dim', state.shop !== '' && m.dataset.shop !== state.shop);
      });
    });

    const sorted = cards.slice().sort((a, b) => {
      switch (state.sort) {
        case 'name': return a.dataset.name.localeCompare(b.dataset.name);
        case 'least': return qtyOf(a) - qtyOf(b);
        case 'most': return qtyOf(b) - qtyOf(a);
        case 'expiry': return Number(a.dataset.expiry) - Number(b.dataset.expiry);
        default: return (rank[a.dataset.status] - rank[b.dataset.status]) || (qtyOf(a) - qtyOf(b));
      }
    });
    sorted.forEach((c) => board.appendChild(c));

    countEl.textContent = shown === cards.length ? `Showing all ${cards.length} pack sizes` : `Showing ${shown} of ${cards.length} pack sizes`;
    emptyEl.hidden = shown !== 0;
    statusBtns.forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.statusPick === state.status)));
    brandBtns.forEach((b) => b.setAttribute('aria-pressed', String(state.brands.has(b.dataset.brandPick))));
  }

  q.addEventListener('input', () => { state.q = q.value; apply(); });
  shopSel.addEventListener('change', () => { state.shop = shopSel.value; apply(); });
  sortSel.addEventListener('change', () => { state.sort = sortSel.value; apply(); });
  statusBtns.forEach((b) => b.addEventListener('click', () => {
    // Clicking the active tile again shows everything.
    state.status = state.status === b.dataset.statusPick ? 'all' : b.dataset.statusPick;
    apply();
    if (b.classList.contains('stock-kpi')) toolbar.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }));
  brandBtns.forEach((b) => b.addEventListener('click', () => {
    const id = b.dataset.brandPick;
    state.brands.has(id) ? state.brands.delete(id) : state.brands.add(id);
    apply();
  }));
  document.querySelector('[data-stock-reset]').addEventListener('click', () => {
    Object.assign(state, { q: '', status: 'all', shop: '' }); state.brands.clear();
    q.value = ''; shopSel.value = '';
    apply();
  });

  // "/" jumps to the search box, Escape clears it.
  document.addEventListener('keydown', (e) => {
    const typing = /INPUT|SELECT|TEXTAREA/.test(document.activeElement.tagName);
    if (e.key === '/' && !typing) { e.preventDefault(); q.focus(); }
    if (e.key === 'Escape' && document.activeElement === q) { q.value = ''; state.q = ''; apply(); }
  });

  // Restock: fill in the receive form instead of reloading the page.
  const form = document.getElementById('receive');
  document.querySelectorAll('[data-receive]').forEach((a) => a.addEventListener('click', (e) => {
    if (!form) return;
    e.preventDefault();
    document.getElementById('variant_id').value = a.dataset.receive;
    document.getElementById('shop_id').value = a.dataset.receiveShop;
    form.open = true;
    form.classList.remove('flash-in'); void form.offsetWidth; form.classList.add('flash-in');
    form.scrollIntoView({ behavior: 'smooth', block: 'start' });
    const qty = document.getElementById('qty');
    setTimeout(() => qty.focus({ preventScroll: true }), 350);
  }));

  apply();
  // Let the bars grow in once the page is drawn.
  board.classList.add('will-grow');
  requestAnimationFrame(() => requestAnimationFrame(() => board.classList.add('is-ready')));
})();
