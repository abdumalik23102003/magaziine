# Magaziine API v1

Frontend dasturchi uchun to'liq qo'llanma. Tayyor fayllar: `openapi.json` (OpenAPI 3.0.3) va `postman_collection.json`
(Postman/Insomnia'ga import qilinadi). Ikkalasi marshrutlardan yasaladi: `php artisan api:docs` (testlar ularning yangiligini tekshiradi).

Asosiy manzil: `{APP_URL}/api/v1`. Hamma so'rov `Accept: application/json`. Matn tili: foydalanuvchi tili (`PATCH /me` `locale`: uz, ru, en),
bo'lmasa admin panel Sozlamalaridagi umumiy interfeys tili. `Accept-Language` e'tiborga olinmaydi.

## Javob shakli

Muvaffaqiyat: `{ "data": ..., "meta": ... }`. Ro'yxatlar sahifalanadi: `data`, `links`, `meta` (`current_page`, `per_page`, `total`, ...);
`?per_page=` (eng ko'pi 100, sukut 20) va `?page=`.

Xato: `{ "error": { "code": "...", "message": "...", "fields": { "maydon": ["..."] } } }`.

| HTTP | `error.code` | Qachon |
| --- | --- | --- |
| 401 | `unauthenticated` | token yo'q, noto'g'ri, muddati o'tgan yoki foydalanuvchi o'chirilgan |
| 403 | `forbidden` | token ruxsati yetmaydi |
| 404 | `not_found` | yo'q yoki boshqaning resursi |
| 409 | `http_error` | holat ruxsat bermaydi (masalan buyurtmani endi bekor qilib bo'lmaydi) |
| 422 | `validation_failed` | tekshiruv xatosi, `fields` ichida maydonlar |
| 429 | `too_many_requests` | limit (umumiy 120/daq, kirish 10/daq, checkout 10/daq) |

Pul: **butun so'm** (UZS), `currency: "UZS"`. Vaqt: ISO 8601.

## Kirish va tokenlar

Token `Authorization: Bearer {id}|{secret}` sarlavhasida yuboriladi. Muddati 30 kun (`API_TOKEN_DAYS`). Bazada faqat hash saqlanadi.

| Endpoint | Tavsif |
| --- | --- |
| `POST /auth/telegram` `{ init_data }` | Mini App `initData` -> token (faqat mijoz hisobi) |
| `POST /auth/email/request` `{ email }` | emailga kod (202) |
| `POST /auth/email/verify` `{ email, code }` | kod -> token (hisob yo'q bo'lsa ochiladi) |
| `POST /auth/login` `{ email, password }` | parol -> token (xodim, kuryer) |
| `POST /auth/logout` | tokenni bekor qiladi |
| `GET /me`, `PATCH /me` | profil, `abilities` |

Kirish javobi: `{ data: { token, token_type, expires_at, user } }`.

### Ruxsatlar (`abilities`)

Token ruxsatlari foydalanuvchi roli va punktlaridan olinadi:

| Ruxsat | Kimga | Nimaga |
| --- | --- | --- |
| `customer` | mijoz | katalog, savat, sevimlilar, checkout, buyurtmalar |
| `courier` | faol kuryer | `/courier/*` (kuryer ham mijoz endpointlarini ishlata oladi) |
| `staff` + `admin` / `moderator` / `operator` | xodim | `/staff/*` |
| `admin` | admin | `/admin/*` (CRUD) |
| `apartment:{id}` / `apartment:*` | xodim | ishlay oladigan punktlar (admin: hammasi) |

### Punkt tanlash (xodim)

Xodim ro'yxatlarini bitta punktga toraytirish uchun `X-Apartment-Id: {id}` sarlavhasini yuboradi (`all` = hammasi). O'ziga biriktirilmagan punkt: 403.
Kuryer faqat o'z punktidagi buyurtmalarni ko'radi va oladi.

## To'liq jarayon (buyurtma -> kuryer -> kassa)

```bash
# 1. Mijoz: kirish, savat, buyurtma
curl -X POST $B/auth/email/request -d '{"email":"ali@example.com"}' -H 'Content-Type: application/json'
curl -X POST $B/auth/email/verify  -d '{"email":"ali@example.com","code":"123456"}' -H 'Content-Type: application/json'   # -> token
curl -X POST $B/cart/items -H "Authorization: Bearer $T" -d '{"variant_id":12,"quantity":2}' -H 'Content-Type: application/json'
curl -X POST $B/checkout/preview -H "Authorization: Bearer $T" -d '{"delivery_lat":41.31,"delivery_lng":69.28}' -H 'Content-Type: application/json'
curl -X POST $B/checkout -H "Authorization: Bearer $T" -H 'Content-Type: application/json' -d '{
  "name":"Ali","phone":"+998901112233","city":"Tashkent","address":"Amir Temur 1",
  "delivery_method":"express","payment_method":"cod","delivery_lat":41.31,"delivery_lng":69.28}'

# 2. Xodim (operator): tasdiqlash, tayyorlash, kuryer biriktirish
curl -X POST $B/staff/orders/5/transition -H "Authorization: Bearer $S" -d '{"status":"preparing"}' -H 'Content-Type: application/json'
curl -X POST $B/staff/orders/5/transition -H "Authorization: Bearer $S" -d '{"status":"ready"}' -H 'Content-Type: application/json'

# 3. Kuryer: smena, olish, qadamlar, pul
curl -X POST $B/courier/shift/start -H "Authorization: Bearer $C"
curl      $B/courier/orders/open -H "Authorization: Bearer $C"
curl -X POST $B/courier/orders/5/take    -H "Authorization: Bearer $C"
curl -X POST $B/courier/orders/5/advance -H "Authorization: Bearer $C" -d '{"lat":41.30,"lng":69.25}' -H 'Content-Type: application/json'   # on_the_way
curl -X POST $B/courier/orders/5/advance -H "Authorization: Bearer $C"                                                                          # arrived
curl -X POST $B/courier/orders/5/collect -H "Authorization: Bearer $C" -d '{"collected_amount":170000}' -H 'Content-Type: application/json'    # delivered

# 4. Kassa: pulni tasdiqlash
curl -X POST $B/staff/orders/5/confirm-payment -H "Authorization: Bearer $S"                                                                      # completed
```

Buyurtma holatlari: `pending -> confirmed -> preparing -> ready -> assigned -> on_the_way -> arrived -> delivered -> completed`,
yo'lda `failed`, yo'ldan oldin `cancelled`. Xodim uchun ruxsat etilgan keyingi holatlar `GET /staff/orders/{id}` dagi `allowed_statuses` da.

## Jonli kanallar (Reverb)

Pusher protokoli (`pusher-js`/Echo), kalit va manzil: `REVERB_APP_KEY`, `REVERB_HOST`, `REVERB_PORT`, `REVERB_SCHEME`.
Xususiy (private) kanalga ulanish imzosi: `POST /api/v1/broadcasting/auth` (Bearer token) bilan `{ socket_id, channel_name }`.

| Kanal | Kim | Mazmun |
| --- | --- | --- |
| `private-orders.staff` | xodim | barcha buyurtma hodisalari, smena o'zgarishi |
| `private-apartment.{id}.orders` | admin yoki shu punkt xodimi | shu punktdagi buyurtma hodisalari va smenalar |
| `private-customer.{userId}` | mijozning o'zi | uning buyurtma hodisalari |
| `private-courier.{courierId}` | kuryerning o'zi | unga tegishli buyurtma hodisalari |
| `private-couriers.open` | faol kuryerlar | ochiq (kuryersiz, tayyor) buyurtmalar o'zgarishi |

Hodisalar (`broadcastAs`) va payload:

| Hodisa | Payload |
| --- | --- |
| `order.placed` | `id, number, status, status_label, step, has_courier, eta_at, at` |
| `order.status` | yuqoridagi + `from` (oldingi holat) |
| `order.courier` | yuqoridagi (kuryer almashdi/olib tashlandi) |
| `order.edited` | yuqoridagi + o'zgarish ma'lumoti |
| `payment.collected` | yuqoridagi + `collected_amount` (so'm) |
| `courier.shift` | `courier_id, on_shift, on_pause, at` |

Telefon va manzil kabi shaxsiy ma'lumotlar payloadda yo'q: tafsilot uchun REST endpointdan o'qing. Jonli rejim o'chiq bo'lsa
(`LIVE_ENABLED`/kalit yo'q) hodisalar yuborilmaydi: har 10-60 soniyada REST'dan so'rang.

## Hujjatni yangilash

Yangi endpoint qo'shilganda `app/Support/ApiSummaries.php` ga tavsif yozing va `php artisan api:docs` ni ishga tushiring.
