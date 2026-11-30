// Mini App ning umumiy skripti: Telegram tugmalari, savatga qo'shish, formalar.
(function () {
  const tg = window.Telegram && window.Telegram.WebApp;
  const body = document.body;
  const meta = (name) => {
    const el = document.querySelector('meta[name="' + name + '"]');
    return el ? el.content : '';
  };

  if (tg) {
    tg.ready();
    tg.expand();
  }

  // Telegram sarlavhasi va foni tanlangan mavzu rangida bo'lsin.
  function paintChrome() {
    if (!tg || !tg.initData || !tg.isVersionAtLeast('6.1')) return;
    const color = getComputedStyle(document.documentElement).getPropertyValue('--body-bg-color').trim();
    if (!/^#[0-9a-f]{6}$/i.test(color)) return;
    tg.setBackgroundColor(color);
    tg.setHeaderColor(tg.isVersionAtLeast('6.9') ? color : 'bg_color');
  }
  paintChrome();
  window.addEventListener('fm:prefs', paintChrome);

  // Telegramda hisob almashgan bo'lsa (cookie eski hisobniki), qayta kiramiz. Server baribir imzoni tekshiradi.
  const mine = meta('tg-user-id');
  const current = tg && tg.initDataUnsafe && tg.initDataUnsafe.user;
  if (mine && current && String(current.id) !== mine && !('bare' in body.dataset)) {
    window.location.replace(body.dataset.login);
    return;
  }

  if (tg && tg.initData && tg.BackButton) {
    if (body.dataset.back) {
      tg.BackButton.show();
      tg.BackButton.onClick(() => window.location.assign(body.dataset.back));
    } else {
      tg.BackButton.hide();
    }
  }

  function haptic(type) {
    if (tg && tg.initData && tg.HapticFeedback) tg.HapticFeedback.notificationOccurred(type);
  }

  const toast = document.getElementById('tma-toast');
  let timer;
  function say(message, isError) {
    if (!toast) return;
    toast.textContent = message;
    toast.classList.toggle('toast-error', Boolean(isError));
    toast.hidden = false;
    clearTimeout(timer);
    timer = setTimeout(() => { toast.hidden = true; }, 2500);
  }

  function badge(count) {
    const el = document.getElementById('tma-cart-count');
    if (!el) return;
    el.textContent = count;
    el.hidden = !count;
  }

  document.querySelectorAll('form[data-ajax]').forEach((form) => {
    form.addEventListener('submit', async (event) => {
      event.preventDefault();
      const button = form.querySelector('[type="submit"]');
      if (button.disabled) return;
      button.disabled = true;

      try {
        const res = await fetch(form.getAttribute('action'), {
          method: 'POST',
          credentials: 'same-origin',
          headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': meta('csrf-token') },
          body: new FormData(form),
        });
        if (res.status === 419) {
          window.location.reload();
          return;
        }
        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.cart) throw new Error(data.message || 'Something went wrong.');

        badge(data.cart.count);
        say(data.message || 'Added to cart');
        haptic('success');
      } catch (e) {
        say(e.message, true);
        haptic('error');
      } finally {
        button.disabled = false;
      }
    });
  });

  // Yurakcha: sevimlilarga qo'shish yoki olib tashlash (sahifa yangilanmaydi).
  document.querySelectorAll('form[data-fav]').forEach((form) => {
    form.addEventListener('submit', async (event) => {
      event.preventDefault();
      const button = form.querySelector('button');
      if (button.disabled) return;
      button.disabled = true;

      try {
        const res = await fetch(form.getAttribute('action'), {
          method: 'POST',
          credentials: 'same-origin',
          headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': meta('csrf-token') },
        });
        if (res.status === 419) {
          window.location.reload();
          return;
        }
        const data = await res.json().catch(() => ({}));
        if (!res.ok || typeof data.added !== 'boolean') throw new Error(data.message || 'Something went wrong.');

        // Bitta mahsulot sahifada ikki joyda bo'lishi mumkin (aksiya va umumiy ro'yxat).
        document.querySelectorAll('form[data-fav="' + form.dataset.fav + '"] button').forEach((b) => {
          b.classList.toggle('on', data.added);
          b.setAttribute('aria-pressed', String(data.added));
          b.querySelector('i').className = 'bi ' + (data.added ? 'bi-heart-fill' : 'bi-heart');
        });
        say(data.message);
        haptic('success');
      } catch (e) {
        say(e.message, true);
        haptic('error');
      } finally {
        button.disabled = false;
      }
    });
  });

  // Ikki marta bosilsa ikkinchi buyurtma ketmasin.
  document.querySelectorAll('form[data-once]').forEach((form) => {
    form.addEventListener('submit', () => {
      const button = form.querySelector('[type="submit"]');
      setTimeout(() => { button.disabled = true; }, 0);
    });
  });
  window.addEventListener('pageshow', (event) => {
    if (event.persisted) window.location.reload();
  });

  document.querySelectorAll('form[data-confirm]').forEach((form) => {
    form.addEventListener('submit', (event) => {
      event.preventDefault();
      const question = form.dataset.confirm;
      if (tg && tg.initData && tg.showConfirm && tg.isVersionAtLeast('6.2')) {
        tg.showConfirm(question, (yes) => { if (yes) form.submit(); });
      } else if (window.confirm(question)) {
        form.submit();
      }
    });
  });

  // Checkout: tanlangan yetkazish narxiga qarab jami summa (server qayta hisoblaydi).
  const total = document.getElementById('tma-total');
  if (total) {
    const render = () => {
      const picked = document.querySelector('input[name="delivery_method"]:checked');
      const fee = picked ? parseFloat(picked.dataset.fee || '0') : 0;
      total.textContent = '$' + (parseFloat(total.dataset.base) + fee).toFixed(2);
    };
    document.querySelectorAll('input[name="delivery_method"]').forEach((r) => r.addEventListener('change', render));
    render();
  }

  // Checkout: ixtiyoriy joylashuv. Telegram LocationManager (8.0+), bo'lmasa brauzer joylashuvi.
  const locate = document.getElementById('tma-locate');
  if (locate) {
    const info = document.getElementById('tma-locate-info');
    const settings = document.getElementById('tma-locate-settings');
    const manager = tg && tg.initData && tg.isVersionAtLeast('8.0') ? tg.LocationManager : null;

    const finish = (message) => {
      info.textContent = message;
      locate.disabled = false;
    };

    // Bo'sh shahar va ko'cha maydonlari koordinata bo'yicha to'ldiriladi (yozilgani o'zgarmaydi).
    async function fillAddress(lat, lng) {
      const city = document.querySelector('input[name="city"]');
      const street = document.querySelector('input[name="address"]');
      if (!city || !street || (city.value.trim() && street.value.trim())) return;

      try {
        const res = await fetch(locate.dataset.reverseUrl, {
          method: 'POST',
          credentials: 'same-origin',
          headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': meta('csrf-token') },
          body: JSON.stringify({ lat, lng }),
        });
        const data = await res.json();
        if (!res.ok || !data.address) throw new Error('lookup');
        const a = data.address;
        if (!city.value.trim() && a.city) city.value = a.city;
        if (!street.value.trim()) street.value = [a.street, a.house_number].filter(Boolean).join(' ');
        info.textContent = 'Location added. Please check the address.';
      } catch (e) {
        info.textContent = 'Location added. Please type the address.';
      }
    }

    function found(lat, lng) {
      document.getElementById('delivery_lat').value = lat.toFixed(7);
      document.getElementById('delivery_lng').value = lng.toFixed(7);
      if (settings) settings.hidden = true;
      finish('Location added.');
      haptic('success');
      fillAddress(lat, lng);
    }

    function browser() {
      if (!window.isSecureContext || !navigator.geolocation) {
        finish('Location is not available here. Please type your address.');
        return;
      }
      const ask = (precise) => navigator.geolocation.getCurrentPosition(
        (pos) => found(pos.coords.latitude, pos.coords.longitude),
        (err) => {
          if (precise && err.code !== 1) {
            ask(false);
            return;
          }
          finish(err.code === 1
            ? 'Location permission is blocked. Allow it and try again, or type your address.'
            : 'Could not get your location. Turn on location on your device, or type your address.');
        },
        { enableHighAccuracy: precise, timeout: precise ? 8000 : 15000, maximumAge: precise ? 60000 : 600000 }
      );
      ask(true);
    }

    function telegram() {
      if (!manager.isLocationAvailable) {
        browser();
        return;
      }
      manager.getLocation((data) => {
        if (data) {
          found(data.latitude, data.longitude);
        } else if (manager.isAccessRequested && !manager.isAccessGranted && settings) {
          settings.hidden = false;
          finish('Allow location access for this bot, then press the button again.');
        } else {
          browser();
        }
      });
    }

    locate.addEventListener('click', () => {
      locate.disabled = true;
      info.textContent = 'Locating...';
      if (!manager) browser();
      else if (manager.isInited) telegram();
      else manager.init(telegram);
    });
    if (settings && manager) settings.addEventListener('click', () => manager.openSettings());
  }
})();
