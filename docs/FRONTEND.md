# Frontend dasturchi uchun qo'llanma (F7)

API: `docs/api/README.md`, `docs/api/openapi.json`, `docs/api/postman_collection.json`. Yangilash: `php artisan api:docs`.

## Tez boshlash

1. `cp .env.example .env && php artisan key:generate && php artisan migrate --seed` (yoki Sail: `./vendor/bin/sail up -d`).
2. `php artisan db:seed --class=QaScenarioSeeder` demo ma'lumot beradi (qarang `docs/DEMO.md`).
3. Postman'ga `postman_collection.json` ni import qiling, `base_url` va `token` o'zgaruvchilarini kiriting.
4. Token: `POST /api/v1/auth/login` yoki email kodi.

## CORS

Standart sozlama `api/*` ga barcha originlarni ruxsat etadi. Cheklash uchun `php artisan config:publish cors` qiling va `config/cors.php` da `paths` ga `api/*` va `allowed_origins` ga frontend domenini qo'shing
(token Authorization sarlavhasida, cookie yo'q: `supports_credentials=false`). Mini App va Blade sahifalari bir domenda, CORS kerak emas.

## Token saqlash

- SPA: xotirada (state), sahifa yangilanishi uchun `sessionStorage`; `localStorage` XSS xavfi tufayli tavsiya etilmaydi.
- Mobil: Keychain/Keystore.
- 401 kelsa tokenni tashlab, qayta kirish ekraniga o'ting. Chiqishda `POST /auth/logout`.

## Namuna

```js
const api = (path, opts = {}) => fetch(`${BASE}/api/v1${path}`, {
  ...opts,
  headers: { Accept: 'application/json', 'Content-Type': 'application/json', Authorization: `Bearer ${token}`, ...opts.headers },
  body: opts.body && JSON.stringify(opts.body),
}).then(async (r) => { const j = await r.json(); if (!r.ok) throw j.error; return j; });

const { data } = await api('/products?per_page=12');
await api('/cart/items', { method: 'POST', body: { variant_id: 12, quantity: 1 } });
```

Jonli yangilanish (Echo + Reverb): kanal imzosi uchun `authEndpoint: BASE + '/api/v1/broadcasting/auth'` va `auth.headers.Authorization`.

## Dizayn tokenlari

Qiymatlar `resources/css` va Tailwind sozlamasidan olinadi: ranglar, radius va shriftlar o'sha yerda yagona manba. Holat ranglari/so'zlari
`lang/*/status.php` va `OrderStatus::label()/icon()` da (barcha UI bir xil). Pul: butun so'm, `Money::display` kabi `1 234 so'm` ko'rinishi.

## CI va deploy ro'yxati

- [ ] `composer install --no-dev`, `npm ci && npm run build`
- [ ] `php artisan migrate --force`, `config:cache`, `route:cache`, `view:cache`
- [ ] Jarayonlar: web, `queue:work`, `schedule:run` (cron), `reverb:start`
- [ ] `.env`: `APP_URL`, `REVERB_*`, `TELEGRAM_*`, `API_TOKEN_DAYS`, `QA_MODE=false`, `QA_ALLOW_OWN_ORDERS=false`
- [ ] CI: `vendor/bin/pint --test`, `phpunit` (MySQL bilan; SQLite'da bitta o'nlik format testi yiqiladi), `php artisan api:docs --check`
