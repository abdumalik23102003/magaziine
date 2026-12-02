/*
 * Jonli sahifa yangilash (Blade sahifalar: kuryer, mijoz, TMA). Kerak bo'lgan element:
 *   <div data-live-region="main" data-live-channel="customer.5" data-live-match="42">
 * data-live-channel: bo'shliq bilan ajratilgan private kanallar; data-live-match: faqat shu buyurtma id si uchun (ixtiyoriy).
 * Hodisa kelganda sahifa qayta yuklanadi (tma.js tinglovchilari yangidan o'rnatilishi uchun). Forma maydonida yozayotgan
 * yoki sahifa yashirin bo'lsa, kutadi. Aloqa uzilib tiklansa, o'tkazib yuborilgan hodisalar uchun bir marta yangilaydi.
 */
(function () {
    'use strict';

    var root = document.querySelector('[data-live-region][data-live-channel]');
    if (!root || !window.MagLive) {
        return;
    }

    var channels = (root.getAttribute('data-live-channel') || '').split(/\s+/).filter(Boolean);
    var match = root.getAttribute('data-live-match');
    var timer = null;
    var waiting = false;

    function typing() {
        var el = document.activeElement;

        return !!el && /^(INPUT|TEXTAREA|SELECT)$/.test(el.tagName) && el.type !== 'checkbox' && el.type !== 'radio' && el.type !== 'button' && el.type !== 'submit';
    }

    function refresh() {
        if (document.hidden || typing()) {
            waiting = true;

            return;
        }

        waiting = false;
        window.location.reload();
    }

    function schedule() {
        clearTimeout(timer);
        timer = setTimeout(refresh, 500);
    }

    function onEvent(data) {
        if (match && data && String(data.id) !== String(match)) {
            return;
        }

        schedule();
    }

    channels.forEach(function (name) {
        window.MagLive.private(name, { '*': onEvent });
    });

    document.addEventListener('focusout', function () {
        if (waiting) {
            setTimeout(schedule, 300);
        }
    });

    document.addEventListener('visibilitychange', function () {
        if (!document.hidden && waiting) {
            schedule();
        }
    });

    var wasOffline = false;
    window.MagLive.onStatus(function (status) {
        if (status === 'offline') {
            wasOffline = true;
        } else if (status === 'online' && wasOffline) {
            wasOffline = false;
            schedule();
        }
    });
})();
