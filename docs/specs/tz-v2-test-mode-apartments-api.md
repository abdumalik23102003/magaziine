# Magaziine: Test rejimi, Apartments, API va servislarga ajratish (TZ v2)

Sana: 2026-12-02. Repo: magaziine (Laravel 13, Filament 5, Sail/MySQL). Bu hujjat har fazani **alohida sessiyaga** berish uchun yozilgan: sessiyaga "1. UMUMIY QOIDALAR" + kerakli FAZA bo'limi tashlanadi. Eski `docs/specs/courier-tz.md` (F1 dan F7 gacha) bajarilgan, bu uning davomi.

---

## 0. KODDAN OLINGAN HOLAT (men o'qib chiqdim)

**Hajm:** app/ \~21 000 qator PHP, 63 ta servis/yordamchi fayl, 82 ta test fayli (\~620 test funksiya). Bot, Mini App, sayt va Filament panel bitta Laravel loyihada.

**Kuryer mantiqi allaqachon bor:**

- Smena: boshlash, pauza, davom, tugatish (`CourierShiftService`). Tugatishda qo'lida buyurtma bo'lsa ruxsat yo'q.
- Ro'yxatlar: Ochiq / Menda / Tugatilgan; "Olish" qulf bilan, smenada va pauzada emas bo'lishi shart, bir vaqtda eng ko'pi 3 ta faol buyurtma (`CourierOrderService`, `config/courier.php`).
- Qadamlar: assigned -> on\_the\_way -> arrived -> delivered; "pul olindi" summasi, ixtiyoriy 4 xonali kod; "Yetkazilmadi" (sabab bilan); "Tovar yo'q" belgisi.
- Kuryer hisobi (ledger), ETA, lokatsiya, kuryerga bot xabarlari.
- Admin: Kuryerlar resursi (telefon bo'yicha qo'shish, taklif havolasi, bloklash), Kassa terminali (10 soniyada avtoyangilanadi), kuryer biriktirish/olib tashlash, kuryer hisoblari, hisobotlar, xodim Telegramini ulash.
- Kuryer = `couriers` jadvali + `users` (roli `customer`), shuning uchun kuryer mijoz sifatida ham buyurtma bera oladi.
- Demo ma'lumot: `php artisan db:seed --class=CourierSeeder` (courier1..4@magaziine.test, client@magaziine.test, parol `password`, 3 ta demo buyurtma).

**Muammolar (nega sinash qiyin):**

1. `/courier` va `/tma` faqat `users.telegram_id` bor foydalanuvchiga ochiladi va kirish haqiqiy Telegram `initData` bilan (`EnsureCourier`, `EnsureTelegramUser`, `tma-login.js`). Brauzerda ochib bo'lmaydi. Admin boshqa odam nomidan kira olmaydi: "kim sifatida" almashtirish yo'q (kodda impersonation/dev-login topilmadi).
2. Botda /courier buyrug'i yo'q: 2026-12-02 da sinab ko'rildi, bot oddiy mijoz menyusini qaytardi. Kuryer ilovasiga olib boradigan tugma ham yo'q. Alohida bot kerak emas: bitta bot, rolga qarab menyu (FAZA B).
3. `CourierOrderService::take()` kuryerga o'z buyurtmasini olishni taqiqlamaydi (kuryer ham mijoz bo'lgani uchun). Qoida kerak.
4. Kassa jonli emas: `wire:poll.10s`. Broadcasting sozlanmagan (`BROADCAST_CONNECTION=log`).
5. Apartments (filial/nuqta) tushunchasi yo'q: buyurtma, mahsulot, kuryer, xodim, mijoz hech qaysi nuqtaga bog'lanmagan.
6. Faqat web va Mini App uchun controller bor; ochiq JSON API yo'q.

---

## 1. UMUMIY QOIDALAR (har sessiya boshiga qo'shib yuboring)

- Stek: Laravel 13, Filament 5, PHP 8.4, Sail (`./vendor/bin/sail ...`), MySQL. Mavjud uslub: servis + observer + policy; hisob-kitob servisda, controller/blade ichida emas.
- Kod faqat `cat <<'EOF' > fayl` bloklari yoki bitta idempotent `.sh` skript ko'rinishida. Skript o'zgartirilgan fayllar zaxirasini `storage/app/script-backups/<vaqt>` ga oladi va oxirida qaysi test buyruqlarini yurgizishni yozadi. Sessiya ichida install/test buyruqlari yurgizilmaydi, kod faqat o'qib yoziladi.
- Har vazifa (T-raqamli) mustaqil: oldingi sessiya yozganlarini faqat repodagi fayllardan o'qiydi.
- Matnlar `lang/uz`, `lang/ru`, `lang/en`. Kod izohlari o'zbekcha. Pul `Money` helperi bilan.
- Har o'zgarish tranzaksiyada, `lockForUpdate`, `AuditLogger` va holat jurnali bilan. Holat faqat `OrderStateMachine` orqali o'zgaradi.
- Har fazada testlar (`tests/Feature/...`). Mavjud testlar yashil qolishi shart.
- Xodimlar (admin/moderator/operator) va mijoz Telegram kirishi ajratilgan qoidasi buzilmasin.
- Test rejimi va unga o'xshash "kuchli" imkoniyatlar productionda o'chiq bo'lsin (config bayrog'i, default false).
- Sessiya oxirida: nima o'zgardi, qaysi fayllar, qanday qo'lda tekshiriladi (3-5 qadam).

---

## 2. QARORLAR VA VARIANTLAR (tavsiya birinchi)

### 2.1 Test rejimi (admin istalgan odam/rol nomidan sinash)

- **A (tavsiya): "Kim sifatida" almashtirish (impersonation) + QA paneli.** Admin panelda `QA markazi` sahifasi: odam tanlanadi, "Mijoz sifatida" / "Kuryer sifatida" tugmasi, brauzerda Mini App sahifasi ochiladi, tepada qizil "TEST REJIM: Ali Kuryer sifatida" lentasi va "Chiqish". Telegram kerak emas.
- B: Faqat `local` muhitda `/qa/login/{user}` havolasi. Sodda, lekin productionda ishlamaydi va ko'rsatish (presentatsiya) uchun noqulay.
- C: Faqat haqiqiy Telegram (hozirgi holat). Ikkinchi akkaunt va tunnel kerak, sekin.
- Qo'shimcha: **buyurtma boshqaruv paneli**: admin buyurtmani tanlab, istalgan keyingi holatga (assigned, on\_the\_way, arrived, delivered, failed...) o'tkazadi; har tugma haqiqiy servisni (`CourierOrderService`, `OrderStateMachine`) chaqiradi, shuning uchun jurnal, ledger, bot xabarlari ham ishlaydi. Bot xabarlari test rejimda haqiqiy Telegramga ketmasdan "xabarlar jurnali"ga yoziladi va QA panelda ko'rinadi.

### 2.2 Apartments (nuqta/filial) modeli

Tushuncha: Apartment = alohida ishlaydigan nuqta (nomi, ID, lokatsiyasi, mahsulotlari, kuryerlari, adminlari, moderatorlari, mijozlari).

- **A (tavsiya): bitta `apartments` jadvali + bog'lamlar.** `orders.apartment_id` (majburiy), `couriers.apartment_id`, xodimlar uchun pivot `apartment_user` (bir xodim bir necha nuqtada), mahsulot uchun pivot `apartment_product` (nuqtadagi qoldiq va ixtiyoriy narx), mijoz uchun `users.apartment_id` (asosiy nuqta, buyurtma bergan joyidan avtomatik). Hozirgi hamma ma'lumot "Asosiy apartment" ga ko'chiriladi.
- B: Faqat orders va couriers ga `apartment_id`, mahsulot hamma nuqtada umumiy. Tez, lekin qoldiq nuqta bo'yicha yuritilmaydi.
- C: Multi-tenant (alohida baza). Hozirgi hajmga ortiqcha.
- Ruxsat qoidasi: admin hamma nuqtani ko'radi; moderator/operator faqat biriktirilgan nuqtalarni (global scope + policy); kuryer faqat o'z nuqtasining ochiq buyurtmalarini; mijoz o'z nuqtasining mahsulotlarini.
- Mijoz nuqtani qanday topadi: yetkazish pin/lokatsiyasi eng yaqin apartment (radius/zona) bo'yicha; topilmasa qo'lda tanlaydi. Zona usuli: avval radius (km), keyin ixtiyoriy poligon.

### 2.3 API

- **A (tavsiya): `/api/v1` + Laravel Sanctum tokenlari, JSON Resource klasslari, bir xil xato formati, OpenAPI hujjat (Scribe yoki Scramble).** Controllerlar yupqa: mavjud servislarni chaqiradi, mantiq ikki marta yozilmaydi.
- B: Passport (OAuth2). Faqat uchinchi tomonlarga ochiq API kerak bo'lsa.
- Kirish usullari: Telegram initData -> token, email kod -> token, parol (xodim) -> token. Frontend dasturchi faqat token bilan ishlaydi.

### 2.4 Jonli holat (kassa/operatsiya paneli)

- **A (tavsiya): Laravel Reverb (websocket) + Echo.** Hodisalar: `OrderPlaced`, `OrderStatusChanged`, `CourierShiftChanged`, `PaymentCollected`. Filament sahifasi kanalga ulanadi, 10 soniyalik poll zaxira bo'lib qoladi.
- B: Hozirgi `wire:poll` ni 3-5 soniyaga tushirish. Nol infratuzilma, lekin haqiqiy jonli emas.
- C: SSE. Reverb dan soddaroq, lekin Filament bilan ulash qo'lda.

### 2.5 Servislarga ajratish

- **A (tavsiya hozir): modulli monolit.** Kod domen papkalariga bo'linadi (Orders, Couriers, Catalog, Apartments, Telegram, Accounting), modullar bir-birining ichki klasslarini emas, interfeys/eventlarni ishlatadi; Sail da alohida konteynerlar: web, queue worker, bot worker, Reverb.
- B: Bot (Telegram) alohida servis, asosiy ilova bilan API orqali gaplashadi. Faqat F5 (API) tugagach mantiqli.
- C: To'liq mikroservislar. Hozir tavsiya etilmaydi: 21k qator va bitta jamoa uchun murakkablik foydadan ko'p. Ajratish mezonlari F7 da yoziladi (alohida masshtab, alohida jamoa, alohida deploy ehtiyoji).

