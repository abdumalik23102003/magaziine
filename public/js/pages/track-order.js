// Mijoz kuzatuv sahifasi: kuryer va manzil nuqtasi, har 10 soniyada yangilanadi.
(function () {
  'use strict';

  var el = document.getElementById('track-map');
  if (!el || !window.L) return;

  var POLL_MS = 10000;
  var ACTIVE = ['on_the_way', 'arrived'];
  var stateEl = document.getElementById('track-state');
  var etaEl = document.getElementById('track-eta');
  var map = L.map(el, { zoomControl: false }).setView([41.3111, 69.2797], 13);
  var courierMarker = null;
  var homeMarker = null;
  var fitted = false;
  var timer = null;

  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 19,
    attribution: '&copy; OpenStreetMap'
  }).addTo(map);

  function dot(color) {
    return L.divIcon({
      className: '',
      iconSize: [22, 22],
      iconAnchor: [11, 11],
      html: '<span style="display:block;width:22px;height:22px;border-radius:50%;background:' + color + ';border:3px solid #fff;box-shadow:0 0 0 4px ' + color + '55"></span>'
    });
  }

  function time(iso) {
    var d = new Date(iso);
    return ('0' + d.getHours()).slice(-2) + ':' + ('0' + d.getMinutes()).slice(-2);
  }

  function render(data) {
    var active = ACTIVE.indexOf(data.status) !== -1;

    if (data.destination && !homeMarker) {
      homeMarker = L.marker([data.destination.lat, data.destination.lng], { icon: dot('#3b82f6') })
        .addTo(map).bindTooltip(el.dataset.labelYou);
    }

    if (data.courier) {
      var at = [data.courier.lat, data.courier.lng];
      if (courierMarker) {
        courierMarker.setLatLng(at);
      } else {
        courierMarker = L.marker(at, { icon: dot('#f59e0b') }).addTo(map).bindTooltip(el.dataset.labelCourier);
      }
      stateEl.textContent = stateEl.dataset.updated.replace(':time', time(data.courier.at));
    } else {
      stateEl.textContent = active ? stateEl.dataset.waiting : stateEl.dataset.closed;
    }

    var eta = data.eta && active ? etaEl.dataset.template.replace(':time', data.eta) : '';
    if (data.route && active && etaEl.dataset.routeTemplate) {
      eta = etaEl.dataset.routeTemplate.replace(':min', data.route.minutes).replace(':km', data.route.distance_km);
    }
    etaEl.textContent = eta;

    if (!fitted && courierMarker) {
      var points = [courierMarker.getLatLng()];
      if (homeMarker) points.push(homeMarker.getLatLng());
      map.fitBounds(L.latLngBounds(points).pad(0.35), { maxZoom: 16 });
      fitted = true;
    } else if (!fitted && homeMarker) {
      map.setView(homeMarker.getLatLng(), 15);
    }

    if (!active) clearInterval(timer);
  }

  function poll() {
    if (document.hidden) return;
    fetch(el.dataset.positionUrl, { headers: { Accept: 'application/json' } })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (data) { if (data) render(data); })
      .catch(function () {});
  }

  render(JSON.parse(el.dataset.position));
  timer = setInterval(poll, POLL_MS);
  document.addEventListener('visibilitychange', poll);
})();
