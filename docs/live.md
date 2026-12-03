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

## Hodisalar va kanallar

| Hodisa (brauzerda nomi) | Kanallar |
| --- | --- |
| `order.placed` | `orders.staff` |
| `order.status` (`from`: oldingi holat) | `orders.staff`, `customer.{userId}`, `courier.{courierId}`; kuryersiz `Ready` bo'lsa `couriers.open` ham |
| `order.courier` | `orders.staff`, `customer.{userId}`, yangi va eski `courier.{id}`; ochiq ro'yxatga kirsa/chiqsa `couriers.open` |
| `order.edited` (`by`, `ops`) | `orders.staff`, `customer.{userId}`, `courier.{courierId}` |

Payload: `id, number, status, status_label, step, has_courier, eta_at, at` (telefon va manzil yo'q).
Kim ulanadi: `orders.staff` xodimlar, `couriers.open` faol kuryerlar, `courier.{id}` shu kuryer, `customer.{id}` shu mijoz.

Tekshirish (admin panel konsolida): `MagLive.private('orders.staff', { '*': console.log })`, so'ng buyurtma holatini o'zgartiring.

## Support chat

| Hodisa | Kanallar |
| --- | --- |
| `message.sent` (`conversation_id`, `sender_type`, `body`) | `support.conversation.{id}` (xodimlar va suhbat egasi), `support.staff` (xodimlar) |

`SUPPORT_BROADCAST` bo'sh bo'lsa jonli rejimga ergashadi, `false` bo'lsa majburan o'chiriladi.
Mehmonlar (kirmaganlar) private kanalga kira olmaydi: ular avvalgidek poll qiladi.

## Production

Sxema: brauzer `wss://SAYT/app/...` -> nginx -> Reverb (`127.0.0.1:8080`). Laravel hodisani Reverb ga ichkaridan (`http://127.0.0.1:8080`) yuboradi.
Namunalar: `deploy/live/nginx.conf`, `deploy/live/supervisor.conf`.

Kalitlarni yaratish (har biri alohida):

    php -r "echo bin2hex(random_bytes(16)), PHP_EOL;"

`.env` (production):

    APP_ENV=production
    BROADCAST_CONNECTION=reverb
    QUEUE_CONNECTION=database
    REVERB_APP_ID=<tasodifiy>
    REVERB_APP_KEY=<tasodifiy>
    REVERB_APP_SECRET=<tasodifiy>
    REVERB_HOST=127.0.0.1
    REVERB_PORT=8080
    REVERB_SCHEME=http
    REVERB_SERVER_HOST=127.0.0.1
    REVERB_SERVER_PORT=8080
    REVERB_ALLOWED_ORIGINS=sayt.example.com
    LIVE_WS_HOST=
    LIVE_WS_PORT=443
    LIVE_WS_SCHEME=https
    TRUSTED_PROXIES=*

Tekshirish: `php artisan live:check --connect` (xato bo'lsa chiqish kodi 1).

Har deployda:

    php artisan config:cache
    php artisan queue:restart
    php artisan reverb:restart

Eslatmalar:
- Mini App (Telegram) va sayt faqat `wss` bilan ishlaydi: SSL majburiy.
- Reverb ko'p ulanish ochadi: serverda fayl limiti (`ulimit -n`) kamida 10000 bo'lsin.
- Jonli rejim uzilsa sahifalar avvalgi poll bilan ishlayveradi (60 soniya zaxira), hech narsa buzilmaydi.
- `LIVE_ENABLED=false` jonli rejimni darhol o'chiradi (`config:cache` dan keyin).
