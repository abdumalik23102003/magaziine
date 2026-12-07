# Magaziine: imkoniyatlar xaritasi (FAZA F0, T0.1)

Kod bo'yicha yozilgan (2026-12-03, `routes/*.php`, `app/Filament`, `app/Services/Telegram/Bot`, policy'lar). Bir bot, bir Laravel loyiha: sayt, Telegram bot, Mini App, kuryer ilovasi va ikkita Filament panel.
Rollar: [ROLES.md](ROLES.md). Demo: [DEMO.md](DEMO.md). Pul: so'm (butun son), `App\Support\Money::display()`.

## 1. Qayerda nima bor (qisqa)

| Yuza | Kim uchun | Manzil | Nima |
| --- | --- | --- | --- |
| Sayt | mijoz, mehmon | `/` | katalog, savat, buyurtma, profil, support chat |
| Telegram bot | mijoz, kuryer, xodim | bot chat | mijoz do'koni, kuryer menyusi, xodim ulash, support |
| Mini App | mijoz | `/tma` (botdagi tugma) | yengil mobil do'kon |
| Kuryer ilovasi | kuryer | `/courier` (botdagi tugma) | smena, buyurtmalar, qadamlar, hisob |
| Admin panel | admin, moderator, operator | `/admin` | kassa, buyurtmalar, kuryerlar, katalog, support, audit |
| Hamkor panel | hamkor (partner), admin | `/partner` | o'z brendi: mahsulot, maqola, buyurtma qatorlari |

## 2. Mijoz: sayt

| Bo'lim | Nima qiladi | Qanday ochiladi |
| --- | --- | --- |
| Katalog | kategoriya, mahsulot, qidiruv, chegirma narxi | `/catalog`, `/categories/{slug}`, `/products/{slug}` |
| Brendlar | brend sahifasi (scroll-story video bo'lsa) | `/brands`, `/brands/{slug}` |
| Blog | maqolalar, izohlar (kirganlar) | `/blog`, `/blog/{slug}` |
| Savat | qo'shish, o'zgartirish, o'chirish, jami, bepul yetkazish chegarasi (200 000 so'm) | `/cart`, savat paneli |
| Istaklar | yoqtirganlar, savatga ko'chirish | `/wishlist` |
| Buyurtma berish | manzil (xarita/geokod), yetkazish usuli (Express, Evening, Morning), to'lov (naqd, kartani kuryerga) | `/checkout` |
| Buyurtmalarim | ko'rish, tahrirlash (kuryer olguncha), bekor qilish, qayta buyurtma, qator qo'shish/o'chirish | `/profile`, `/orders/{id}` |
| Profil va sozlamalar | ism, parol, avatar, til/mavzu, email tasdiqlash va hisob birlashtirish, Telegram ulash | `/profile`, `/settings` |
| Kirish | parol, emailga kod, Telegram vidjeti, ijtimoiy tarmoq (OAuth), Telegram havolasi | `/login`, `/login/code`, `/auth/*`, `/telegram/login/{token}` |
| Sharhlar | mahsulot va maqolaga izoh (kirganlar) | mahsulot/maqola sahifasi |
| Support chat | operator bilan jonli yozishma | sayt chat tugmasi, `/support/chat` |
| Statik sahifalar | ma'lumot sahifalari | `/{page}` |

## 3. Mijoz: Telegram Mini App (`/tma`)

