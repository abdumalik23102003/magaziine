# Arxitektura: modulli monolit (F6)

Bitta Laravel ilova, ichida aniq chegarali modullar. Alohida servisga ajratish faqat quyidagi mezonlar bajarilganda.

## Qatlamlar

```
UI:      Filament (admin/partner) | Http/Controllers (web, TMA, API v1) | Telegram bot ekranlari
Domen:   app/Services/{Modul}  +  Models, Events, Observers, Policies, Enums, Support
```

Qoida (testlanadi, `tests/Unit/ArchitectureTest.php`): domen qatlami Filament, Controller va Middleware'ga bog'lanmaydi;
controller Filament'ni, Filament controller'ni ishlatmaydi.

## Modullar (`app/Services`)

| Modul | Mas'uliyat | Asosiy sinflar |
| --- | --- | --- |
| Orders | buyurtma hayoti, holat mashinasi, checkout, savat, kassa | OrderService, OrderStateMachine, CheckoutPlacement, CartService, CashierService |
| Couriers | smena, biriktirish, zimma/ish haqi, joylashuv | CourierService, CourierShiftService, OrderAssignmentService, CourierCustody, CourierLedger |
| Catalog | mahsulot, brend, moderatsiya, navigatsiya | ProductService, ProductCatalog, ModerationQueueService |
| Apartments | punkt tanlash, yaqin punkt, kontekst | ApartmentContext, ApartmentResolver, ApartmentSelection |
| Accounts | kirish, bog'lash, birlashtirish, QA taqlid | EmailSignInService, TelegramAuthService, AccountMerger |
| Helpdesk | support chat va inbox | SupportChatService, SupportInboxService |
| Reporting | analitika, audit | SalesAnalytics, DashboardStatsService, AuditLogger |
| Api | token auth | ApiTokenService |
| Telegram, Routing, Geocoding | tashqi tizim adapterlari | BotApi, BotKernel, RoutingService, Geocoder |

Reporting/AuditLogger hammaga umumiy yadro hisoblanadi.

## Bog'lanish auditi (F6 boshida)

`Services` -> Filament/Http: **0** (toza). Modullararo yo'nalishlar `ArchitectureTest::ALLOWED_MODULE_EDGES` da qotirilgan:
yangi bog'lanish testni yiqitadi, ya'ni qaror hujjat va ro'yxat bilan birga qabul qilinadi.

Ma'lum qarzlar:

1. **Orders <-> Couriers aylanasi**: `OrderStateMachine`/`CashierService` kuryer zimmasi bilan, `CourierOrderService` holat mashinasi bilan bog'langan. Rejа: holat o'zgarishini hodisa (`OrderStatusChanged`) orqali Couriers ga uzatish.
2. **Models -> Services\Apartments\ApartmentContext** (`ApartmentScope`, `BelongsToApartment`) va `Support\OrderTimeline -> CourierLocationService`: kontekstni `Support` ga ko'chirish yoki interfeys.
3. **Bot qatlami to'g'ridan-to'g'ri Eloquent** (14 fayl): ekranlar servis chaqiruvlariga o'tkazilsin; test soni oshishiga yo'l qo'ymaydi.
4. Namespace'lar ko'chirilgan, lekin Eloquent modellari hali bitta `App\Models` da: modulga bo'lish keyingi bosqich.

## Alohida konteynerlar

`compose.yaml` (Sail): `laravel.test` (web), `reverb` (websocket), `queue` (`queue:work`), `scheduler` (`schedule:work`: location purge va boshqalar), `mysql`, `mailpit`.
Production: bir xil image, turli buyruq: web (php-fpm/octane), `queue:work`, `schedule:run` (cron har daqiqa), `reverb:start`, bot (webhook bo'lsa web ichida; `telegram:poll` bo'lsa alohida worker).

## "Bot alohida servis" mezonlari

Faqat quyidagilardan kamida ikkitasi bo'lsa ajratiladi: (1) bot yuklamasi web'ni sekinlashtirsa; (2) bot alohida jamoa/deploy tsikli talab qilsa;
(3) 3-qarz (bot -> Eloquent) tugagan va bot faqat servis/API orqali ishlasa. Shu paytgacha API v1 (`docs/api`) ajratish uchun tayyor chegara.

## Qoida yangi kod uchun

Yangi servis modul papkasiga; modullararo chaqiruv kerak bo'lsa `ALLOWED_MODULE_EDGES` ni sababi bilan yangilang; UI qatlamidan faqat servis orqali.
