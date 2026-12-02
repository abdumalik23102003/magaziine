# Jonli yangilanish (FAZA 2)

Reverb (websocket) + `public/js/live.js` (Pusher protokoli, build kerak emas). Reverb yoki websocket ishlamasa sahifalar eski `wire:poll` bilan ishlayveradi.

## Ishga tushirish (Sail)

    ./vendor/bin/sail up -d            # reverb (8080) va queue konteynerlari ham ko'tariladi
    ./vendor/bin/sail artisan config:clear

Hodisalar `ShouldBroadcast` (navbat orqali): `queue` konteyneri ishlab turishi shart.

## .env

| Kalit | Ma'no |
| --- | --- |
| `BROADCAST_CONNECTION=reverb` | jonli rejim yoqiladi (`log`/`null` bo'lsa o'chiq) |
| `REVERB_APP_ID/KEY/SECRET` | Reverb ilovasi (productionda almashtiring) |
| `REVERB_HOST/PORT/SCHEME` | Laravel hodisani yuboradigan manzil (Sail: `reverb`:8080) |
| `LIVE_WS_HOST` | brauzer ulanadigan host (bo'sh bo'lsa sayt hosti) |
| `LIVE_WS_PORT`, `LIVE_WS_SCHEME` | brauzer porti va `http`/`https` (https saytda `wss`) |
| `LIVE_ENABLED=false` | majburan o'chirish |

## Brauzerda (JS)

    MagLive.private('orders.staff', { 'order.status': function (data) { ... } });
    MagLive.onStatus(function (s) { /* idle | connecting | online | offline */ });

Hodisalar `window` da `maglive:event` va `maglive:status` sifatida ham keladi (Livewire/Alpine uchun).

Kanal avtorizatsiyasi: `POST /broadcasting/auth` (web sessiya), kanallar `routes/channels.php` da.
