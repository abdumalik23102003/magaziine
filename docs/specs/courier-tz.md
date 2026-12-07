# MAGAZIINE: KURYER TIZIMI (TZ v1.0, 2026-12-01)

Repo: github.com/abdumalik23102003/magaziine (Laravel 13, Filament 5, PHP 8.4, Sail/MySQL).
Bu fayl boshqa sessiyalarga ham beriladi: har faza o'zini o'zi tushuntiradi, "UMUMIY QOIDALAR" har safar birga tashlanadi.

---------------------------------------------------------------------
## 0. QABUL QILINGAN QARORLAR
1. Kuryer = alohida `couriers` jadvali, `users` ga bog'langan. User roli `customer` bo'lib qoladi, shuning uchun kuryer ham mijoz bo'la oladi.
2. Biriktirish aralash: kassir qo'lda biriktiradi YOKI smenadagi kuryer "ochiq buyurtmalar" ro'yxatidan o'zi oladi (birinchi bosgan oladi, qulf bilan).
3. Kassa hisobi to'liq: har buyurtma bo'yicha yig'ilgan summa, kassir tasdig'i, smena yopish, qarz/farq, kuryer daromadi (yetkazish haqi, bonus, jarima), to'lovlar (payout), hisobotlar.
4. Mijoz buyurtmasini kuryer olguncha o'zi tahrirlaydi (`pending..assigned`). `on_the_way` dan keyin faqat support/admin.
5. Mavjud 405 ta test yashil qolishi shart (statuslar o'zgarsa, testlar moslanadi).

## 1. UMUMIY QOIDALAR (har faza boshiga qo'shib yuboring)
- Valyuta: so'm.
- Yakuniy qabul mezoni (har faza shunga mos bo'lsin): mijoz yordamsiz bir necha daqiqada buyurtma beradi; kuryer har qadamda bitta katta tugma bosadi; kassir bir ekrandan chiqmaydi.
- Stek: Laravel 13, Filament 5, PHP 8.4, Sail (`./vendor/bin/sail ...`), MySQL, mavjud servis/observer/policy uslubi.
- Kod faqat `cat <<'EOF' > fayl` yoki bitta `.sh` skript ko'rinishida; skript idempotent bo'lsin, o'zgartirilgan fayllarning zaxirasini `storage/app/script-backups/<vaqt>` ga olsin, oxirida qaysi test buyruqlarini ishga tushirishni yozsin.
- Qisqa vazifalar (T1, T2...) alohida-alohida yuboriladi, har biri mustaqil ishga tushadi.
- Matnlar uchta tilda: `lang/uz`, `lang/ru`, `lang/en` (bot va Mini App). Kod izohlari o'zbekcha.
- Pul `Money` helperi bilan, hisoblash markazda (servis), controller/blade ichida emas.
- Har o'zgarish tranzaksiyada, `lockForUpdate`, audit log (`AuditLogger`) va status logi bilan.
- Har fazada testlar yoziladi (`tests/Feature/Courier*`), oxirida `sail artisan test` to'liq yashil.
- Xodimlar (admin/moderator/operator) mijoz Telegram kirishidan ajratilgan qoladi (`telegram_id` qoidasi buzilmasin).

## 2. MA'LUMOTLAR MODELI

### 2.1 Buyurtma holatlari (OrderStatus kengayadi)
```
pending -> confirmed -> preparing -> ready -> assigned -> on_the_way -> arrived -> delivered -> completed
                  \-> cancelled (har qaysi bosqichdan, sabab bilan)      on_the_way/arrived -> failed (sabab bilan)
```
- `delivered` = kuryer topshirdi, `completed` = pul kassada tasdiqlandi (yoki oldindan to'langan).
- Eski qiymatlarni o'tkazish: `processing -> preparing`, `shipped -> on_the_way`.
- Mijoz tahriri: `pending..assigned`. Bekor qilish (mijoz): `pending..assigned`.
- Ruxsat etilgan o'tishlar `OrderStateMachine` servisida (bitta joy); noto'g'ri o'tish ValidationException.

### 2.2 Yangi jadvallar
- `couriers`: id, user_id (unique), phone, vehicle (yo'q/velo/moto/mashina), status (active/blocked), on_shift (bool), on_pause (bool), shift_started_at, delivery_rate (har yetkazish haqi), added_by (user), softDeletes.
- `courier_shifts`: id, courier_id, started_at, ended_at, orders_count, cash_collected, cash_handed, difference, closed_by.
- `courier_transactions` (kassa kitobi): id, courier_id, shift_id?, order_id?, type (`collect`, `handover`, `earning`, `bonus`, `penalty`, `payout`, `adjustment`), amount (ishorali), note, created_by, created_at. Balans/qarz shu jadvaldan hisoblanadi (yig'indi), alohida "balance" ustun saqlanmaydi.
- `order_status_logs`: id, order_id, from_status, to_status, actor_id?, actor_type (customer/courier/staff/system), note, created_at. Mijoz timeline va ETA shundan.
- `courier_invites`: id, token (hash), created_by, expires_at, used_by?, used_at.
- (keyingi) `courier_ratings`: order_id, courier_id, user_id, stars, comment.

### 2.3 `orders` ga qo'shiladigan ustunlar
courier_id?, assigned_at, eta_at, cash_due (olinadigan summa; naqd/kuryerga karta bo'lsa total_price, oldindan to'langan bo'lsa 0), payment_status (`unpaid`/`collected`/`confirmed`), collected_amount, collected_at, confirmed_by, confirmed_at, delivery_code (4 xonali, ixtiyoriy), failed_reason, courier_note.
`order_items` ga: `is_unavailable` (bool), `unavailable_reason`.

## 3. ROLLAR VA RUXSATLAR
| Amal | admin | moderator | operator | kuryer | mijoz |
|---|---|---|---|---|---|
| Kuryer qo'shish/bloklash | ha | ha | yo'q | yo'q | yo'q |
| Kassa oynasi, kassani tasdiqlash | ha | ha | yo'q | yo'q | yo'q |
| Order 360 da tahrirlash (support) | ha | ha | ha (pulni tasdiqlamaydi) | yo'q | o'zinikini, `pending..assigned` |
| Kuryer biriktirish/almashtirish | ha | ha | ha | o'zi olishi (ochiq ro'yxatdan) | yo'q |
| Smena, qadam tugmalari | yo'q | yo'q | yo'q | faqat o'z buyurtmasi | yo'q |
| Hisobot, payout | ha | ko'rish | yo'q | o'z hisobi | yo'q |
Har tahrirda sabab maydoni (pul va mahsulot o'zgarishlarida majburiy).

## 4. BOT VA MINI APP

### 4.1 Kuryer qo'shish (admin/moderator)
Tavsiya: **taklif havolasi**. Admin/moderator botda (yoki panelda) "Kuryer qo'shish" bosadi, bir martalik `t.me/<bot>?start=courier_<token>` havolasi (24 soat) chiqadi. Odam havolani bossa, o'z mijoz hisobi bilan kuryer bo'ladi (telefon so'raladi). Muqobil: mavjud mijozni telefon raqami bo'yicha topib qo'shish.
Xodimlar botda: panelda "Telegramni ulash" (bir martalik kod) orqali `staff_telegram_id` bog'lanadi; bot faqat shu id uchun "Xodim menyusi" ko'rsatadi (kuryer qo'shish/olib tashlash/ro'yxat, bugungi kassa). Mijoz `telegram_id` qoidalari o'zgarmaydi.

### 4.2 Kuryer Mini App (`/courier`, `EnsureCourier` middleware, initData bilan)
- Yuqorida smena tugmasi: Boshlash / Pauza / Tugatish (tugatishda smena hisobi: nechta buyurtma, yig'ilgan, topshirilishi kerak summa).
- Tablar: **Ochiq** (olish mumkin), **Menda**, **Tugatilgan**.
- Buyurtma kartasi: raqam (FM-00042), holat, mijoz ismi, telefon (bosib qo'ng'iroq), manzil + xarita havolasi (pin), kvartira/kirish/qavat, mahsulotlar ro'yxati, **mijozdan olinadigan summa**, to'lov usuli, izoh, tayinlangan/ETA vaqti.
- Qadam tugmalari (bitta katta tugma): Oldim -> Yo'ldaman -> Yetib keldim -> Topshirdim (+ "pul olindi: X" tasdig'i) | Yetkazilmadi (sabab tanlanadi).
- **"Tovar yo'q"** (har mahsulot yonida): mahsulotni "mavjud emas" deb belgilaydi, kassirga va mijozga xabar ketadi, jami summa kassir/mijoz tasdig'idan keyin qayta hisoblanadi. Kuryer narxni o'zi o'zgartirmaydi.
- Buyurtma o'zgarsa kartada "O'zgardi" belgisi va bot xabari.

### 4.3 Mijoz kuzatuvi (sayt, bot, Mini App bir xil `OrderTimeline` komponenti)
Holat qadamlari vaqtlari bilan, taxminiy yetib borish (`eta_at`), kuryer ismi va **telefoni**, ixtiyoriy jonli lokatsiya, holat o'zgarishida bot xabari. Tahrirlash tugmalari faqat ruxsat etilgan holatda ko'rinadi.

### 4.4 Mijoz tahriri
Mahsulot soni/qo'shish/o'chirish (ombor va jami avtomatik qayta hisoblanadi, yetkazish haqi qoidasi qayta tekshiriladi), manzil (pin bilan), oluvchi ismi/telefoni, izoh. Hammasi `OrderEditor` servisi orqali (sayt, bot, Mini App, admin bir joydan).

## 5. KASSA OYNASI (Filament sahifa, admin va moderator)
- Chap: yangi buyurtmalar ro'yxati (10 soniyada avtoyangilanish, yangi kelganda belgi/tovush). O'ng: **oxirgi buyurtmalar** sidebar.
- Karta: buyurtma raqami, **mahsulot ID lari** (mahsulot va variant), **holat indikatori** (rang), mijoz va telefon, kuryer, summa, to'lov holati, tugmalar: Kuryer biriktirish, **Kuryerdan olingan summani tasdiqlash** (kuryer "pul olindi" bosganidan keyin faol), Ko'rish.
- Qo'shimcha takliflar: filtrlar (holat, kuryer, sana, qidiruv raqam/telefon), "kassaga topshirmagan kuryerlar" paneli (qarz bilan), kanban ko'rinishi (keyingi qadam).
- Kartani bosish -> **Order 360** (to'liq tahrirlanadigan): buyurtma ma'lumoti, mijoz, kuryer, holat tarixi (timeline), narxlar, manzil (pin), mahsulotlar (CRUD), to'lov, o'zgarishlar tarixi. Support xodimi mijoz telefon qilganda hamma maydonni o'zgartira oladi; har o'zgarish sabab va audit bilan.

## 6. BUXGALTERIYA (to'liq)
- `collect`: kuryer pul oldi, kassir tasdiqlaganda `+`. `handover`: kuryer kassaga topshirdi, `-` (qarz kamayadi).
- `earning`: har yetkazishga `delivery_rate`; `bonus`, `penalty`, `adjustment` qo'lda (sabab majburiy); `payout`: kuryerga to'langan ish haqi.
- Smena yopilganda: yig'ilgan, topshirilgan, farq; farq != 0 bo'lsa belgilanadi va qarzga yoziladi.
- Hisobotlar: kunlik/haftalik kuryer bo'yicha (buyurtma soni, yig'ilgan, qarz, daromad), Excel eksport (keyingi faza).

## 7. FAZALAR (har biri alohida sessiyaga beriladi)

### FAZA 1: Ma'lumotlar va holatlar (poydevor)
Maqsad: yangi statuslar, status logi, holat mashinasi; hamma narsa mavjud testlar bilan ishlashda davom etadi.
- T1.1 `OrderStatus` kengaytirish + eski qiymatlarni o'tkazuvchi migratsiya (processing, shipped).
- T1.2 `order_status_logs` migratsiya + model + `OrderObserver` ga log yozish.
- T1.3 `OrderStateMachine` servisi (ruxsat etilgan o'tishlar, actor, sabab) va `Order::cancel()` ni unga ulash.
- T1.4 `orders` ga yangi ustunlar (courier_id, cash_due, payment_status, ...) + `order_items.is_unavailable`.
- T1.5 `lang` va `TelegramNotifier` matnlarini yangi statuslarga moslash; mavjud testlarni yangilash.
Qabul: `sail artisan test` yashil; admin Filament buyurtma sahifasi yangi statuslarni ko'rsatadi.

### FAZA 2: Kuryerlar va botda qo'shish
- T2.1 `couriers`, `courier_invites`, `courier_shifts` migratsiya va modellar; `User::courier()` aloqasi (mijozlik saqlanadi).
- T2.2 Filament `CourierResource` (admin/moderator): ro'yxat, bloklash, telefon, daromad stavkasi.
- T2.3 Taklif havolasi servisi + botda `start=courier_<token>` oqimi (telefon so'rash, kuryer yaratish).
- T2.4 `staff_telegram_id`: panelda "Telegramni ulash" kodi va bot orqali bog'lash.
- T2.5 Botda xodim menyusi: kuryer qo'shish (havola), ro'yxat, bloklash.
Qabul: kuryer ham mijoz sifatida buyurtma bera oladi; xodim hisobi mijoz botiga kirmaydi.

### FAZA 3: Buyurtma tahriri (OrderEditor)
- T3.1 `OrderEditor` servisi: mahsulot qo'shish/o'chirish/soni, jami va yetkazish haqini qayta hisoblash, ombor deltasi, lock, audit.
- T3.2 Manzil va oluvchi tahriri (pin bilan), `OrderPolicy` ruxsatlari holat bo'yicha.
- T3.3 Mijoz UI: sayt, Mini App, bot (tahrirlash tugmalari faqat `pending..assigned`).
- T3.4 Tahrir tarixi (audit) va kuryerga "buyurtma o'zgardi" xabari (agar biriktirilgan bo'lsa).
Qabul: ombor va jami to'g'ri; kuryer olgandan keyin mijoz tahrirlay olmaydi.

### FAZA 4: Kuryer Mini App
- T4.1 `/courier` marshrutlar, `EnsureCourier`, layout (TMA stiliga mos).
- T4.2 Smena: boshlash/pauza/tugatish (xizmat + UI).
- T4.3 Ochiq/Menda/Tugatilgan ro'yxatlari, buyurtma kartasi.
- T4.4 "Oldim" (qulf bilan, bir kishi oladi) va qadam tugmalari (on_the_way, arrived, delivered).
- T4.5 Pul olindi tasdig'i (`collected_amount`) va "Yetkazilmadi" sabablari.
- T4.6 "Tovar yo'q" belgisi + kassir/mijozga xabar.
- T4.7 Kuryerga bot xabarlari (yangi ochiq buyurtma, o'zgardi, bekor qilindi).
Qabul: kuryer to'liq aylanani (olish -> topshirish) Mini App ichida bajaradi.

### FAZA 5: Biriktirish va mijoz kuzatuvi
- T5.1 Kassir/operator tomonidan biriktirish/almashtirish (servis + Filament amali).
- T5.2 `OrderTimeline` komponenti (sayt, Mini App) va botdagi buyurtma ekrani: vaqtlar, ETA, kuryer ismi va telefoni.
- T5.3 ETA hisoblash (oddiy: tayinlangan vaqt + yetkazish usuli bo'yicha me'yor) va yangilash.
- T5.4 Jonli lokatsiya (kuryer Telegram live location -> mijozga havola/xarita) [ixtiyoriy].
- T5.5 Mijoz xabarlari har bosqichda (vaqt bilan).

### FAZA 6: Kassa oynasi va Order 360
- T6.1 Filament sahifa `Cashier`: yangi buyurtmalar ro'yxati, avtoyangilanish, oxirgi buyurtmalar sidebar.
- T6.2 Buyurtma kartasi: mahsulot ID lari, holat indikatori, kuryer, summa, tugmalar.
- T6.3 "Summani tasdiqlash" amali (`payment_status=confirmed`, `completed`, kitobga yozuv).
- T6.4 Filtrlar va qidiruv (holat, kuryer, sana, raqam/telefon).
- T6.5 Order 360 sahifasi: hamma bo'limlar ko'rinadi, tahrirlash `OrderEditor` orqali (sabab bilan).
- T6.6 Order 360 da timeline, kuryer almashtirish, mahsulot CRUD, manzil pin.
Qabul: support xodimi telefon bo'yicha istalgan maydonni o'zgartira oladi va tarixda ko'rinadi.

### FAZA 7: Buxgalteriya
- T7.1 `courier_transactions` va `CourierLedger` servisi (collect, handover, earning, bonus, penalty, payout, adjustment).
- T7.2 Smena yopish: hisob, farq, qarz; kassir "topshirdi" tasdig'i.
- T7.3 Kuryer hisobi sahifasi (Mini App): bugungi daromad, qarz, tarix.
- T7.4 Filament: kuryer hisobi, qo'lda bonus/jarima/payout (sabab majburiy), kassadagi qarzdorlar paneli.
- T7.5 Hisobotlar (kunlik/haftalik) va Excel eksport.

### FAZA 8: Qo'shimchalar (ixtiyoriy)
Topshirish kodi/rasm, mijoz bahosi va reyting, ombor kam qolganda ogohlantirish, kanban kassa, kuryer uchun eslatmalar va kechikish signali, avtomatik biriktirish.

## 8. TARTIB VA BOG'LIQLIK
F1 -> F2 -> F3 -> F4 -> F5; F6 F1 va F3 dan keyin (F4 bilan parallel mumkin); F7 F4 va F6 dan keyin; F8 oxirida.
Minimal ishlaydigan versiya (MVP): F1 + F2 + F4 + F5 (qo'lda biriktirish) + F6.

## 9. OCHIQ SAVOLLAR (boshlang'ich qiymatlar bilan)
1. "Tovar yo'q" izohi: kuryer buyurtmadagi mahsulot yo'qligini belgilaydi (mijoz/kassir tasdiqlaydi). Agar siz kuryerning o'z tovar zaxirasini nazarda tutgan bo'lsangiz, ayting. Boshlang'ich: yuqoridagidek.
2. Kuryer haqi: har yetkazishga qat'iy stavka (kuryer bo'yicha o'zgartiriladi). Foiz kerakmi?
3. Bir vaqtda kuryerga nechta faol buyurtma (boshlang'ich: 3).
4. Valyuta: HAL QILINDI, so'm. Kassa (6-faza) dan oldin o'tkaziladi.
5. Telefon: bir kuryer telefoni mijozga to'liq ko'rinadi (boshlang'ich: ha, faqat `assigned` dan boshlab).