---

## 3. FAZALAR (har biri alohida sessiya; ichidagi T-lar ham alohida yuborilishi mumkin)

Tartib: **F0 -> F1 -> F2 -> F3 -> F4 -> F5 -> F6 -> F7**. F2 (jonli) va F3 (apartments) F1 dan keyin parallel bo'la oladi. F5 (API) F3 dan keyin. Minimal presentatsiya uchun F0 + F1 yetarli.

### FAZA 0: Presentatsiya uchun loyiha xaritasi (kodsiz, 1 sessiya)

Maqsad: bir oy ichida yig'ilgan imkoniyatlarni ro'yxatga olish va demo ssenariy yozish.

- T0.1 Imkoniyatlar jadvali: har bo'lim uchun qayerda (sayt / bot / Mini App / admin panel), kim (rol), nima qiladi, qanday ochiladi (URL yoki tugma). Kod o'qiladi, `docs/FEATURES.md` yoziladi.
- T0.2 Rollar matritsasi (admin, moderator, operator, partner, kuryer, mijoz): nimani ko'radi va qila oladi. `docs/permissions.md` bilan solishtiriladi.
- T0.3 Demo ssenariy (10-12 daqiqa): mijoz buyurtma beradi -> kassa ko'radi -> tayyorlanadi -> kuryer oladi -> yetkazadi -> pul tasdiqlanadi; har qadamda qaysi ekran va qaysi tugma.
- T0.4 Ma'lum kamchiliklar ro'yxati ("hali yo'q": apartments, API, jonli), roadmap slayd matni. Qabul: yangi odam `docs/FEATURES.md` dan 15 daqiqada loyihani tushunadi.

### FAZA 1: Test rejimi (QA markazi)

Maqsad: admin hisobidan turib istalgan odamni istalgan roli bilan sinash, buyurtma holatini qo'lda o'zgartirish, hammasi sodda. Kirish fayllari: `EnsureCourier`, `EnsureTelegramUser`, `TelegramAuthService`, `CourierOrderService`, `OrderStateMachine`, `CourierSeeder`, `Filament/Pages/Cashier.php`, `TelegramNotifier`, `CourierOrderNotifier`, `routes/courier.php`, `routes/tma.php`.

- T1.1 Konfig: `config/qa.php`, `QA_MODE=false` default; faqat admin; `app()->isProduction()` da qo'shimcha himoya (alohida `QA_ALLOW_PRODUCTION` bo'lmasa o'chiq).
- T1.2 `QaImpersonation` servisi: sessiyada `qa.as_user_id` va `qa.as_role` (customer|courier). `EnsureTelegramUser` va `EnsureCourier` shu sessiya bo'lsa `telegram_id` talab qilmaydi va `request->user()` ni almashtiradi. Boshqa adminni almashtirib bo'lmaydi. Har kirish/chiqish audit logga.
- T1.3 Ko'rinadigan lenta: Mini App layoutlarida (`tma`, `courier`) qizil "TEST REJIM: X sifatida (rol)" va "Chiqish" tugmasi.
- T1.4 `QA markazi` Filament sahifasi: odamlar ro'yxati (qidiruv), har odam yonida "Mijoz sifatida", "Kuryer sifatida" (agar kuryer bo'lsa), "Kuryer qilish" (tez), ochilganda yangi oynada Mini App.
- T1.5 Buyurtma boshqaruv paneli: buyurtma tanlanadi -> hozirgi holat, ruxsat etilgan keyingi holatlar tugmalari (kuryer qadamlari kuryer nomidan servis orqali, kassa qadamlari xodim nomidan); "Kuryer biriktirish", "Pul olindi", "Yetkazilmadi" ham. Faqat `OrderStateMachine` ruxsat bergan o'tishlar.
- T1.6 Bot xabarlari jurnali: `QA_FAKE_TELEGRAM=true` bo'lsa `BotApi` haqiqiy so'rov yubormaydi, xabar `qa_outbox` jadvaliga yoziladi va QA panelda "kimga, nima" ko'rinadi.
- T1.7 Qoida tuzatish: kuryer o'z buyurtmasini ola olmaydi (`CourierOrderService::take`), xato matni uch tilda.
- T1.8 `QaScenarioSeeder` + "Demo qayta o'rnatish" tugmasi (faqat local/test): har holatdagi buyurtmalar, kuryerlar, mijozlar. `CourierSeeder` dan foydalanadi.
- T1.9 Botdan kuryer ilovasiga kirish tugmasi bor-yo'qligini tekshirish; yo'q bo'lsa kuryerga "Kuryer menyusi" (WebApp tugma) qo'shish.
- T1.10 Testlar: impersonation faqat admin va faqat yoqilganda; productionda yopiq; holat o'tishlari; fake outbox. Qabul: admin brauzerda 3 ta oynada (mijoz, kuryer, kassa) bitta buyurtmani boshidan oxirigacha o'tkaza oladi; Telegram shart emas.

### FAZA 2: Jonli operatsiya paneli

Maqsad: kassadagi odam (admin/moderator/operator) holatni real vaqtda ko'radi.