Kirish Telegram `initData` orqali, parolsiz. Brauzerda test uchun QA markazi (7-bo'lim).

| Bo'lim | Manzil |
| --- | --- |
| Katalog, mahsulot, sharhlar | `/tma`, `/tma/products/{slug}` |
| Savat va buyurtma berish | `/tma/cart`, `/tma/checkout` |
| Buyurtmalar, qayta buyurtma | `/tma/orders`, `/tma/orders/{id}` |
| Sevimlilar | `/tma/favorites` |
| Profil: email, avatar, Telegram, hisob birlashtirish | `/tma/profile` |
| Support | `/tma/support` |
| Rejim almashtirish (faqat kuryerga: Mijoz/Kuryer) | `/tma/mode` |

## 4. Telegram bot (bitta bot, rolga qarab menyu)

| Buyruq / tugma | Kim | Nima |
| --- | --- | --- |
| `/start`, `/menu` | hamma | asosiy menyu (rolga qarab) |
| Menyu: katalog, qidiruv (`/search so'z`), savat, sevimlilar, buyurtmalar, support, profil, sozlamalar | mijoz | do'kon to'liq botda: savatdan buyurtmagacha (`CheckoutFlow`) |
| `/courier`, `/customer`, `/mode` | kuryer | kuryer yoki mijoz menyusiga o'tish |
| Kuryer menyusi: smena tugmalari, ilovani ochish (`web_app`, faqat HTTPS) | kuryer | smenani boshlash/pauza/tugatish, buyurtma xabarlari |
| `/start courier_...` (taklif havolasi) | yangi kuryer | kuryer bo'lib qo'shilish (`CourierJoinScreen`) |
| `/staff`, `/start staff_...` | xodim | Telegramni xodim hisobiga ulash (`StaffScreen`) |
| `/website` | hamma | saytga havola |
| `/cancel` | hamma | joriy jarayonni to'xtatish |
| Xabarnomalar | mijoz, kuryer | buyurtma holati, yangi buyurtma, tayinlash (`TelegramNotifier`, `CourierOrderNotifier`) |

Default rejim: faol kuryer kuryer menyusini, qolganlar mijoz menyusini ko'radi (`BotMode`).

## 5. Kuryer ilovasi (`/courier`)

| Bo'lim | Nima | Manzil |
| --- | --- | --- |
| Bosh | joriy buyurtma, bitta katta qadam tugmasi, boshqa buyurtmalar | `/courier` |
| Smena | boshlash, pauza, davom, tugatish (qo'lida buyurtma bo'lsa tugatib bo'lmaydi) | smena paneli |
| Ochiq / Menda / Tugatilgan | ro'yxatlar; "Oldim" (smenada, pauzada emas, ko'pi bilan 3 faol buyurtma) | `/courier/open`, `/mine`, `/done` |
| Buyurtma | qadamlar: Oldim, Yo'lga chiqdim, Yetib keldim, Topshirdim (pul, ixtiyoriy 4 xonali kod); Yetkazilmadi (sabab bilan); Tovar yo'q belgisi | `/courier/orders/{id}` |
| Hisob | zimma, topshirish kerak, ish haqi, tarix | `/courier/account` |
| Rejim | "Mijoz rejimi"ga o'tish | `/courier/mode` |
| Yo'riqnoma | birinchi kirishda 3 qadam | avtomatik, "? Yo'riqnoma" |

## 6. Admin panel (`/admin`)

Menyu guruhlari `app/Filament/AdminNavigation.php`. Elementni faqat ruxsati bor rol ko'radi.

| Guruh | Element | Nima qiladi | Kim |
| --- | --- | --- | --- |
| Operatsion faoliyat | Kassa terminali | "Nima qilish kerak" navbati: qabul qilish, tayyorlash, kuryer biriktirish, pulni tasdiqlash; 10 soniyada yangilanadi | moderator, admin |
|  | Buyurtmalar (+Order360) | ro'yxat, tahrir, holat, buyurtma 360 ko'rinishi | moderator, operator, admin |
|  | Kuryerlar | telefon bo'yicha qo'shish, taklif havolasi, bloklash, olib tashlash | moderator, admin |
|  | Kuryer hisobi | qarz, ish haqi, qo'lda bonus/jarima/to'lov | moderator, admin |
|  | Kuryer hisobotlari | smena va kassa hisobotlari | moderator, admin |
|  | Support inbox | operator javoblari, tayyor javoblar | operator, admin |
|  | Moderatsiya | mahsulot/maqola tasdiqlash | moderator, admin |
| Katalog | Mahsulotlar, Kategoriyalar, Brendlar, Birliklar | CRUD | admin (moderator ko'radi/tasdiqlaydi) |
| Kontent | Maqolalar, Tayyor javoblar | CRUD | admin, moderator; tayyor javoblar operator |
| Sozlamalar | Xodim Telegrami | Telegramni xodim hisobiga ulash | har qanday faol xodim |
|  | QA markazi, QA buyurtma konsoli | test rejimi (faqat `QA_MODE=true`) | admin |
| Kirish boshqaruvi | Foydalanuvchilar, Faoliyat (audit) | rollar, bloklash, audit jurnali | admin |
| Bosh sahifa | vidjetlar | `AdminOverview`, `ModeratorOverview`, `OperatorOverview`, `ShopStats` | rolga qarab |

## 7. Test rejimi (QA)

`.env`: `QA_MODE=true` (productionda yopiq, `QA_ALLOW_PRODUCTION` bilan ochiladi), `QA_FAKE_TELEGRAM=true` (xabarlar haqiqiy Telegramga ketmaydi).
Admin panel, Sozlamalar, QA markazi: mijoz yoki kuryer sifatida kirish ("shu brauzerda" yoki bir martalik havola), kuryer qilish. QA buyurtma konsoli: har qadamni tugma bilan bajarish. Qizil "TEST REJIM" lentasi, audit'da haqiqiy admin saqlanadi.

## 8. Hamkor panel (`/partner`)

Brend profili, o'z brendi mahsulotlari (tasdiqlashga yuboradi), maqolalar, o'z mahsulotlari bo'yicha buyurtma qatorlari, savdo statistikasi (`PartnerStats`).

## 9. Texnik

| Narsa | Nima |
| --- | --- |
| Demo ma'lumot | `php artisan demo:fresh` (to'liq to'plam: katalog, punktlar, odamlar, izohlar, buyurtmalar); `db:seed` faqat ma'lumotnoma |
| `php artisan live:check` | jonli yangilanish sozlamasi tekshiruvi (`docs/live.md`) |
| Audit | `AuditLogger`, panelda "Faoliyat" (admin) |
| Til | uz / ru / en (`lang/`) |
| Pul | so'm, `Money::display()` |

## 10. Hali yo'q va ma'lum kamchiliklar

| Narsa | Holat |
| --- | --- |
| Apartments (nuqta/filial) | yo'q (F3, F4) |
| Eng yaqin nuqta, masofa/vaqt (geo) | yo'q (G) |
| Ochiq JSON API | yo'q (F5) |
| Jonli yangilanish | qisman: kassa hali `wire:poll.10s`; kuryer va mijoz ekrani to'liq real vaqtda emas (F2 qoldig'i) |
| Kuryer qarzi/ish haqi yangi qoidasi (qabul qilganda qarz) | yo'q (M) |
| Kuryer joyini kuzatish | yo'q (L) |
| Chiroyli dashboard | yo'q (D) |
| Kassa qidiruvi | raqamli qidiruv buyurtma ID bilan birga telefon raqamini ham qidiradi (`FiltersCashierOrders`), tuzatish kechiktirilgan |
| `web_app` tugmalari | faqat HTTPS manzilda (lokalda ngrok/cloudflared) |

## 11. Roadmap (slayd matni)

1. Hozir: so'm, test rejimi, bot rollari, tushunarli kassa va kuryer ilovasi.
2. Keyingi: kuryer qarzi qoidasi, punktlar (apartments), eng yaqin punkt va masofa, jonli panel, kuryer kuzatuvi.
3. Keyin: dashboard, tayyor javoblar, ochiq API, modulli monolit, frontend topshirish to'plami.
