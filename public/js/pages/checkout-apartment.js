(function () {
  var block = document.getElementById('apartment-block');
  if (!block) return;

  var line = document.getElementById('apartment-line');
  var select = document.getElementById('apartment_id');
  var lat = document.getElementById('delivery_lat');
  var lng = document.getElementById('delivery_lng');
  var last = '';
  var timer = null;
  var seq = 0;

  function send() {
    var mine = ++seq;
    var body = new URLSearchParams();
    if (lat && lng && lat.value && lng.value) {
      body.set('lat', lat.value);
      body.set('lng', lng.value);
    }
    if (select && select.value) body.set('apartment_id', select.value);

    fetch(block.dataset.url, {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'X-CSRF-TOKEN': block.dataset.token,
        'Accept': 'application/json',
        'Content-Type': 'application/x-www-form-urlencoded'
      },
      body: body.toString()
    })
      .then(function (r) { return r.json(); })
      .then(function (d) { if (mine === seq && d && d.line) line.textContent = d.line; })
      .catch(function () {});
  }

  function ask() {
    var key = [lat ? lat.value : '', lng ? lng.value : '', select ? select.value : ''].join('|');
    if (key === last) return;
    last = key;
    clearTimeout(timer);
    timer = setTimeout(send, 400);
  }

  if (select) select.addEventListener('change', ask);
  setInterval(ask, 800);
  ask();
})();
