/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: debugging the map with Claude.
 * Mine: the order-page route map.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
// Small read-only map on the order pages: the shop, the delivery pin and a line between them.
// Leaflet + OpenStreetMap tiles (free). Without JavaScript the page still shows the address and a Google Maps link.
(function () {
  'use strict';
  document.querySelectorAll('[data-route-map]').forEach(function (el) {
    if (typeof L === 'undefined') { el.closest('.map-frame').hidden = true; return; }
    var from = el.dataset.from.split(',').map(Number), to = el.dataset.to.split(',').map(Number);
    var map = L.map(el, { scrollWheelZoom: false, dragging: !L.Browser.mobile, tap: false });
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 19, attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
    }).addTo(map);
    L.marker(from, { keyboard: false, icon: L.divIcon({ className: '', html: '<div class="pin-shop">S</div>', iconSize: [34, 34], iconAnchor: [17, 17] }) })
      .addTo(map).bindTooltip(el.dataset.fromLabel, { permanent: true, direction: 'right', offset: [16, 0], className: 'pin-label' });
    L.marker(to, { keyboard: false, icon: L.divIcon({ className: '', html: '<div class="pin-drop"></div>', iconSize: [30, 30], iconAnchor: [15, 34] }) }).addTo(map);
    L.polyline([from, to], { color: '#111111', weight: 3, dashArray: '6 8' }).addTo(map);
    map.fitBounds(L.latLngBounds([from, to]), { padding: [50, 50] });
  });
})();
