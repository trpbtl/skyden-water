/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: debugging the checkout map with Claude.
 * Mine: the map checkout idea, pin drop and how prices show.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
// Checkout delivery map (public/checkout.php). Adapted from the Packe project. All free, no API keys:
//   map + pins ........ Leaflet with OpenStreetMap map tiles
//   "Use my location" . the browser's Geolocation
//   address search .... Nominatim (OpenStreetMap's search), limited to Ghana
//   distance + prices . our server (delivery-quote.php -> Delivery::quote), which routes with OSRM.
//                       The server works the price out again when the order is placed.
(function () {
  'use strict';
  var el = document.getElementById('delivery-map');
  if (!el) return;
  var $ = function (id) { return document.getElementById(id); };
  var form = $('checkout-form');
  var subtotal = parseFloat($('subtotal').dataset.value);
  var money = function (v) { return 'GH₵' + v.toLocaleString('en-GH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
  var quote = null;        // last good answer from the server
  var defaults = {};       // the price text the server printed (shown until a spot is chosen)
  form.querySelectorAll('[data-price-for]').forEach(function (s) { defaults[s.dataset.priceFor] = s.textContent; });

  function chosen(name) { var r = form.querySelector('input[name=' + name + ']:checked'); return r ? r : null; }
  function method() { var r = chosen('delivery_method'); return r ? r.value : 'pickup'; }
  function shop() { return chosen('shop_id'); }
  function shopPoint() {
    var s = shop();
    if (!s || s.dataset.lat === '' || s.dataset.lng === '') return null;
    return [parseFloat(s.dataset.lat), parseFloat(s.dataset.lng)];
  }

  /* ---------- Prices on the cards and in the summary ---------- */
  function paint() {
    form.querySelectorAll('[data-price-for]').forEach(function (span) {
      var key = span.dataset.priceFor;
      if (key === 'pickup') return;
      var fee = quote ? quote.fees[key] : undefined;
      span.textContent = quote ? (fee == null ? 'Too far' : money(fee)) : defaults[key];
      span.classList.toggle('is-off', quote != null && fee == null);
    });
    var m = method(), fee = m === 'pickup' ? 0 : (quote ? quote.fees[m] : null);
    $('delivery-fee').textContent = m === 'pickup' ? 'Pickup: free' : (fee == null ? (quote ? 'Too far for this option' : 'Choose a spot on the map') : money(fee));
    $('delivery-fee').classList.toggle('muted', fee == null || m === 'pickup');
    $('delivery-km').textContent = quote && m !== 'pickup' ? '· ' + quote.km.toFixed(1) + ' km' : '';
    $('grand-total').textContent = money(subtotal + (fee || 0));
  }

  function pill(text, state) {
    var p = $('distance-pill');
    p.classList.toggle('is-loading', state === 'loading');
    p.classList.toggle('is-error', state === 'error');
    $('distance-text').textContent = text;
  }

  /* ---------- Map ---------- */
  if (typeof L === 'undefined') {
    el.innerHTML = '<p class="map-fallback">The map could not load. Search for your area, use your location, or just type your address below.</p>';
  }
  var map = typeof L !== 'undefined' ? L.map(el, { scrollWheelZoom: false }).setView([5.67, -0.18], 12) : null;
  var pin = null, shopMarker = null, routeCasing = null, routeLine = null;
  if (map) {
    el.querySelector('.map-fallback') && el.querySelector('.map-fallback').remove();
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 19, attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
    }).addTo(map);
    map.on('click', function (e) { setSpot(e.latlng); });
    el.addEventListener('click', function () { map.scrollWheelZoom.enable(); });   // wheel-zoom only once the map is in use
    el.addEventListener('mouseleave', function () { map.scrollWheelZoom.disable(); });
  }

  function drawShop() {
    if (!map) return;
    var p = shopPoint();
    if (shopMarker) { shopMarker.remove(); shopMarker = null; }
    if (!p) return;
    shopMarker = L.marker(p, { keyboard: false, icon: L.divIcon({ className: '', html: '<div class="pin-shop">S</div>', iconSize: [34, 34], iconAnchor: [17, 17] }) })
      .addTo(map).bindTooltip(shop().dataset.name, { permanent: true, direction: 'right', offset: [16, 0], className: 'pin-label' });
  }

  function drawRoute(line) {
    if (!map) return;
    if (routeCasing) { routeCasing.remove(); routeLine.remove(); routeCasing = routeLine = null; }
    if (line && line.length > 1) {
      routeCasing = L.polyline(line, { color: '#ffffff', weight: 9, opacity: 0.9 }).addTo(map);
      routeLine = L.polyline(line, { color: '#111111', weight: 5, opacity: 0.95 }).addTo(map);
      map.fitBounds(routeLine.getBounds(), { padding: [40, 40] });
    } else if (pin && shopPoint()) {
      map.fitBounds(L.latLngBounds([shopPoint(), pin.getLatLng()]), { padding: [60, 60] });
    }
  }

  /* ---------- Setting the delivery spot ---------- */
  var timer = null, seq = 0;
  function setSpot(latlng, opts) {
    opts = opts || {};
    var ll = map ? L.latLng(latlng) : { lat: latlng[0], lng: latlng[1] };
    $('delivery_lat').value = ll.lat.toFixed(6);
    $('delivery_lng').value = ll.lng.toFixed(6);
    var err = form.querySelector('[data-error-for="delivery_location"]');
    if (err) err.textContent = '';
    if (map) {
      if (!pin) {
        pin = L.marker(ll, { draggable: true, autoPan: true, title: 'Your delivery spot (drag to adjust)',
          icon: L.divIcon({ className: '', html: '<div class="pin-drop"></div>', iconSize: [30, 30], iconAnchor: [15, 34] }) }).addTo(map);
        pin.on('dragend', function () { setSpot(pin.getLatLng(), { fillAddress: true }); });
      } else pin.setLatLng(ll);
      if (opts.zoom) map.setView(ll, 15);
    }
    clearTimeout(timer);
    timer = setTimeout(function () { fetchQuote(ll); }, 250);
    if (opts.fillAddress !== false) fillAddress(ll, opts.place);
  }

  function fetchQuote(ll) {
    var s = shop();
    if (!s) { pill('Choose a shop first.', 'error'); return; }
    var mine = ++seq;
    quote = null; paint();
    pill('Measuring the road distance from ' + s.dataset.name + '…', 'loading');
    fetch(el.dataset.quoteUrl + '?shop=' + encodeURIComponent(s.value) + '&lat=' + ll.lat.toFixed(6) + '&lng=' + ll.lng.toFixed(6),
      { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        if (mine !== seq) return;   // the pin moved again meanwhile
        if (!data.ok) { pill(data.error || 'We could not price that spot.', 'error'); drawRoute(null); paint(); return; }
        quote = data;
        pill(data.km.toFixed(1) + ' km from ' + s.dataset.name + (data.method === 'road' ? ' by road' : ' (estimated)') + (data.minutes ? ' · about ' + data.minutes + ' min' : ''));
        drawRoute(data.line);
        paint();
      })
      .catch(function () { if (mine === seq) pill('We could not reach the server. Please try again.', 'error'); });
  }

  /* ---------- Fill in the address from the map, if the customer hasn't typed one ---------- */
  function fillAddress(ll, place) {
    var box = $('delivery_address');
    if (box.value.trim()) return;
    var use = function (a) {
      if (!a) return;
      var parts = [[a.house_number, a.road].filter(Boolean).join(' '), a.suburb || a.neighbourhood || a.quarter, a.city || a.town || a.village || a.county];
      box.value = parts.filter(Boolean).join(', ');
    };
    if (place && place.address) { use(place.address); return; }
    fetch('https://nominatim.openstreetmap.org/reverse?format=jsonv2&addressdetails=1&zoom=17&lat=' + ll.lat + '&lon=' + ll.lng, { headers: { 'Accept-Language': 'en' } })
      .then(function (r) { return r.json(); }).then(function (r) { use(r.address); }).catch(function () {});
  }

  /* ---------- "Use my location" ---------- */
  $('locate-me').addEventListener('click', function () {
    var btn = this;
    if (!navigator.geolocation) { pill('This browser cannot share its location. Search instead.', 'error'); return; }
    btn.setAttribute('aria-busy', 'true');
    pill('Asking your browser for your location…', 'loading');
    navigator.geolocation.getCurrentPosition(function (p) {
      btn.removeAttribute('aria-busy');
      setSpot([p.coords.latitude, p.coords.longitude], { zoom: true });
    }, function (err) {
      btn.removeAttribute('aria-busy');
      pill(err.code === 1 ? 'Location not shared. Search for your area or tap the map.' : 'Could not find your location. Search instead.', 'error');
    }, { enableHighAccuracy: true, timeout: 12000, maximumAge: 60000 });
  });

  /* ---------- Address search (Nominatim, Ghana only) ---------- */
  var results = $('place-results');
  function closeResults() { results.hidden = true; results.innerHTML = ''; }
  function search() {
    var q = $('place-q').value.replace(/\s+/g, ' ').trim();
    if (q.length < 2) { pill('Type at least 2 letters to search.', 'error'); return; }
    results.hidden = false;
    results.innerHTML = '<li class="place-empty">Searching…</li>';
    fetch('https://nominatim.openstreetmap.org/search?format=jsonv2&addressdetails=1&countrycodes=gh&limit=6&q=' + encodeURIComponent(q), { headers: { 'Accept-Language': 'en' } })
      .then(function (r) { return r.json(); })
      .then(function (list) {
        results.innerHTML = '';
        if (!list.length) { results.innerHTML = '<li class="place-empty">No places found in Ghana. Try a nearby landmark, area or town.</li>'; return; }
        list.forEach(function (place) {
          var bits = place.display_name.split(', ');
          var li = document.createElement('li');
          var b = document.createElement('button');
          b.type = 'button'; b.setAttribute('role', 'option');
          var main = document.createElement('span'); main.className = 'place-main'; main.textContent = bits[0];
          var sub = document.createElement('span'); sub.className = 'place-sub'; sub.textContent = bits.slice(1).filter(function (x) { return x !== 'Ghana'; }).slice(0, 3).join(', ');
          b.appendChild(main); b.appendChild(sub);
          b.addEventListener('click', function () {
            closeResults();
            $('place-q').value = bits[0];
            setSpot([+place.lat, +place.lon], { zoom: true, place: place });
          });
          li.appendChild(b); results.appendChild(li);
        });
        var first = results.querySelector('button'); if (first) first.focus();
      })
      .catch(function () { results.innerHTML = '<li class="place-empty">Search is unavailable right now. Tap the map instead.</li>'; });
  }
  $('place-go').addEventListener('click', search);
  $('place-q').addEventListener('keydown', function (e) {   // Enter searches; it must not submit the checkout
    if (e.key === 'Enter') { e.preventDefault(); search(); }
    if (e.key === 'Escape') closeResults();
  });
  document.addEventListener('click', function (e) { if (!$('place-search').contains(e.target)) closeResults(); });

  /* ---------- Changing shop or delivery option ---------- */
  form.addEventListener('change', function (e) {
    if (e.target.name === 'shop_id') {
      drawShop();
      if (pin) fetchQuote(pin.getLatLng()); else if (map && shopPoint()) map.setView(shopPoint(), 13);
    }
    if (e.target.name === 'delivery_method') {
      paint();
      if (map) setTimeout(function () { map.invalidateSize(); }, 50);   // the map box may have just been shown
    }
  });

  /* ---------- Start ---------- */
  drawShop();
  paint();
  var lat = parseFloat($('delivery_lat').value), lng = parseFloat($('delivery_lng').value);
  if (!isNaN(lat) && !isNaN(lng)) setSpot([lat, lng], { fillAddress: false });
  else if (map && shopPoint()) map.setView(shopPoint(), 13);
})();
