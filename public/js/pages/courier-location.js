// Kuryer ilovasi: telefon joylashuvi.
//  1) "Yo'lga chiqdim" (form[data-geo]) bosilganda nuqta olinib forma bilan yuboriladi: mijoz darhol xaritada ko'radi.
//  2) Yo'ldagi buyurtma bo'lsa (body[data-track-url]) ilova ochiq turganda har 15 soniyada nuqta yuboriladi.
// Joylashuv olinmasa ham ish to'xtamaydi: forma baribir yuboriladi.
(function () {
  'use strict';

  var PING_MS = 15000;
  var WAIT_MS = 5000;
  var tg = window.Telegram && window.Telegram.WebApp;
  var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content;

  function viaTelegram(done) {
    var lm = tg && tg.initData && tg.isVersionAtLeast && tg.isVersionAtLeast('8.0') && tg.LocationManager;
    if (!lm) return false;

    var read = function () {
      if (!lm.isLocationAvailable) { done(null); return; }
      lm.getLocation(function (data) { done(data ? { lat: data.latitude, lng: data.longitude } : null); });
    };
    lm.isInited ? read() : lm.init(read);

    return true;
  }

  function viaBrowser(done) {
    if (!navigator.geolocation) { done(null); return; }
    navigator.geolocation.getCurrentPosition(
      function (p) { done({ lat: p.coords.latitude, lng: p.coords.longitude }); },
      function () { done(null); },
      { enableHighAccuracy: true, timeout: WAIT_MS, maximumAge: 10000 }
    );
  }

  /** Nuqtani bir marta oladi; WAIT_MS ichida kelmasa null. */
  function locate(done) {
    var finished = false;
    var finish = function (point) {
      if (finished) return;
      finished = true;
      done(point);
    };
    setTimeout(function () { finish(null); }, WAIT_MS + 500);

    if (!viaTelegram(function (point) { point ? finish(point) : viaBrowser(finish); })) {
      viaBrowser(finish);
    }
  }

  document.querySelectorAll('form[data-geo]').forEach(function (form) {
    form.addEventListener('submit', function (event) {
      if (form.dataset.geoDone) return;
      event.preventDefault();

      locate(function (point) {
        if (point) {
          form.querySelector('[name="lat"]').value = point.lat;
          form.querySelector('[name="lng"]').value = point.lng;
        }
        form.dataset.geoDone = '1';
        form.submit();
      });
    });
  });

  var trackUrl = document.body.dataset.trackUrl;
  if (!trackUrl) return;

  function ping() {
    if (document.hidden) return;
    locate(function (point) {
      if (!point) return;
      fetch(trackUrl, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
        body: JSON.stringify(point),
        credentials: 'same-origin'
      }).catch(function () {});
    });
  }

  ping();
  setInterval(ping, PING_MS);
  document.addEventListener('visibilitychange', ping);
})();
