/* Header tugmalari: joylashuv yangilash va support chat ochish. core.js dan keyin yuklanadi. */
(function () {
  const STORAGE_KEY = 'fm_location';

  function read() {
    try { return localStorage.getItem(STORAGE_KEY); } catch (e) { return null; }
  }
  function write(value) {
    try { localStorage.setItem(STORAGE_KEY, value); } catch (e) { /* storage blocked */ }
  }
  function toast(message, type) {
    if (window.FoodMart && window.FoodMart.toast) window.FoodMart.toast(message, type);
  }

  /* ---- Joylashuv ---- */
  const btn = document.getElementById('location-btn');
  if (btn) {
    const label = document.getElementById('location-label');
    const spinner = document.getElementById('location-refresh');

    const saved = read();
    if (saved && label) label.textContent = saved;

    function busy(on) {
      btn.disabled = on;
      btn.classList.toggle('opacity-70', on);
      if (spinner) spinner.classList.toggle('animate-spin', on);
    }

    async function save(url, body) {
      const data = await window.FoodMart.api('POST', url, body);
      if (label) label.textContent = data.name;
      write(data.name);
      toast((body ? 'Location updated: ' : 'Approximate location: ') + data.name);
    }

    // Qurilma joylashuvni topa olmasa, shahar internet manzili (IP) bo'yicha aniqlanadi. Hech narsa so'ralmaydi.
    async function approximate(reason) {
      try {
        await save(btn.dataset.approximateUrl);
      } catch (e) {
        toast(reason, 'error');
      } finally {
        busy(false);
      }
    }

    btn.addEventListener('click', () => {
      busy(true);
      window.FoodMart.locate(
        async (pos) => {
          try {
            await save(btn.dataset.url, { lat: pos.coords.latitude, lng: pos.coords.longitude });
            busy(false);
          } catch (e) {
            await approximate(e.message);
          }
        },
        (reason, code) => {
          // Foydalanuvchi ruxsatni rad etgan bo'lsa, boshqa yo'l bilan ham aniqlanmaydi.
          if (code === 1) {
            busy(false);
            toast(reason, 'error');
            return;
          }
          approximate(reason);
        }
      );
    });
  }

  /* ---- 24/7 Concierge Hotline -> support chat ----
     Chat vidjeti (6-faza) 'support-chat:toggle' ni tinglab, event.detail.handled = true qo'yadi. */
  const hotline = document.getElementById('hotline-btn');
  if (hotline) {
    hotline.addEventListener('click', () => {
      const event = new CustomEvent('support-chat:toggle', { detail: { handled: false } });
      window.dispatchEvent(event);
      if (!event.detail.handled) {
        toast('Live chat opens soon. Call +998-90-188-6641 meanwhile.');
      }
    });
  }
})();
