// Mini App support chati: saytdagi support/chat JSON yo'llari bilan ishlaydi.
(function () {
  const root = document.getElementById('tma-support');
  if (!root) return;

  const tg = window.Telegram && window.Telegram.WebApp;
  const list = document.getElementById('tma-messages');
  const empty = document.getElementById('tma-support-empty');
  const hint = document.getElementById('tma-support-hint');
  const closeButton = document.getElementById('tma-support-close');
  const form = document.getElementById('tma-support-form');
  const input = form.querySelector('textarea');
  const send = form.querySelector('[type="submit"]');
  const toast = document.getElementById('tma-toast');
  const every = Math.max(3, Number(root.dataset.every) || 4) * 1000;
  const seen = new Set();
  let last = 0;
  let queue = Promise.resolve();

  function say(message) {
    if (!toast) return;
    toast.textContent = message;
    toast.classList.add('toast-error');
    toast.hidden = false;
    setTimeout(() => { toast.hidden = true; }, 2500);
  }

  async function request(url, options) {
    const res = await fetch(url, Object.assign({ credentials: 'same-origin' }, options, {
      headers: Object.assign({
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
      }, (options || {}).headers),
    }));
    if (res.status === 419) {
      window.location.reload();
      throw new Error(window.FM_t('tma_reloading'));
    }
    const data = await res.json().catch(() => ({}));
    if (!res.ok) throw new Error(data.message || window.FM_t('error_generic'));
    return data;
  }

  // Matn faqat textContent bilan qo'yiladi (HTML sifatida o'qilmaydi).
  function bubble(message) {
    const el = document.createElement('div');
    el.className = 'bubble';
    if (message.sender_type === 'customer') el.classList.add('bubble-mine');
    if (message.sender_type === 'system') el.classList.add('bubble-system');
    el.textContent = message.body;

    if (message.created_at) {
      const time = document.createElement('time');
      time.textContent = new Date(message.created_at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
      el.appendChild(time);
    }
    return el;
  }

  function render(data) {
    let added = false;
    data.messages.forEach((message) => {
      if (seen.has(message.id)) return;
      seen.add(message.id);
      last = Math.max(last, message.id);
      list.appendChild(bubble(message));
      added = true;
    });
    empty.hidden = seen.size > 0;
    hint.hidden = Boolean(data.working);
    closeButton.hidden = !data.conversation;
    if (added) form.scrollIntoView({ block: 'end', behavior: 'smooth' });
  }

  function clear() {
    list.textContent = '';
    seen.clear();
    last = 0;
  }

  // So'rovlar navbat bilan ketadi, bitta xabar ikki marta chizilmaydi.
  function load() {
    queue = queue.then(async () => {
      const url = last ? root.dataset.messages + '?open=1&after=' + last : root.dataset.show + '?open=1';
      render(await request(url));
    }).catch(() => { /* keyingi urinishda */ });
    return queue;
  }

  function loop() {
    setTimeout(async () => {
      if (!document.hidden) await load();
      loop();
    }, every);
  }

  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    const body = input.value.trim();
    if (!body || send.disabled) return;
    send.disabled = true;

    try {
      await request(root.dataset.send, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ body }),
      });
      input.value = '';
      await load();
    } catch (e) {
      say(e.message);
    } finally {
      send.disabled = false;
    }
  });

  function closeChat() {
    queue = queue.then(async () => {
      const data = await request(root.dataset.close, { method: 'POST' });
      clear();
      render(data);
    }).catch((e) => say(e.message));
  }

  closeButton.addEventListener('click', () => {
    const question = window.FM_t('chat_close_confirm');
    if (tg && tg.initData && tg.showConfirm && tg.isVersionAtLeast('6.2')) {
      tg.showConfirm(question, (yes) => { if (yes) closeChat(); });
    } else if (window.confirm(question)) {
      closeChat();
    }
  });

  load().then(loop);
})();
