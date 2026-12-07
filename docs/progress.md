# Magaziine: TZ v2 bo'yicha progress

Hujjat: `Magaziine Test rejimi, Apartments, API va servislarga ajratish (TZ v2).md`. Tartib (6-bo'lim):
1-guruh S -> F1 -> B -> U -> F0; 2-guruh M -> F3 -> G + F4 -> F2 -> L; 3-guruh D -> R -> F5 -> F6 -> F7.
Har sessiya: umumiy qoidalar (1-bo'lim) + kerakli faza/topshirish yozuvi. Kod `cat`/idempotent `.sh` ko'rinishida.

## Holat (oxirgi yangilanish: barcha fazalar tugadi)

| Faza | Holat | Izoh |
| --- | --- | --- |
| S (so'm) | tayyor | `s1-t1..t5` |
| F1 (test rejimi) | tayyor | `f1-a..f`, QA markazi |
| **B (botda rollar)** | **tayyor** | B1 `f-b1-botmode.sh`, B2 `f-b2-courier-screen.sh`, B3-B5 `f-b3-b5-finish.sh` (`BotChatSync`, `CourierBotObserver`, xabar tugmalari, `/courier/mode` va `/tma/mode`, `CourierModeTest`) |
| **U (kassa/kuryer UX)** | **tayyor** | TU.1-TU.5 skriptlari yozilgan, tafsilot pastda: "FAZA U: holat" |
| **F0 (xarita, demo)** | **tayyor (hujjat)** | `f0-hujjatlar.sh`: `docs/FEATURES.md`, `docs/ROLES.md`, `docs/DEMO.md` |
| **M (qarz va ish haqi)** | **tayyor (kod)** | `m-tm1-qoida.sh`, tafsilot pastda: "FAZA M natijasi" |
| F3, G, F4, L | tayyor | apartment izolyatsiyasi, nuqta tanlash, kuryer joylashuvi va tozalash |
| F2 (jonli panel) | tayyor | `OperationsBoard`, `PaymentCollected`, `CourierShiftChanged`, punkt kanallari |
| D, R | tayyor | analitika dashboardi, javob shablonlari tillari |
| F5 | tayyor | API v1 (79 endpoint), o'z token auth, `docs/api/` (OpenAPI, Postman) |
| F6 | tayyor | servislar modul papkalarida, `docs/ARCHITECTURE.md`, `ArchitectureTest`, queue/scheduler konteynerlari |
| F7 | tayyor | `docs/FRONTEND.md` |
| TZ v4 (T4.0-T4.8) | tayyor | papka tozalash, `Settings` (interfeys tili), `BaseSeeder`/`DemoSeeder`, `demo:fresh`/`demo:status`, `DemoGuard`, QA tugmasi. T4.9 (to'liq tarjima) qoldi |
| TZ v3 | tayyor | "?" yordam matnlari (`lang/uz/help.php`, `Help`), ko'p biriktirish, ommaviy qoldiq/narx, Excel/CSV import (`SpreadsheetReader`, `ApartmentProductImporter`), hisob bog'lash qadamlari |

TZ dan tashqari bajarilgan: jonli support chat (`f2-d`), production tayyorgarligi, `php artisan live:check`, `docs/live.md`.

## Faza B natijasi

- `users.bot_mode`, `App\Support\BotMode` (default: faol kuryer -> courier, boshqalar -> customer; bloklangan kuryerda saqlangan qiymat e'tiborga olinmaydi).
- Bot: kuryer menyusi, `/courier /customer /mode`, smena tugmalari (`cs:*`), rejim (`cm:*`), chatga xos buyruqlar va pastdagi menyu tugmasi (`BotChatSync`).
- `CourierBotObserver` (`Courier` modeli): qo'shildi/tiklandi/blokdan chiqdi -> kuryer rejimi; bloklandi/olib tashlandi -> mijoz menyusi.
- Kuryerga xabarlarda ilovani ochadigan `web_app` tugma (HTTPS bo'lsa).
- Mini App: kuryer ilovasi hisobida "Mijoz rejimi", mijoz profilida (faqat kuryerga) "Kuryer rejimi".
- Eslatma: `web_app` tugmalari faqat HTTPS manzilda ishlaydi (lokalda ngrok/cloudflared).

<!-- faza-u:start -->
## FAZA U: holat (TZ 7-bo'lim, TU.1-TU.5)

| Band | Holat | Fayl / skript |
| --- | --- | --- |
| TU.1 UX audit | tayyor | `docs/ux-audit.md`, `u-tu1-audit.sh` |
| TU.2 Kassa: "Nima qilish kerak" navbati | tayyor | `u-tu2-kassa.sh` |
| TU.3 Kuryer ilovasi: bitta joriy buyurtma | tayyor | `u-tu3-kuryer.sh` |
| TU.4 Holat so'zlari/ranglari yagona, bo'sh holatlar | tayyor | `u-tu4-holat.sh` (`lang/*/status.php`, `OrderStatus::label()/icon()`, `StatusUnifiedTest`) |
| TU.5 Birinchi kirish ko'rsatmasi | tayyor | `u-tu5-yoriqnoma.sh` (`partials/first-run`, `lang/*/ux_guide.php`, `FirstRunGuideTest`) |

FAZA U tugadi, F0 hujjatlari yozildi. Keyingi: 2-guruh, FAZA M (kuryer qarzi va ish haqi qoidasi).
Skriptlar yozilgan, lekin muallif testlarni yurgizib tasdiqlamaguncha "tayyor" faqat kod yozilganini bildiradi.
<!-- faza-u:end -->

<!-- ochiq-masalalar:start -->
## Ochiq masalalar

- Kassa qidiruvi (`FiltersCashierOrders`): raqamli qidiruv buyurtma ID bilan birga telefon raqamini ham qidiradi (masalan `44` telefonida `44` bor boshqa buyurtma ham chiqadi). Tuzatish kechiktirilgan, test o'zgartirilmaydi, `CourierMoneyPagesTest` 8/8 o'tgan.
- Muallif testlarni yurgizib tasdiqlamaguncha "tayyor" faqat kod yozilganini bildiradi.
<!-- ochiq-masalalar:end -->

## FAZA M natijasi (kuryer qarzi va ish haqi)

- Qoida: kuryer buyurtmani qabul qilishi bilan summa zimmasiga yoziladi (`custody`, naqd summa bo'lsa); olib tashlash, bekor, yetkazilmadi, tovar qaytdi: `custody_release`; kassaga topshirish: `handover`; ish haqi (`earning`) faqat kassir buyurtmani yopgach.
- `App\Services\Couriers\CourierCustody::sync()` buyurtma holatidan hisoblaydi, `OrderCustodyObserver` har saqlashda chaqiradi (idempotent). Migratsiya: `courier_transactions.cycle` (bir buyurtmada zimma bir necha marta ochilib yopilishi mumkin, unikal: order_id + type + cycle).
- Kassir yopganda: zimma bor bo'lsa faqat olingan summa farqi `adjustment` bilan tuzatiladi; zimma hech qachon bo'lmagan eski buyurtmada eski yo'l (`collect`).
- Eski ochiq buyurtmalar uchun: `php artisan courier:backfill-custody` (`--dry-run`), qayta yurgizish xavfsiz.
- Ekranlar: kuryer hisobi (Zimmada, Kutilmoqda), kassa "Kuryer hisobi" (Topshirishi kerak, Zimmada, Ish haqi yopilgan, Kutilmoqda), smena yakuni (jami zimmada). Hisobot "yig'ilgan" = collect + custody + release.
- Testlar: `CourierCustodyTest` (qabul, takroriy saqlash, olib tashlash va qayta olish, almashtirish, bekor/yetkazilmadi, to'liq aylana, farq, eski yo'l, oldindan to'langan, holdings, backfill).

## FAZA 3 — Apartments poydevori (bajarildi, testlarni ishga tushirish kerak)
- T3.1 migratsiyalar + data-migratsiya (Asosiy apartment), T3.2 modellar/factory, T3.3 ApartmentContext + ApartmentScope (Order, Courier) + BelongsToApartment, T3.4 Filament ApartmentResource (xodim/kuryer/mahsulot relation manager), T3.5 ApartmentPolicy + docs/permissions.md, T3.6 tests/Feature/ApartmentFoundationTest.php.

## FAZA G, 1-qism (geo yadro) — bajarildi, testlarni ishga tushirish kerak
- TG.1 RoutingService + OsrmDriver (kesh, timeout, xatoda zaxira) + HaversineDriver, config/routing.php (.env: ROUTING_DRIVER=osrm, OSRM_URL), GeoServiceProvider.
- TG.2 lat/lng majburiy (Filament) + DB unique(lat,lng). ESLATMA: "Asosiy apartment" lokatsiyasini admin panelda kiritishi shart (hozir bo'sh: resolver uni o'tkazib yuboradi).
- TG.3 ApartmentResolver::forCart(lat, lng, items[variant_id, quantity]) -> ApartmentResolution (apartment, route, error, missingVariantIds).
- TG.8 tests/Feature/GeoRoutingTest.php.
- Qoldi G: TG.4 katalog filtri (punkt tanlash), TG.5 checkout ko'rsatish + orders.route_distance_m/route_duration_s, TG.6 EtaService, TG.7 geokodlash/qo'lda tanlash. Keyin F4 (T4.3-T4.7: qoldiq kamayishi apartment_product bo'yicha, kuryer ochiq ro'yxati, filtrlar, vaqt zonasi, QA/seeder).

## FAZA G, 2-qism (katalog filtri, checkout, ETA) — bajarildi, testlarni ishga tushirish kerak
- TG.4 `ApartmentSelection` (sessiya: `?punkt=auto|id`), `Product::atApartment()` (pivot qoldig'i 0 bo'lsa yashirin), katalog filtri `partials/apartment-picker` (sayt), Mini App katalogida ham filtr (tanlash tugmasi F4 T4.5 da). Lokatsiyali punkt yo'q bo'lsa filtr umuman ishlamaydi.
- TG.5 `CheckoutApartment` + `POST /checkout/apartment` (JSON qator: "Eng yaqin punkt: X, ~2.4 km, ~25 daqiqa"), `partials/checkout-apartment` + `public/js/pages/checkout-apartment.js`. `orders.route_distance_m/route_duration_s/route_source` (yangi migratsiya), `OrderService::place` punktni saqlaydi va `apartment_product.stock` ni kamaytiradi (null bo'lsa tegmaydi).
- TG.6 `EtaService`: buyurtmada yo'l bo'lsa ETA = tayyorlash (`ETA_PREP_MINUTES`, 10) + yo'l vaqti; yo'lda: kuryerning yangi joyi bo'lsa kuryer -> mijoz yo'li. Yo'li yo'q buyurtmalarda eski me'yor.
- TG.7 Pin yo'q bo'lsa: manzildan geokodlash, bo'lmasa mijoz qo'lda punkt tanlaydi.
- `ROUTING_ENFORCE` (default false): false bo'lsa punkt topilmasa buyurtma Asosiy punktga tushadi; true bo'lsa radiusdan tashqari, tovar yetmasligi va joy noma'lumligi buyurtmani rad etadi.
- Qoldi: F4 (T4.3-T4.7: kuryer ochiq ro'yxati, kassa/hisobot filtri, Mini App va bot UI, vaqt zonasi, QA/seeder).