- T2.1 Reverb o'rnatish (Sail konteyner, `.env`, Echo), `BROADCAST_CONNECTION=reverb`.
- T2.2 Hodisalar: `OrderPlaced`, `OrderStatusChanged`, `CourierShiftChanged`, `PaymentCollected` (`ShouldBroadcast`, kanallar rolga qarab avtorizatsiya, F3 dan keyin apartment bo'yicha kanal `apartment.{id}.orders`).
- T2.3 Kassa terminali va buyurtmalar ro'yxati hodisalarga ulanadi (yangi buyurtma belgisi/tovush saqlanadi), poll zaxira.
- T2.4 Operatsiya taxtasi (kanban): ustunlar pending, preparing, ready, assigned, on\_the\_way, arrived; kartada kuryer, vaqt, kechikish belgisi.
- T2.5 Kuryerlar xaritasi/ro'yxati: kim smenada, qaysi buyurtmada, oxirgi lokatsiya (`couriers.last_lat/last_lng` bor).
- T2.6 Mijoz buyurtma sahifasi (sayt va Mini App) ham jonli yangilanadi. Qabul: kuryer tugma bosgach kassada 1-2 soniyada o'zgaradi, sahifani yangilash shart emas.

### FAZA 3: Apartments poydevori

Maqsad: ma'lumot modeli va admin boshqaruvi. Hozirgi ma'lumot buzilmaydi.

- T3.1 Migratsiyalar: `apartments` (id, name, slug, address, lat, lng, radius\_km, is\_active, timezone, phone), `apartment_user`, `apartment_product`, `orders.apartment_id`, `couriers.apartment_id`, `users.apartment_id`; mavjud ma'lumotni "Asosiy apartment" ga ko'chiruvchi data-migratsiya.
- T3.2 Modellar, aloqalar (`Apartment hasMany orders/couriers`, belongsToMany staff/products) va factory.
- T3.3 `ApartmentContext` servisi (joriy nuqta: xodim uchun tanlangan, mijoz uchun avtomatik) va global scope (admin hamma, boshqalar o'z nuqtalari).
- T3.4 Filament `ApartmentResource`: nom, ID, lokatsiya (xarita pin), radius, xodim/kuryer/mahsulot biriktirish (relation manager), faollik.
- T3.5 `ApartmentPolicy` va `docs/permissions.md` yangilanishi.
- T3.6 Testlar: eski ma'lumot Asosiy apartmentga o'tadi, scope to'g'ri ishlaydi. Qabul: admin ikkinchi apartment yaratib unga xodim, kuryer, mahsulot bog'laydi; boshqa nuqta xodimi uni ko'rmaydi.

### FAZA 4: Apartments mavjud modullarda

- T4.1 Buyurtma yaratishda apartment aniqlash (`OrderService::place`): yetkazish pini -> eng yaqin faol apartment; topilmasa xato yoki tanlash.
- T4.2 Mahsulot va ombor nuqta bo'yicha: katalog, savat, qoldiq `apartment_product` dan; mahsulot nuqtada yo'q bo'lsa ko'rinmaydi yoki "mavjud emas".
- T4.3 Kuryer: "Ochiq" ro'yxati faqat o'z apartmentidan; biriktirish ro'yxati ham shunday.
- T4.4 Kassa, buyurtmalar, hisobotlar, ledger apartment bo'yicha filtr (admin uchun "hammasi" tanlovi).
- T4.5 Mijoz UI: sayt, Mini App, bot: joriy nuqta ko'rinadi va almashtiriladi.
- T4.6 Bot xabarlari, ETA va smena nuqta vaqt zonasi bilan.
- T4.7 QA markazi va seeder apartmentga moslanadi (F1 bilan bog'liq). Qabul: ikki apartmentda parallel ish: buyurtmalar, kuryerlar, qoldiq va hisobot aralashmaydi.

### FAZA 5: API v1 (frontend dasturchi uchun tayyor)

Maqsad: hamma narsa API orqali; sayt/Mini App keyinroq shu API ga o'tkazilishi mumkin.

- T5.1 Poydevor: Sanctum, `routes/api.php` (`/api/v1`), versiyalash, yagona javob/xato formati, sahifalash, rate limit, `ApiResource` bazasi, OpenAPI hujjat (Scribe/Scramble), `/api/v1/health`.
- T5.2 Auth: Telegram initData -> token, email kod -> token, xodim paroli -> token, `me`, chiqish; tokenga rol va apartment ruxsatlari (abilities).
- T5.3 Katalog va mijoz: kategoriyalar, brendlar, mahsulotlar (filtr, qidiruv), savat, sevimlilar, checkout (apartment aniqlash bilan), buyurtmalar, tahrir (`OrderEditor`), profil, manzillar.
- T5.4 Kuryer API: smena, ochiq/menda/tugatilgan, olish, qadamlar, pul olindi, yetkazilmadi, tovar yo'q, hisob, lokatsiya yuborish.
- T5.5 Xodim API: kassa (ro'yxat, tasdiqlash), buyurtma 360, biriktirish, kuryerlar, hisobotlar, moderatsiya.
- T5.6 Apartments API va admin CRUD (kategoriya, mahsulot, brend, foydalanuvchi).
- T5.7 Jonli kanallar hujjati (Reverb auth endpoint, kanal nomlari, hodisa payloadlari).
- T5.8 Shartnoma testlari (har endpoint uchun JSON tuzilmasi), Postman/Insomnia to'plami eksporti. Qabul: frontend dasturchi faqat `docs/api` va token bilan butun jarayonni (buyurtma -> kuryer -> kassa) bajaradi; controllerlarda biznes mantiq yo'q.

### FAZA 6: Modulli monolit va jarayonlarni ajratish

- T6.1 Bog'lanish auditi (kodni o'qish): qaysi klasslar bir-birini to'g'ridan-to'g'ri ishlatadi, qaysi servislar bot/Filament/controllerga bog'liq. Natija `docs/ARCHITECTURE.md` va ko'chirish rejasi.
- T6.2 Domen papkalari (Orders, Couriers, Catalog, Apartments, Accounting, Telegram, Support) bo'yicha ko'chirish: bir sessiyada bir modul, namespace va testlar yangilanadi, hech qanday xatti-harakat o'zgarmaydi.
- T6.3 Modul chegaralari: modullar orasida faqat Contract (interfeys) va Event; `arch` testlari (Pest arch yoki PHPUnit qoidalari) ichki klasslarga kirishni taqiqlaydi.
- T6.4 Sail: alohida konteynerlar (web, queue worker, scheduler, Reverb, bot worker), navbat ustuvorligi (`notifications`, `default`), `compose.yaml` va README.
- T6.5 Bot ajratish tayyorgarligi: Telegram qatlami faqat servislar/API orqali ishlaydi (to'g'ridan-to'g'ri Eloquent yo'q) - keyin alohida servis bo'la oladi. Qabul: barcha testlar yashil, modullar ro'yxati va chegaralari hujjatda, "bot alohida servis" qarori uchun mezonlar yozilgan.

### FAZA 7: Frontend topshirish to'plami va yakun

- T7.1 Dizayn tokenlari (rang, shrift, oraliq) hujjati va hozirgi blade/Tailwind bilan moslik jadvali.
- T7.2 CORS, token saqlash tavsiyalari, namunaviy frontend integratsiya (bitta sahifa: buyurtmalar ro'yxati) va `docs/FRONTEND.md`.
- T7.3 CI (testlar, Pint) va deploy ro'yxati (Render/server): konteynerlar, env o'zgaruvchilari, webhook.
- T7.4 Presentatsiya yangilanishi: F0 hujjatlarini yangi imkoniyatlar bilan to'ldirish.

---

## 4. HOZIRNING O'ZIDA QO'LDA SINASH (F1 tayyor bo'lguncha)

1. `./vendor/bin/sail up -d`, `sail artisan migrate`, `sail artisan db:seed --class=CourierSeeder`.
2. Admin panelga kiring. Kuryerlar bo'limida "Taklif havolasi" yoki "Telefon bo'yicha qo'shish" bilan o'zingizni (yoki ikkinchi Telegram akkauntni) kuryer qiling. Tunnel (ngrok/cloudflared) va botning webhooki ishlab turishi kerak (`fix-webhook.sh`).
3. Mijoz sifatida botda buyurtma bering. Admin/Kassa terminalida buyurtmani Ready holatiga olib boring.
4. Kuryer sifatida `/courier` ni Telegram ichida oching: Smena boshlash -> Ochiq -> Olish -> Yo'ldaman -> Yetib keldim -> Topshirdim.
5. Kassa terminalida pul summasini tasdiqlang.
6. Avtomatik tekshiruv: `sail artisan test --filter=Courier`.

---

## 5. OCHIQ SAVOLLAR (boshlang'ich qiymat bilan)

1. "Apartment" aynan nima: filial/do'kon nuqtasi (taxmin shu), yoki yashash binosi? Boshlang'ich: filial nuqta.
2. Mahsulot narxi nuqtalar bo'yicha farq qiladimi? Boshlang'ich: yo'q, faqat qoldiq farq qiladi.
3. Mijoz bir necha apartmentdan buyurtma bera oladimi? Boshlang'ich: savat bitta apartment bo'yicha.
4. Xodim bir necha apartmentda ishlaydimi? Boshlang'ich: ha (pivot).
5. Kuryer bitta apartmentga biriktirilganmi? Boshlang'ich: ha.
6. Test rejimi productionda umuman kerakmi? Boshlang'ich: yo'q, faqat local va staging.
7. Valyuta: `config/courier.php` da default `$`, TZ da so'm. Qaysi biri bilan ko'rsatiladi? (F1 dan oldin hal qilish yaxshi.)

---

## 6. v2.1 YANGILANISH (2026-12-02): QABUL QILINGAN QARORLAR

Muallif javoblari va yangi talablar. Bu bo'lim yuqoridagi 2.x variantlaridan ustun turadi.

| Mavzu | Qaror |
| --- | --- |
| Tovar yetmasa | Hamma tovari bor eng yaqin punktdan, bitta buyurtma, bitta kuryer. Hech bir punktda hammasi bo'lmasa: mijozga qaysi tovar yo'qligi ko'rsatiladi va savatni tuzatish taklif qilinadi |
| Punkt tanlash | Mijoz katalogda punktni o'zi tanlaydi (faqat shu punkt tovarlari) yoki "Avtomatik": tizim savatdagi hamma tovari bor eng yaqin punktni topadi |
| Masofa va vaqt | OSRM (bepul, yo'l bo'yicha), zaxira: to'g'ri chiziq (Haversine) va o'rtacha tezlik. Har punktning o'z noyob lokatsiyasi (lat/lng) majburiy |
| Kuryer joyi | Mijoz "Kuryer qayerda?" bosganda oxirgi joy olinadi. Kuryer ilovasi ochiq va faol buyurtma bor paytda har \~30 soniyada joyini yuboradi. Har yangilanishda kuryer-mijoz masofa va vaqt qayta hisoblanadi |
| Valyuta | Butun loyiha so'mga o'tadi, summalar butun son, demo ma'lumot so'mda qayta seed qilinadi. Eski "valyuta" ochiq savoli yopildi |
| Botdagi rollar | Bitta bot. Kuryer default holatda kuryer menyusi va kuryer Mini Appini ko'radi. Profilda "Mijoz" tanlasa oddiy mijoz Mini Appi ochiladi. Kuryer buyruqlari ham ishlaydi |
| Qarz va ish haqi | Kuryer buyurtmani qabul qilishi bilan buyurtma summasi uning zimmasiga (kassada qarz) avtomatik yoziladi. Ish haqi faqat buyurtma olib kelinib yopilgandan keyin hisoblanadi |
| Jonli yangilanish | Faqat kassir emas: kuryer ham (tovar tayyor bo'lishi bilan xabar), mijoz ham o'z ekranida real vaqtda ko'radi |

### Yangilangan tartib

Ishlash tartibi 3 guruhga bo'lingan (muallif tasdiqlagan, 2026-12-02). Har guruh oldingisi tugagach boshlanadi.

| Guruh | Fazalar (shu tartibda) | Natija |
| --- | --- | --- |
| 1. Presentatsiyagacha | S (so'm) -> F1 (test rejimi) -> B (bot rollari) -> U (kassa va kuryer UX) -> F0 (imkoniyatlar xaritasi va demo ssenariy) | Istalgan rol bilan butun jarayonni ko'rsatish mumkin |
| 2. To'liq mahsulot | M (qarz va ish haqi) -> F3 (apartments poydevori) -> G (geo: eng yaqin punkt, masofa, vaqt) + F4 (apartments modullarda) -> F2 (jonli yangilanish) -> L (kuryer kuzatuvi) | Siz tasvirlagan to'liq tizim |
| 3. Sayqal va kelajak | D (dashboard) -> R (tayyor javoblar, istalgan paytda 10 daqiqa) -> F5 (API) -> F6 (modulli monolit) -> F7 (frontend to'plami) | Chiroyli dashboard, frontend dasturchiga tayyor API |

Eslatma: F0 guruh 1 oxirida, chunki demo ssenariy F1 (QA markazi) va U (yangi kassa va kuryer ekranlari) tayyor bo'lgach yoziladi. Topshirish yozuvlari tayyor fazalar: S (10-bo'lim), F1 (11), B va F0 (12).

---

## 7. YANGI FAZALAR (har biri alohida sessiya)

Umumiy qoidalar (1-bo'lim) har sessiyaga qo'shiladi. T1.9 (botdan kuryer ilovasiga kirish) FAZA B ga ko'chdi.

### FAZA S: So'mga o'tish (birinchi qilinadi, hamma narsaga ta'sir qiladi)

Hozir `Money` santimda (x100) ishlaydi, `config/courier.php` da `$` prefiks, hamma joyda 2 xonali kasr.

- TS.1 Audit (faqat o'qish): narx/summa ishlatiladigan hamma joy: `Money`, `number_format`, blade, bot matnlari (`lang/*`), Filament ustunlari, `OrderTotals`, yetkazish haqi qoidalari, `courier_transactions`, seederlar, testlar. Natija: ro'yxat va xavf baholari.
- TS.2 Saqlash varianti: **A (tavsiya) butun son (`unsignedBigInteger`, so'm)**, `Money` santim o'rniga butun so'm bilan ishlaydi. B: `decimal(14,2)` qoladi, faqat ko'rinish so'm, kasr doim .00 (tez, lekin keraksiz murakkablik qoladi).
- TS.3 Migratsiya va `Money` qayta yozish; yagona formatlash `1 250 000 so'm` (bo'sh joy ajratgich, `lang` orqali suffiks).
- TS.4 Hamma ko'rinish: sayt, Mini App, kuryer ilovasi, bot, Filament, hisobotlar.
- TS.5 Konfiguratsiya so'mda: yetkazish haqi, bepul yetkazish chegarasi (masalan 200 000), minimal buyurtma, kuryer `delivery_rate` (masalan 8 000). Demo mahsulot va buyurtmalar so'mda qayta seed.
- TS.6 Testlarni moslash, `sail artisan test` yashil. Qabul: hech qayerda `$` yoki kasr qolmagan; 15 000 so'm kabi summalar hamma ekranda bir xil.

### FAZA B: Botda rollar va kuryer kirishi (bitta bot)

Sabab: botda `/courier` yo'q, kuryer o'z ilovasiga kira olmaydi (sinab tasdiqlangan).

- TB.1 Rejim: `users.bot_mode` (`customer` | `courier`). Kuryer bo'lgan foydalanuvchi uchun default `courier`, boshqalar uchun `customer`.
- TB.2 Botda kuryer menyusi (`/start` va `/menu`): yuqorida **"Kuryer ilovasi"** (WebApp tugma, `/courier`), keyin Smena, Mening buyurtmalarim, Hisobim, "Mijoz rejimiga o'tish". Mijoz rejimida oddiy menyu va "Kuryer rejimiga o'tish" (faqat kuryerlarga ko'rinadi).
- TB.3 Buyruqlar: `/courier` (kuryer ilovasini ochadi, kuryer bo'lmasa muloyim rad), `/customer`, `/mode`. `setMyCommands` har chat uchun rolga qarab, Telegram menyu tugmasi (`setChatMenuButton`) rejimga qarab Mini App URL ga yo'naltiradi (kuryerda `/courier`, mijozda `/tma`).
- TB.4 Profil bo'limida (bot, Mini App, sayt) "Rejim: Mijoz / Kuryer" tanlovi.
- TB.5 Kuryer rejimida mijoz buyurtma bera olishi saqlanadi (`/catalog`, `/cart` ishlaydi), lekin kuryer o'z buyurtmasini ola olmaydi (T1.7).
- TB.6 Uch tilli matnlar, testlar (`tests/Feature/TelegramBot`). Qabul: kuryer `/start` bosganda kuryer menyusini ko'radi, `/courier` ilovani ochadi, profilda mijozga o'tsa oddiy do'kon ochiladi.

### FAZA U: Kassa va kuryer ilovasi tushunarli qilish (UX)

Sabab: mijoz tomoni sodda va tayyor, kassa va kuryer tushunarsiz.

- TU.1 UX audit (o'qish + skrinshotlar): Kassa terminali, kuryer ilovasi, buyurtma kartalari. Muallifdan 4-6 skrinshot so'raladi. Natija: 1 sahifa "muammolar va variantlar", muallif tanlaydi.
- TU.2 **Kassa: "Nima qilish kerak" navbati.** Katta bo'limlar: Yangi (tasdiqlash), Tayyorlanmoqda, Kuryer kerak, Yo'lda, Pul kutilmoqda. Har kartada bitta asosiy tugma (rangli), qolgan amallar "..." menyusida. Buxgalteriya (qarz, smena qabuli) alohida tabga.
- TU.3 **Kuryer ilovasi: bitta joriy buyurtma.** Tepada joriy buyurtma kartasi (manzil, telefon, summa, masofa/vaqt), pastda bitta katta qadam tugmasi va keyingi qadam nomi, qo'ng'iroq va xarita tugmalari; ro'yxatlar ikkinchi darajali. Tugmalar kamida 48px, bir qo'l bilan.
- TU.4 Holat so'zlari va ranglar yagona (Filament, Mini App, bot bir xil nom va rang), bo'sh holatlarda tushuntirish ("Hozircha ochiq buyurtma yo'q").
- TU.5 Birinchi kirish ko'rsatmasi (3 qadamli qisqa yo'riqnoma) kuryer va kassir uchun. Qabul: yangi kassir 5 daqiqada, yangi kuryer 2 daqiqada yordamsiz buyurtmani boshidan oxirigacha o'tkazadi.

### FAZA M: Kuryer qarzi va ish haqi qoidasi

Hozir: `collect` yozuvi kassir tasdig'idan keyin, `earning` alohida. Yangi qoida (muallif): qabul qilganda qarz, yopilgandan keyin ish haqi.

- TM.1 Qoida jadvali (kodni o'qib yoziladi): hodisa -> ledger yozuvi. Qabul qilindi (`assigned`, naqd to'lovda) -> zimmaga `custody` (+`cash_due`); oldindan to'langanda 0. Kuryer olib tashlandi, bekor, yetkazilmadi va tovar qaytdi -> zimma yopiladi (`custody_release`). Kassirga topshirdi (`handover`) -> qarz kamayadi. Buyurtma yopildi (kassir tasdiqladi, `completed`) -> `earning` (yetkazish haqi) va bonus/jarima.
- TM.2 `CourierLedger` va `CourierBalances` ni shunga moslash, idempotentlik (bir buyurtmada bir marta), eski yozuvlar uchun migratsiya yo'li.
- TM.3 Kassa va kuryer hisobi ekranlari: "Zimmada: X", "Topshirishi kerak: Y", "Ish haqi (yopilgan): Z", "Kutilmoqda (yopilmagan): W".
- TM.4 Smena hisobi: smena oxirida zimma, topshirilgan, farq.
- TM.5 Testlar: qabul, olib tashlash, bekor, yetkazilmadi, to'liq aylana. Qabul: kuryer buyurtmani olishi bilan kassada uning qarzi ko'payadi, ish haqi faqat yopilgach tushadi, qiymatlar bir xil bo'lib turadi.

### FAZA G: Geo: punkt lokatsiyasi, eng yaqin punkt, masofa va vaqt (F3 dan keyin, F4 ning T4.1 va T4.2 o'rnini bosadi)

- TG.1 `RoutingService` interfeysi: `OsrmDriver` (config `ROUTING_DRIVER`, `OSRM_URL`, timeout 2 soniya, natija keshi 10 daqiqa), `HaversineDriver` zaxira (o'rtacha tezlik config: moto/mashina/velo). Natija: `distance_m`, `duration_s`, `source` (osrm/estimate).
- TG.2 `apartments.lat/lng` majburiy va noyob (bir joyda ikki punkt yo'q), admin xaritadan pin qo'yadi.
- TG.3 `ApartmentResolver::forCart(location, items)`: faol punktlar, savatdagi hamma tovar qoldig'i yetadiganlar, avval Haversine bilan top-3, keyin OSRM bilan eng yaqini, `radius_km` dan tashqarisi chiqarilmaydi. Natija: punkt, masofa, ETA. Hech bir punktda hammasi bo'lmasa `no_apartment_has_all` va yo'q tovarlar ro'yxati.
- TG.4 Katalog filtri: "Punkt: Avtomatik | \<nomi>". Tanlangan punktda faqat shu punkt tovarlari (`apartment_product`) va qoldig'i; Avtomatik rejimda mijoz lokatsiyasi bo'yicha eng yaqin punkt tovarlari ko'rinadi, savat bo'yicha tekshiruv checkoutda.
- TG.5 Checkout: "Eng yaqin punkt: X, \~2.4 km, \~25 daqiqa" ko'rsatiladi. `orders.apartment_id`, `orders.route_distance_m`, `orders.route_duration_s` saqlanadi.
- TG.6 ETA (`EtaService`) yangilanadi: tayyorlash vaqti + punkt->mijoz yo'l vaqti (kuryer olingandan keyin kuryer->mijoz).
- TG.7 Mijoz lokatsiyasi yo'q bo'lsa (pin shart emas): manzildan geokodlash, baribir yo'q bo'lsa qo'lda punkt tanlash.
- TG.8 Testlar (soxta routing drayveri bilan): eng yaqin tanlash, tovar yetmasa keyingisi, hammasi yo'q holat. Qabul: Chilonzordagi mijoz Yunusobod punktidan emas, o'z tumanidagi tovari bor punktdan xizmat oladi, masofa va vaqt ko'rinadi.

### FAZA L: Kuryer kuzatuvi (F2 va G dan keyin)

- TL.1 Kuryer ilovasi: faol buyurtma bo'lsa va ilova ochiq bo'lsa `watchPosition`, har \~30 soniyada `POST /courier/location` (`CourierLocationService` bor: tekshirib moslanadi), ruxsat so'rash matni va rad etilsa tushuntirish.
- TL.2 Mijoz buyurtma sahifasi (sayt, Mini App, bot): **"Kuryer qayerda?"** tugmasi. Bosilganda kuryerning oxirgi joyi olinadi, yoshi ko'rsatiladi (masalan "1 daqiqa oldin"), 2 daqiqadan eski bo'lsa "yangilanmoqda" va kuryer ilovasiga yangilash buyrug'i (keyingi yuborishda tezlashadi).
- TL.3 Har yangilanishda `RoutingService` bilan kuryer->mijoz masofa va vaqt qayta hisoblanadi, mijozdagi "\~12 daqiqa, 3.1 km" yangilanadi (sahifa 30 soniyada yoki Reverb orqali).
- TL.4 Xarita: Leaflet + OpenStreetMap (bepul): kuryer, mijoz manzili, punkt. Bot uchun: Telegram `sendLocation` va matn.
- TL.5 Maxfiylik: joy faqat `assigned..arrived` oralig'ida va faqat shu buyurtma egasiga ko'rinadi; yetkazilgach o'chadi, joylar tarixi 7 kundan keyin tozalanadi.
- TL.6 Kassa/operator panelida ham kuryer joyi (F2 T2.5 bilan birga). Qabul: mijoz tugmani bosganda 1-2 soniyada kuryerning joyi va yangilangan vaqt chiqadi.

### FAZA D: Dashboard (chiroyli va tushunarli)

Hozir `ShopStats`, `AdminOverview`, `ModeratorOverview`, `OperatorOverview` vidjetlari bor, lekin birorta diagramma yo'q.

- TD.1 Dizayn tamoyillari: 4 ta asosiy raqam (bugungi sotuv, buyurtmalar, o'rtacha chek, faol kuryerlar) o'tgan davr bilan solishtirib; ularning ostida kunlik sotuv diagrammasi; bir ekranda 6-8 blokdan ko'p emas; hamma summa so'mda.
- TD.2 **Kunlik sotuv chizig'i (30 kun)**, davr filtri (7/30/90 kun), o'tgan davr bilan solishtirish, apartment filtri.
- TD.3 Buyurtma holatlari bo'yicha ustun diagramma, soatlar bo'yicha yuklama, eng ko'p sotilgan 5 tovar, kuryerlar samaradorligi (yetkazish soni, o'rtacha vaqt).
- TD.4 Rolga qarab: admin (hammasi), moderator (moderatsiya + sotuv), operator (buyurtmalar, kutayotganlar). Hamma raqam tezkor (kesh 60 soniya).
- TD.5 Filament mavzusi: yagona ranglar, bo'shliqlar, yumaloq kartalar, qorong'i rejim tekshiruvi. Qabul: admin dashboardni ochganda 10 soniyada "bugun qancha sotildi va ish yaxshimi" savoliga javob oladi.

### FAZA R: Tayyor javoblar (support)

`CannedReply` modelida faqat `title` va `body` bor (til yo'q). - TR.1 Seeder: quyidagi 12 ta javob (o'zbek, qavs ichida o'zgaruvchi o'rni qo'lda to'ldiriladi). - TR.2 Variant: **A (tavsiya) til maydoni qo'shish** (`locale`: uz/ru/en), operator mijoz tiliga mos javobni ko'radi; B: faqat o'zbekcha.

1. Salomlashish: Assalomu alaykum! Magaziine yordam xizmati. Sizga qanday yordam bera olaman?
2. Buyurtma qabul qilindi: Buyurtmangiz qabul qilindi. Tez orada tayyorlashni boshlaymiz.
3. Tayyorlanmoqda: Buyurtmangiz hozir tayyorlanmoqda. Tayyor bo'lishi bilan kuryerga topshiramiz.
4. Kuryer yo'lda: Kuryer buyurtmangiz bilan yo'lga chiqdi. Taxminan 20-30 daqiqada yetib boradi.
5. Kechikish uchun uzr: Kechikish uchun uzr so'raymiz. Buyurtmangiz holatini hozir tekshiryapmiz, qisqa vaqtda xabar beramiz.
6. Tovar yo'q: Afsuski, buyurtmangizdagi bir tovar hozir omborda yo'q. O'rniga o'xshash tovar taklif qilsak maylimi yoki shu tovarsiz davom ettiramizmi?
7. Manzilni aniqlashtirish: Kuryer manzilni topishi uchun iltimos, uy, kirish, qavat va mo'ljalni yozib yuboring.
8. To'lov usullari: To'lovni naqd pul yoki karta orqali kuryerga topshirishda amalga oshirish mumkin.
9. Yetkazish narxi va vaqti: Yetkazish narxi va vaqti manzilingizga bog'liq. Buyurtma rasmiylashtirishda aniq summa va vaqt ko'rsatiladi.
10. Almashtirish va qaytarish: Tovar sifatiga e'tiroz bo'lsa, buyurtma raqami va rasmini yuboring, 24 soat ichida hal qilamiz.
11. Ish vaqti: Yordam xizmati har kuni 09:00 dan 21:00 gacha ishlaydi. Yozishmalaringizga ish vaqtida javob beramiz.
12. Yakun: Murojaatingiz uchun rahmat! Boshqa savollar bo'lsa, yozishdan tortinmang.

---

## 8. TAVSIYALAR (odatda bunday loyihalarda bo'ladi)

Bularni kodda to'liq tekshirmadim, shuning uchun har birini fazaga olishdan oldin "bor-yo'q" tekshiriladi. Ustuvorlik: **Kerak** (ishga tushirishdan oldin), **Foydali**, **Keyin**.

| Funksiya | Nega kerak | Ustuvorlik |
| --- | --- | --- |
| Onlayn to'lov (Payme, Click, Uzum) | Naqd pulga bog'liqlik va kuryer qarzi kamayadi, `payment_status` bunga tayyor | Kerak |
| Telefon tasdiqlash (SMS yoki Telegram kontakt) va +998 format tekshiruvi | Soxta buyurtmalarning oldi olinadi | Kerak |
| Minimal buyurtma summasi va yetkazish haqi masofaga qarab | G fazasidagi masofadan foydalanadi, punkt bo'yicha sozlanadi | Kerak |
| Punktning ish vaqti va "hozir yopiq" holati | Tunda buyurtma tushib qolmasin | Kerak |
| Avto-tayinlash (eng yaqin bo'sh kuryerga) | Kassir qo'lda biriktirishdan qutuladi, FAZA 8 da nomi bor | Foydali |
| Kuryer va xizmat bahosi (yulduz) | Sifat nazorati, `courier_ratings` TZ da rejalashtirilgan | Foydali |
| Kuponlar va promokodlar | Marketing | Foydali |
| Qaytarish va pulni qaytarish (refund) oqimi | Muammoli buyurtmalar uchun yagona yo'l | Foydali |
| Kechikish signali (ETA dan o'tib ketdi) | Kassir va mijozga avtomatik ogohlantirish | Foydali |
| Kam qolgan tovar ogohlantirishi (punkt bo'yicha) | Ombor tugab qolmasin | Foydali |
| Xatolar monitoringi (Sentry) va navbat/worker nazorati | Productionda nima buzilganini ko'rish | Kerak |
| Zaxira nusxa (baza) va tiklash tekshiruvi | Ma'lumot yo'qolmasin | Kerak |
| Excel eksport: buyurtmalar, kassa, kuryer hisoboti | Buxgalteriya (F7 T7.5 da rejalashtirilgan) | Foydali |
| Rol bo'yicha audit logni ko'rish sahifasi | Kim nimani o'zgartirgani | Foydali |
| Ma'lumotni o'chirish/eksport (mijoz so'rovi bo'yicha) | Maxfiylik | Keyin |
| Do'kon va kuryer uchun PWA yoki native ilova | Mini App cheklovlari (fon rejimda joy yubormaydi) | Keyin |

**Eslatma (muhim cheklov):** Telegram Mini App yopilgach brauzer joylashuvni yubormaydi. Shuning uchun L fazasida kuryer ilovasi ochiq turgandagina \~30 soniyada yangilanadi. Doimiy fon kuzatuvi kerak bo'lsa, Telegram "Live Location" yoki native ilova kerak ("Keyin" qatorida).

---

## 9. YANGI OCHIQ SAVOLLAR (boshlang'ich qiymat bilan)

1. Ish haqi qachon hisoblanadi: kassir pulni tasdiqlaganda (`completed`) yoki kuryer topshirganda (`delivered`)? Boshlang'ich: `completed`.
2. Oldindan to'langan (karta) buyurtmada kuryer zimmasiga pul yozilmaydi (`cash_due` = 0), lekin ish haqi baribir yopilgach hisoblanadi. To'g'rimi? Boshlang'ich: ha.
3. Kuryer joyini kuzatish: mijozga faqat `assigned..arrived` oralig'ida ko'rinsin. Operator/kassir hamma vaqt ko'radimi? Boshlang'ich: ha, smenada bo'lganda.
4. Bir punktning kuryeri boshqa punktning ochiq buyurtmasini ola oladimi? Boshlang'ich: yo'q.
5. Tovarlari yetarli hech bir punkt topilmasa, mijozga "bo'lib yuborish" keyingi bosqichda taklif qilinadi. Hozir kerakmi? Boshlang'ich: yo'q.
6. Eng yaqin punkt maksimal masofasi (`radius_km`)? Boshlang'ich: 15 km.
7. OSRM: ochiq jamoat serveri (sinov uchun) yoki o'z serveringiz (production)? Boshlang'ich: sinovda jamoat serveri, productionda o'z serveri yoki ETA ni Haversine bilan ishlatish.
8. Kassa va kuryer ilovasidagi "tushunarsiz" joylarni aniq bilish uchun 4-6 skrinshot yuborsangiz (FAZA U, TU.1), taklif aniqroq bo'ladi.

---

## 10. FAZA S TOPSHIRISH YOZUVI (kod auditi tayyor, keyingi sessiya shundan boshlaydi)

Audit 2026-12-02 da kodni o'qib bajarildi (TS.1 tugagan). Yangi sessiya qayta audit qilmasin, shu ro'yxatdan ishlasin.

### 10.1 Muhim tavsiya: ikki bosqich (TS.2 ni o'zgartirish)

Siz "butun son, qayta seed" ni tanlagansiz. Lekin saqlashni darrov butun songa o'tkazish `Money::` (80 ta chaqiruv, 15 fayl) va testlardagi \~250 ta kasrli son (41 test fayli) bilan birga sinadi. Vaqt kam bo'lgani uchun **tavsiya: ikki bosqich.**

- **S1 (tez, xavfsiz):** bazada `decimal(12,2)` qoladi, qiymatlar so'mda butun (masalan `15000.00`), hisob-kitob (`Money` santim) o'zgarmaydi. Ko'rinish va konfiguratsiya, bot/lang, JS, seed so'mga o'tadi. Ko'p testlar o'zgarmaydi. Mijoz hech qachon kasr ko'rmaydi.
- **S2 (keyin, ixtiyoriy):** ustunlarni `unsignedBigInteger` ga va `Money` ni butun so'mga o'tkazish. S1 yetarli: foydalanuvchi uchun natija bir xil. Qaror sizniki; bu yozuv S1 ni tavsiya qiladi.

### 10.2 Hisob qoidasi

Hamma hisoblangan narx (chegirma foizi, soliq, ETA bilan bog'liq narxlar) **butun so'mga yaxlitlanadi** (`Money::roundSom()`). Chegirma `ProductVariant` da hisoblanadi (`app/Models/ProductVariant.php`, 55-qator atrofida `number_format($price, 2, '.', '')`): shu yerda yaxlitlash qo'shiladi.

### 10.3 Yagona nuqta (birinchi qilinadigan ish, T-S.1)

- `app/Support/Money.php`: hozir faqat `cents()` va `format()` (2 xonali kasr). Qo'shiladi: `display($amount)` -> "1 250 000 so'm" (bo'sh joy ajratgich, kasr yo'q, suffiks `lang` dan: uz `so'm`, ru `сум`, en `UZS`), `roundSom()`.
- `app/Support/CourierText.php::money()` hozir `$` prefiks + 2 kasr: `Money::display` ga yo'naltiriladi.
- `config/courier.php`: `currency_prefix` `$` -> bo'sh, `currency_suffix` -> `  so'm ` (yoki lang orqali). `config/shop.php`: izoh "USD", `free_delivery_from` 35 -> 200000, yetkazish haqlari express 3.99 -> 25000, evening 1.99 -> 15000, morning 0 -> 0 (qiymatlar taxminiy, tasdiqlang).

### 10.4 O'zgaradigan fayllar (audit natijasi)

**PHP, servis va ko'rinish:**

- `Money::` ishlatadigan 15 fayl: `Http/Controllers/CheckoutController.php`, `Http/Controllers/Tma/CheckoutController.php`, `Services/CartService.php`, `CashierService.php`, `CourierBalances.php`, `CourierLedger.php`, `CourierReport.php`, `CourierService.php`, `CourierShiftService.php`, `OrderEditor.php`, `OrderService.php`, `ShiftSettlement.php`, `Services/Telegram/Bot/CheckoutFlow.php`, `WishlistService.php`, `Support/OrderTotals.php` (S1 da mantiq o'zgarmaydi; faqat chiqish).
- Qattiq `$` va `number_format(...,2)`: `Http/Controllers/ProfileController.php:29`, `Filament/Partner/Widgets/PartnerStats.php:20`, `Filament/Widgets/AdminOverview.php:24`, `Filament/Widgets/ShopStats.php:28`, `Services/Telegram/Bot/OrderScreen.php:71`, `Services/Telegram/Bot/CheckoutFlow.php:229`, `Models/ProductVariant.php:55`.

**Blade (50 ta `${{` yoki `'$'.`, 20 fayl):** `partials/wishlist-drawer`, `cart-drawer`, `order-item-add`, `product-purchase`; `components/recommend-card`, `pack-option`, `profile-order`, `product-card`; `tma/checkout`, `product`, `catalog`, `favorites`, `card`, `order-item-add`, `order`, `orders`, `cart`; `pages/checkout`, `order`, `cart`, `profile`. Qo'shimcha: `tma/checkout.blade.php:44`, `tma/order.blade.php:30`, `pages/checkout.blade.php:72,140`, `pages/order.blade.php:61` da `'FREE'` va `'$'.$fee`; `tma/catalog.blade.php:23` da "Free delivery from $...".

**JavaScript (qattiq `'$' + toFixed(2)`):** `public/js/core.js:7` (`fm.money`), `cart-drawer.js:63-66`, `wishlist-drawer.js:57`, `pages/checkout.js:9`, `pages/product.js:9`, `pages/tma.js:165`. Reja: bitta `fm.money` (layoutdan `window.FM_CURRENCY` beriladi), qolganlari shuni chaqiradi; tekshirish kerak: `tma` layoutda `core.js` yuklanadimi.

**Matnlar (`lang/uz|ru|en`):** `bot.php` (taxminan 90-94, 123, 161, 237-qatorlar: `$:amount`, `:rate USD`), `notify.php` (4 va 14-qatorlar `$:total`). Grep `\$:` va `USD` butun `lang/` bo'yicha (audit natijasi qisqartirilgan, kuryer fayllari ham bo'lishi mumkin). Reja: `$` ni olib tashlash, chaqiruvchi tomondan `Money::display(...)` ni berish.

**Baza (S2 uchun, S1 da tegilmaydi):** `decimal(12,2)`: `orders` (`total_price`, `subtotal`, `tax`, `delivery_fee`, `cash_due`, `collected_amount`), `order_items.price`, `product_variants.price`, `couriers.delivery_rate`, `courier_shifts` (`cash_collected`, `cash_handed`, `difference`), `courier_transactions.amount`. Miqdor (`quantity`, `stock`) `decimal(12,3)` bo'lib qoladi.

**Seed va factory:** `DatabaseSeeder.php` (\~94-qator, narxlar `5.99`, `10.90`, `29.00` ...) -> so'mda (masalan 15 000-120 000), `PartnerSeeder.php:62` (`6.50`), `CourierSeeder.php` (`delivery_rate` 2.50, 3.00 ..., buyurtma `11.99`, `10.00`), `ProductVariantFactory.php` (`randomFloat(2, 1, 50)` -> butun 5 000-150 000), `CourierFactory.php` (`0.00`).

**Testlar:** 41 fayl, \~250 ta kasrli literal. Ko'proq ta'sir: `CheckoutTest`, `CartTest`, `CourierMoneyPagesTest`, `CourierReportTest`, `CashierConfirmTest`, `CourierLedgerTest`, `TelegramShopTest`, `TelegramBot/ShopFlowTest`, `TelegramMiniAppTest`. S1 da faqat matn tekshiradigan (`$12.50` kabi) testlar o'zgaradi.

### 10.5 Sessiyadagi tartib (har biri alohida `.sh` yoki cat bloki)

1. T-S.1 `Money::display`/`roundSom` + `CourierText::money` + config (10.3).
2. T-S.2 Blade: `${{ number_format(X, 2) }}` -> `{{ \App\Support\Money::display(X) }}`; `FREE` so'zi `lang` dan.
3. T-S.3 JS: bitta `fm.money`, qolgan 5 faylni unga ulash.
4. T-S.4 `lang` va bot ekranlari (`OrderScreen`, `CheckoutFlow`, `CartScreen`, notify).
5. T-S.5 Filament vidjetlari va `ProfileController`.
6. T-S.6 Seed/factory so'mda, `ProductVariant` yaxlitlash.
7. T-S.7 Testlarni moslash, oxirida foydalanuvchi `sail artisan test` ni yurgizadi. Har bosqichda `.sh` o'zgargan fayllar zaxirasini `storage/app/script-backups/<vaqt>` ga oladi.

### 10.6 Qabul mezoni

`grep -rn -F '${{' resources` va `grep -rn "'\$'" app resources public/js` natijasi bo'sh; hamma joyda summa `15 000 so'm` ko'rinishida; kasr yo'q; `sail artisan test` yashil.

### 10.7 Sessiyani boshlash matni (nusxa oling)

```
Loyiha: magaziine (Laravel 13, Filament 5, Sail). Vazifa: TZ v2, FAZA S (so'mga o'tish), S1 bosqichi. Audit tayyor: TZ ning 10-bo'limi (10.1-10.6). Qayta audit qilma, shu ro'yxat bo'yicha ishla. Qoidalar: kod faqat cat <<'EOF' yoki idempotent .sh (zaxira storage/app/script-backups/<vaqt>), sandboxda install/test yurgizilmaydi, matnlar uz/ru/en, izohlar o'zbekcha. Bir vaqtda bitta T-S qadamini ber, men yurgizib keyingisini so'rayman. Boshla: T-S.1.
```

---

## 11. FAZA 1 (TEST REJIMI) TOPSHIRISH YOZUVI

Kod 2026-12-02 da o'qildi. Yangi sessiya quyidagi topilmalarga tayanadi va qayta audit qilmaydi. T1.9 (botdan kuryer kirishi) FAZA B ga ko'chgan, bu yerda yo'q.

### 11.1 Topilmalar

**Kirish va sessiya**

- `app/Http/Middleware/EnsureTelegramUser.php` va `EnsureCourier.php`: ikkalasi `$request->user()?->telegram_id === null` bo'lsa `tma.login` ga yo'naltiradi. `EnsureCourier` qo'shimcha `$user->courier()->first()` ni oladi, `status = active` talab qiladi va `request->attributes('courier')` ni qo'yadi.
- `TelegramAuthService::userFor()` xodimni Telegram orqali kiritmaydi (faqat `customer` roli). `login()` ichida `WebSignIn::login` mehmon savati va sevimlilarni qo'shib yuboradi: **impersonation uchun uni ishlatmang**, oddiy `Auth::login($user)` + `session()->regenerate()` yetadi (`qa.*` kalitlari saqlanadi).
- `public/js/pages/tma.js` (27-31) `tg-user-id` meta va Telegramdagi foydalanuvchi mos kelmasa `tma.login` ga yo'naltiradi. Oddiy brauzerda `tg.initDataUnsafe.user` yo'q, shuning uchun bu tekshiruv ishlamaydi. **QA oynasi faqat oddiy brauzerda ochiladi, Telegram ichida emas.**
- Admin va impersonation qilingan foydalanuvchi **bitta cookie-sessiyani** bo'lishadi: bir brauzerda ikkinchisiga o'tilsa admin chiqib ketadi. Shuning uchun: (1) "QA dan chiqish" tugmasi sessiyadagi `qa.impersonator_id` orqali adminni parolsiz qaytaradi; (2) bir vaqtda bir necha oyna kerak bo'lsa, QA markazi **bir martalik havola** (`/qa/enter/{token}`, 5 daqiqa, keshda) beradi: uni inkognito oyna yoki boshqa brauzer profilida ochasiz. (Oldingi "3 ta oyna" qabul mezoni shunday tushuniladi.)
- Kuryer ilovasi va mijoz Mini Appida hozir **avtoyangilanish yo'q** (`setInterval` topilmadi): QA da qo'lda yangilash kerak, jonli yangilanish FAZA 2 da.

**Telegram chiqishi**

- Hamma botdan chiqadigan xabar `app/Services/Telegram/BotApi.php::call()` orqali o'tadi (`TelegramNotifier`, `CourierOrderNotifier`, bot webhook javoblari). Fake rejim faqat shu yerda: config bayrog'i yoqilgan bo'lsa HTTP chaqirilmaydi, `['ok' => true, 'result' => ['message_id' => ...]]` qaytadi va yozuv `qa_outbox` ga tushadi (`chat_id`, `method`, `text`, `markup`, `created_at`).
- Xabar yuboruvchilar `telegram_id` va `telegram_notifications` bo'lmagan foydalanuvchiga yubormaydi, shuning uchun outbox to'lishi uchun demo foydalanuvchilarga soxta `telegram_id` (masalan 9000000001 dan) beriladi.
- **Xavfsizlik qoidasi:** QA yoqilgan muhitda `QA_FAKE_TELEGRAM` majburiy `true` (default shunday), aks holda haqiqiy mijozni test qilganda unga haqiqiy xabar ketadi. Impersonation faqat `customer` roli (kuryer ham shu) uchun; admin/moderator/operator/partner hisoblariga kirib bo'lmaydi.

**Holat va amallar (tayyor servislar, qayta yozmang)**

- `OrderStateMachine::transition(Order $order, OrderStatus $to, ?User $actor, ?string $actorType, ?string $note, bool $force)`: `allowed($from)` ruxsat etilgan keyingi holatlar, `$force = true` xodimga ketma-ketlikni o'tkazib yuborish imkonini beradi, lekin `completed`/`cancelled` dan chiqish va `delivered` dan `cancelled` ga o'tish taqiqlangan. QA buyurtma konsoli shu ro'yxatni tugma qiladi, "o'tkazib yuborish" alohida belgi bilan.
- Kuryer qadamlari: `CourierOrderService::take / advance / collect / fail / markUnavailable / clearUnavailable (Courier $courier, int $orderId, ...)`. Ular smena, pauza va 3 ta limitni tekshiradi: QA konsolida avval `CourierShiftService::start($courier)` chaqiriladi ("Kuryerni smenaga qo'yish" tugmasi).
- Biriktirish: `OrderAssignmentService::assign($order, $courier, $actor, $reason)` (faqat xodim aktor), `unassign(...)`.
- Pul tasdig'i: `app/Services/CashierService.php` va `Filament/Pages/Concerns/ConfirmsCashierPayment.php`.
- Audit: `AuditLogger::record($action, $subject, $old, $new, $actor)`; aktor bo'sh bo'lsa `auth()->user()`. Impersonation paytida haqiqiy admin ko'rinishi uchun `new_values` ga `_via_admin` qo'shiladi (`session('qa.impersonator_id')`), `config/audit.php` dagi maskalash qoidasi saqlanadi.

**Filament**

- Panel `admin` (`/admin`). Sahifalar `discoverPages` bilan avtomatik topiladi, lekin menyu qo'lda: `AdminPanelProvider` `->navigation(AdminNavigation::build(...))` ishlatadi. **Yangi sahifa menyuda ko'rinishi uchun `app/Filament/AdminNavigation.php` ga qo'shiladi** (avval shu faylni o'qing).
- Kassa ruxsati: `Staff::isModerator()` (admin va moderator). QA sahifalari faqat `Staff::isAdmin()`.

**Kuryerning o'z buyurtmasini olishi:** `CourierOrderService::take()` da tekshiruv yo'q. Qo'shiladi: `$order->user_id === $locked->user_id` bo'lsa `throwError('own_order')`; matn `lang/{uz,ru,en}/courier.php` dagi `error` bo'limiga (`own_order`). Xuddi shu qoida `OrderAssignmentService::assign` ga ham.

**Testlarga namuna:** `tests/Feature/CourierAppAccessTest.php`, `CourierOrderStepTest.php`, `CourierSeederTest.php`, `TelegramMiniAppTest.php`, `CourierAssignmentTest.php`.

### 11.2 Yaratiladigan va o'zgaradigan fayllar

| Fayl | Nima |
| --- | --- |
| `config/qa.php` | `enabled` (`QA_MODE`, default false), `fake_telegram` (default true), `allow_production` (default false), `link_ttl` (300) |
| `app/Support/Qa.php` | `enabled()`, `active(Request)`, `impersonator()` yordamchilari |
| `app/Services/QaImpersonation.php` | `start(admin, target, role)`, `stop()`, `issueLink(target, role)`, `consume(token)`; audit va rol cheklovlari |
| `routes/qa.php` | `GET qa/enter/{token}`, `POST qa/stop`; `routes/web.php` oxirida `require`; faqat `Qa::enabled()` bo'lsa |
| `EnsureTelegramUser`, `EnsureCourier` | `Qa::active($request)` bo'lsa `telegram_id` talab qilinmaydi |
| `resources/views/qa/banner.blade.php` | qizil lenta: "TEST REJIM: X sifatida (rol)" va "Chiqish"; `tma/layout` va `courier/layout` ga `@include` (`<main class="page">` dan keyin) |
| `app/Filament/Pages/QaCenter.php` (+ view) | odamlar ro'yxati, qidiruv, "Mijoz sifatida" / "Kuryer sifatida" / havolani nusxalash |
| `app/Filament/Pages/QaOrderConsole.php` (+ view) | buyurtma tanlash, holat tugmalari, kuryer amallari, biriktirish, pul olindi |
| `database/migrations/..._create_qa_outbox_table.php`, `app/Models/QaMessage.php` | fake xabarlar jurnali |
| `BotApi::call()` | fake rejim (yuqorida) |
| `database/seeders/QaScenarioSeeder.php` | `CourierSeeder` ustiga: har holatdagi buyurtmalar, soxta `telegram_id`, "Demo qayta o'rnatish" (faqat local/test) |
| `CourierOrderService::take`, `OrderAssignmentService::assign`, `lang/*/courier.php` | `own_order` qoidasi |
| `app/Filament/AdminNavigation.php` | yangi sahifalar menyusi |

### 11.3 Sessiyalarga bo'lish (har biri alohida)

1. **Sessiya A (asos):** `config/qa.php`, `Qa`, `QaImpersonation`, `routes/qa.php`, ikkita middleware o'zgarishi, banner, audit `_via_admin`. Qabul: admin tinker yoki vaqtinchalik havola bilan mijoz Mini Appini brauzerda ochadi va chiqadi.
2. **Sessiya B:** `QaCenter` sahifasi va menyu, havola nusxalash.
3. **Sessiya C:** `QaOrderConsole`.
4. **Sessiya D:** `qa_outbox` + `BotApi` fake va outbox ko'rinishi.
5. **Sessiya E:** `own_order` qoidasi + `QaScenarioSeeder`.
6. **Sessiya F:** testlar: faqat admin; production va `QA_MODE=false` da yopiq (404); xodimga kirib bo'lmaydi; `_via_admin` audit; fake rejimda HTTP chaqirilmaydi; o'tishlar `OrderStateMachine` bo'yicha.

### 11.4 Qo'lda tekshirish (qabul)

1. `.env`: `QA_MODE=true`, `QA_FAKE_TELEGRAM=true`; `sail artisan db:seed --class=QaScenarioSeeder`.
2. Admin panel -> QA markazi -> "Test Mijoz" yonidagi havolani nusxalab, inkognito oynada oching: mijoz Mini Appi (tepada qizil lenta).
3. Mijoz sifatida buyurtma bering.
4. QA buyurtma konsolida Ready gacha olib boring, "Ali Kuryer" ni smenaga qo'ying.
5. Boshqa inkognito/profilda kuryer havolasini oching: Olish -> Yo'ldaman -> Yetib keldim -> Topshirdim.
6. Kassa terminalida pulni tasdiqlang; QA markazidagi xabarlar jurnalida mijoz va kuryerga ketgan matnlar ko'rinadi.

### 11.5 Sessiyani boshlash matni (nusxa oling)

```
Loyiha: magaziine (Laravel 13, Filament 5, Sail). Vazifa: TZ v2, FAZA 1 (test rejimi), Sessiya <A|B|C|D|E|F>. Audit tayyor: TZ ning 11-bo'limi (11.1-11.4). Qayta audit qilma, shu yozuv bo'yicha ishla. Kerakli fayllarni o'qib, faqat o'zgaradigan joylarni yoz. Qoidalar: kod faqat cat <<'EOF' yoki idempotent .sh (zaxira storage/app/script-backups/<vaqt>), sandboxda install/test yurgizilmaydi, matnlar uz/ru/en, izohlar o'zbekcha, QA hamma joyda config bayrog'i ortida va productionda yopiq. Bitta sessiya = bitta bo'lak.
```

---

## 12. FAZA B (BOTDA ROLLAR) VA FAZA F0 TOPSHIRISH YOZUVLARI

Kod 2026-12-02 da o'qildi. Yangi sessiya qayta audit qilmaydi.

### 12.1 Nega `/courier` ishlamadi (sabab aniq)

`app/Services/Telegram/Bot/BotKernel.php::command()` faqat `start`, `menu`, `staff`, `search`, `website`, `cancel` va `self::MENU` (catalog, search, cart, favorites, orders, support, profile, settings) ni taniydi. `courier` yo'q, shuning uchun `default => $this->menu->help($c)` ishladi va yordam matni chiqdi.

### 12.2 Topilmalar

- **Menyu:** `MenuScreen::start()` salomdan keyin inline tugmalar yuboradi; xodim qatori `$c->staff` bo'yicha qo'shiladi (`staff_menu.open`, callback `st`). Kuryer uchun shunga o'xshash qator va `BotContext::mainKeyboard()` (hozir 8 ta qat'iy tugma) rolga qarab o'zgaradi.
- **Matn tugmalari:** `BotKernel::message()` pastdagi menyu bosilganini `isTranslation($text, 'menu.'.$key)` bilan taniydi (uch tilda). Kuryer tugmalari uchun ham xuddi shunday ro'yxat kerak (`bot.menu.*` kalitlari).
- **Mini App manzillari (xato tuzoq):** `TelegramUrls::app($path)` manzilni `/tma` ostida quradi (`webapp_url` yoki `site().'/tma'`). Kuryer ilovasi esa **`/courier`**, `/tma` ostida emas. Shuning uchun yangi `TelegramUrls::courierApp($path = '')` = `site().'/courier'.($path ? '/'.$path : '')` kerak, `appRow()` ga ham `courier` varianti.
- **Telegram tugma talabi:** `web_app` tugmasi faqat HTTPS manzilda ishlaydi (`TelegramUrls::isPublic`). Lokalda ngrok yoki cloudflared kerak.
- **Buyruqlar ro'yxati:** `app/Console/Commands/TelegramBotCommand.php` (91-95-qatorlar) `bot.commands.*` dan **global** `setMyCommands` qiladi (uz/ru/en). Kuryer buyruqlari uchun **chatga xos** `setMyCommands` (scope `chat`) kerak.
- **Menyu tugmasi (pastdagi "Shop"):** `TelegramSetup` (`telegram:setup`) hamma chat uchun global `setChatMenuButton` qiladi, `menu_button_text` = `Shop`. Kuryer rejimida shu tugma kuryer ilovasiga olib borishi uchun **chatga xos** `setChatMenuButton` (`chat_id` bilan) chaqiriladi.
- **Kuryer Telegram jonli joylashuvi allaqachon bor:** `BotKernel::liveLocation()` va `CourierLocationService::receive()` smenadagi kuryerning jonli joylashuvini (`edited_message`) oladi, `couriers.last_lat/last_lng/location_at` ga yozadi va mijozlarga xabar beradi (`bot.courier_location` matni). **L fazasiga tuzatish:** Mini App `watchPosition` qo'shimcha usul bo'ladi, asosiy emas; ikkalasi ham `CourierLocationService` ga yozadi.
- **Kuryer qo'shilganda:** `CourierJoinScreen` (taklif) va `CourierService::add` (telefon bo'yicha) kuryer yaratadi, lekin botda menyu o'zgarmaydi. Shu ikki joyga "menyuni yangilash" ulanadi; bloklanganda/olib tashlanganda mijoz menyusiga qaytariladi.
- **Rejim saqlanadigan joy yo'q:** `users` da `bot_mode` ustuni yo'q (yangi migratsiya). Kuryer faol kuryer bo'lmay qolsa saqlangan `courier` qiymati e'tiborga olinmaydi.
- **Profil/sozlamalar:** bot `AccountScreen::settings()` (142-170) da tugmalar qatori bor: shu yerga "Rejim" tugmasi (faqat kuryerga) qo'shiladi. Mini App: `resources/views/tma/profile.blade.php` + `Tma/ProfileController`; kuryer ilovasi: `resources/views/courier/account.blade.php`.

### 12.3 Dizayn (qaror)

- `BotMode` yordamchisi: `for(User)` = saqlangan qiymat to'g'ri bo'lsa o'sha; bo'sh bo'lsa faol kuryer uchun `courier`, boshqalar uchun `customer`.
- **Kuryer rejimi menyusi (pastdagi klaviatura):** 1-qator: "Kuryer ilovasi" (`web_app` klaviatura tugmasi, `/courier`); 2-qator: "Smena", "Buyurtmalarim"; 3-qator: "Hisobim", "Mijoz rejimiga o'tish". **Variant A (tavsiya, tez):** "Smena" va "Buyurtmalarim" ham kuryer ilovasining tegishli sahifasini ochadi (`/courier`, `/courier/mine`), botda faqat "Smena" holati matn bilan va inline tugmalar (Boshlash, Pauza, Davom, Tugatish) `CourierShiftService` orqali. **Variant B:** hamma amal botning o'zida (uzun ish, tavsiya etilmaydi: Mini App allaqachon bor).
- **Mijoz rejimi:** hozirgi menyu o'zgarmaydi, faqat kuryerga qo'shimcha qator: "Kuryer rejimiga o'tish". Kuryer mijoz rejimida ham katalog, savat, buyurtma beradi.
- **Buyruqlar:** `/courier` (kuryer rejimiga o'tkazadi va ilovani ochadi; kuryer bo'lmasa muloyim rad: "Siz kuryer emassiz"), `/customer`, `/mode` (joriy rejim va almashtirish tugmasi). Kuryer bo'lmaganlarda `/courier` buyruqlar ro'yxatida ko'rinmaydi.
- **Default:** kuryer `/start` bosganda kuryer rejimi menyusi chiqadi. Yangi kuryer (taklif qabul qilingach) avtomatik kuryer rejimiga o'tadi.
- **Chatga xos sinxronizatsiya:** `BotChatSync::apply(User)`: `setMyCommands` (scope chat) va `setChatMenuButton` (`chat_id`, rejimga qarab URL: kuryerda `courierApp()`, mijozda `app()`), `BotApi` orqali (QA fake rejimi ham shunga ulanadi). Chaqirish joylari: `/start`, `/menu`, rejim almashganda, kuryer qo'shilganda/bloklanganda/olib tashlanganda.
- **Mini Appdan almashtirish:** `POST /courier/mode` (kuryer ilovasi) va `POST /tma/mode` (mijoz ilovasi): `bot_mode` ni yangilaydi, `BotChatSync` ni chaqiradi va qarshi ilovaga yo'naltiradi. `courier/account.blade.php` da "Mijoz rejimi", `tma/profile.blade.php` da (faqat kuryerga) "Kuryer rejimi" tugmasi.

### 12.4 Fayllar

| Fayl | Nima |
| --- | --- |
| `database/migrations/..._add_bot_mode_to_users_table.php` | `users.bot_mode` string(16) nullable |
| `app/Support/BotMode.php` | `for(User)`, `set(User, mode)`, tekshiruvlar |
| `app/Services/Telegram/TelegramUrls.php` | `courierApp($path)` |
| `app/Services/Telegram/Bot/BotContext.php` | `mode()`, `mainKeyboard()` rolga qarab, `courierAppRow()` |
| `app/Services/Telegram/Bot/CourierScreen.php` (yangi) | kuryer menyusi, smena ekrani, rejim almashtirish |
| `app/Services/Telegram/Bot/BotKernel.php` | `command()` ga `courier`, `customer`, `mode`; `callback()` ga `cm` (rejim) va `cs` (smena amallari); `message()` da kuryer matn tugmalari; `CourierScreen` konstruktorga |
| `app/Services/Telegram/Bot/MenuScreen.php` | kuryerga rejimga mos salom va qator |
| `app/Services/Telegram/Bot/AccountScreen.php` | sozlamalarda "Rejim" tugmasi |
| `app/Services/Telegram/BotChatSync.php` (yangi) | chatga xos buyruqlar va menyu tugmasi |
| `app/Services/Telegram/Bot/CourierJoinScreen.php`, `app/Services/CourierService.php` | qo'shilganda/olib tashlanganda sinxronizatsiya |
| `app/Http/Controllers/Courier/ModeController.php`, `Tma/ModeController.php`, `routes/courier.php`, `routes/tma.php` | rejim endpointlari |
| `resources/views/courier/account.blade.php`, `resources/views/tma/profile.blade.php` | tugmalar |
| `lang/{uz,ru,en}/bot.php` | `menu.courier_app`, `menu.courier_shift`, `menu.courier_orders`, `menu.courier_account`, `menu.to_customer`, `menu.to_courier`, `commands.courier`, `commands.customer`, `commands.mode`, `courier.not_courier`, `courier.mode_courier`, `courier.mode_customer`, `help_courier` |
| `tests/Feature/TelegramBot/CourierModeTest.php` (yangi) | namuna: `WebhookTest.php`, `ShopFlowTest.php` (webhookka update yuborish) |

Tekshirib oling: `CourierOrderNotifier` (`orderAvailable`, `assigned`) xabarlarida kuryer ilovasiga `web_app` tugmasi bor-yo'qligi; yo'q bo'lsa qo'shing (`courierApp('open')`, `courierApp('orders/{id}')`).

### 12.5 Sessiyalarga bo'lish

1. **B1:** migratsiya, `BotMode`, `TelegramUrls::courierApp`, `BotContext` klaviaturasi, lang kalitlari.
2. **B2:** `CourierScreen`, `BotKernel` buyruq va callbacklari, `MenuScreen` va `AccountScreen` o'zgarishlari.
3. **B3:** `BotChatSync` va kuryer qo'shish/bloklash/olib tashlash ulanishi, `CourierOrderNotifier` tugmalari.
4. **B4:** Mini App rejim endpointlari va tugmalari.
5. **B5:** testlar: `/courier` kuryerda ilovani ochadi, kuryer bo'lmaganda rad; default rejim; rejim almashadi va saqlanadi; bloklangan kuryer mijoz menyusini oladi; xodim hisobi oldingidek rad etiladi.

### 12.6 Qo'lda tekshirish

1. Kuryer qilingan akkauntdan botga `/start`: kuryer menyusi va yuqorida "Kuryer ilovasi".
2. `/courier`: kuryer ilovasi ochiladi (Mini App, `/courier`).
3. "Mijoz rejimiga o'tish": menyu va pastdagi "Shop" tugmasi mijoz Mini Appiga o'tadi, katalogdan buyurtma beriladi.
4. Kuryer bo'lmagan akkauntdan `/courier`: "Siz kuryer emassiz".
5. Adminda kuryerni bloklang: bot menyusi mijozniki bo'lib qoladi.

### 12.7 Sessiyani boshlash matni (B)

```
Loyiha: magaziine (Laravel 13, Filament 5, Sail). Vazifa: TZ v2, FAZA B (botda rollar), Sessiya <B1|B2|B3|B4|B5>. Audit tayyor: TZ ning 12-bo'limi (12.1-12.6). Qayta audit qilma, kerakli fayllarni o'qib faqat o'zgaradigan joyni yoz. Qoidalar: kod faqat cat <<'EOF' yoki idempotent .sh (zaxira storage/app/script-backups/<vaqt>), sandboxda install/test yurgizilmaydi, matnlar uz/ru/en, izohlar o'zbekcha. Bitta sessiya = bitta bo'lak.
```

### 12.8 FAZA F0 (imkoniyatlar xaritasi) uchun qisqa yozuv

Kodsiz, hujjat yozish. O'qiladigan manbalar: `routes/*.php` (web, tma, courier, telegram, telegram\_bot, support, account, engagement, passwordless), `app/Filament/AdminNavigation.php` va `config/navigation.php`, `app/Filament/Resources`, `Pages`, `Widgets`, `app/Filament/Partner`, `app/Services/Telegram/Bot/*` (bot ekranlari), `resources/views/tma`, `resources/views/courier`, `docs/permissions.md` (eskirgan: faqat 1-faza va hamkor, kuryer/kassa yo'q), `docs/specs/courier-tz.md`, shu hujjatning 0-bo'limi. Natija: `docs/FEATURES.md` (bo'lim, qayerda: sayt/bot/Mini App/panel, kim, qanday ochiladi), `docs/ROLES.md` (rol matritsasi) va 12 daqiqalik demo ssenariy `docs/DEMO.md`. Ssenariy qadamlari F1 (QA markazi) tayyor bo'lgach to'ldiriladi, shuning uchun F0 ni F1 dan keyin qilish qulayroq.
