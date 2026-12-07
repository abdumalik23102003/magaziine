# TZ v4: demo (test) ma'lumotlarini noldan qayta yaratish

Holat: **tasdiqlashga tayyor** (qarorlar qabul qilingan, 9-bo'limdagi taxminlar tasdiqlansa bajariladi).
Oldingi TZ: v2 (apartments, API, modullar), v3 (biriktirish, Excel, yordam).

## 1. Hozirgi holat (koddan tekshirilgan)

- Demo ma'lumot 6 ta seederga tarqalgan: `DatabaseSeeder` (admin, rollar, birlik, brend, kategoriya, mahsulot), `PartnerSeeder`, `PostSeeder`, `CourierSeeder`, `CannedReplySeeder`, `QaScenarioSeeder`.
- `DatabaseSeeder` productionda ham `admin@magaziine.test` / `password` yaratadi: **xavfsizlik xatosi**.
- Demo yozuvni haqiqiysidan ajratadigan belgi yo'q. Ma'lumotlar qo'lda kiritilgan va testdan qolgan yozuvlar bilan aralashgan.
- Media: `storage/app/public` taxminan 25 MB, shundan 23 MB `brands/videos`. Mahsulot rasmlari `public/foodmart/images` dagi 49 ta umumiy rasmdan takror olinadi.
- Bot mahsulot rasmini `sendPhoto` bilan yuboradi, shuning uchun rasm JPEG yoki PNG bo'lishi shart (SVG yaramaydi). Serverda GD bor.
- Reyting `comments.rating` ustunida. Mahsulotda `rating_count` va `rating_avg` bor, ularni `CommentService` qayta hisoblaydi. Kategoriya daraxt shaklida (`parent_id`).
- `QA_MODE` hozir faqat boshqa odam nomidan kirish va soxta Telegram uchun ishlaydi, ma'lumot yaratmaydi.
- Seederlarga tayanadigan testlar: `SomFilamentSeedTest`, `CourierSeederTest`, `CannedReplyTest`, `QaScenarioTest`.

## 2. Asosiy qarorlar

| # | Qaror | Sabab |
| --- | --- | --- |
| D1 | **Demo ma'lumot faqat alohida muhit va alohida bazada** yashaydi (local, staging/QA). Production bazasiga demo yozuv **hech qachon** tushmaydi. `is_demo` ustuni **yo'q**. | `is_demo` 15+ jadvalga migratsiya va har so'rovga filtr talab qiladi. Bitta unutilgan filtr demo buyurtmani hisobotga yoki demo mahsulotni vitrinaga chiqaradi. Alohida baza bu xavfni butunlay yo'q qiladi. |
| D2 | Seederlar ikkiga bo'linadi: **`BaseSeeder`** (productionga xavfsiz ma'lumotnoma) va **`DemoSeeder`** (to'liq demo to'plam). | Production `db:seed` demo ham, sinov paroli ham yaratmasin. |
| D3 | Qayta yaratish `migrate:fresh` emas, **jadvallarni tozalash** (truncate) bilan qilinadi. Tizim jadvallari tozalanmaydi. | Navbat `database` drayverida: `migrate:fresh` ishlab turgan vazifaning o'z jadvalini (`jobs`) o'chirib yuboradi. Admin paneldagi tugmadan xavfsiz ishga tushirish uchun ham shu yo'l kerak. |
| D4 | Tozalanadigan jadvallar ro'yxati "**hammasi, istisnolardan tashqari**" tamoyili bilan aniqlanadi. Istisnolar: `migrations`, `jobs`, `job_batches`, `failed_jobs`, `cache`, `cache_locks`, `sessions`. | Yangi jadval qo'shilganda ro'yxatni yangilash esdan chiqsa ham "noldan" kafolati saqlanadi. |
| D5 | Ma'lumot **qat'iy va qayta ishlab chiqariladigan**: katalog, foydalanuvchi va apartmentlar qo'lda yozilgan ro'yxatdan olinadi. Faqat izoh/reyting taqsimoti va tarixiy buyurtmalar seed'li tasodif bilan yaratiladi (standart seed `2026`). | Bir xil buyruq har safar bir xil natija beradi. QA ssenariylari va skrinshotlar barqaror bo'ladi. |
| D6 | Ma'lumot fayllari PHP massivlarida: `database/seeders/Demo/data/*.php`. | Izoh yozish mumkin, sintaksis xatosi darhol ko'rinadi, kod bilan birga ko'rib chiqiladi. Kerak bo'lsa keyin v3 dagi Excel import formatiga eksport qilinadi. |
| D7 | Rasmlar seed paytida **GD bilan JPEG qilib yaratiladi** (600x600, sifat 70, taxminan 15-25 KB): kategoriya rangidagi fon va mahsulot nomi yoziladi. Shrift repoga qo'shiladi (OFL litsenziyali, 100 KB gacha). Rasmlar repoga commit qilinmaydi. | Tarmoq kerak emas, litsenziya muammosi yo'q, repo og'irlashmaydi, bot `sendPhoto` bilan yubora oladi. |
| D8 | Demo muhitda qayta yaratish `public` diskini **to'liq** tozalaydi, video ham ketadi. Demo to'plamda video bo'lmaydi. `public/foodmart/images` (sayt dizayni) **tegilmaydi**, faqat mahsulot rasmi sifatida ishlatilmay qo'yiladi. | Yetim fayl va 23 MB video bir yo'la yo'qoladi. Dizayn rasmlari 4 ta view'da ishlatiladi. |
| D9 | Buyurtmalar va pul harakatlari **servislar orqali** yaratiladi: `OrderService`, `OrderStateMachine`, `CourierOrderService`, `CashierService`. Tarixiy sana `Carbon::setTestNow` bilan beriladi. | Zimma, ledger, audit va holat jurnali haqiqiy oqimdagidek izchil bo'ladi. Dashboard (D faza) uchun haqiqiy tarix paydo bo'ladi. |
| D10 | PHPUnit testlari demo to'plamga **tayanmaydi**, factory'lar o'zgarmaydi. Demo uchun bitta alohida tekshiruv testi yoziladi. | 903 ta test barqaror qoladi, demo esa o'zi alohida tekshiriladi. |

## 3. Tuzilma

```
database/seeders/
  DatabaseSeeder.php        -> BaseSeeder; production bo'lmasa va DEMO_SEED=true bo'lsa DemoSeeder ham
  BaseSeeder.php            -> birliklar, asosiy apartment, javob shablonlari, admin (faqat ADMIN_EMAIL/ADMIN_PASSWORD berilgan bo'lsa)
  DemoSeeder.php            -> quyidagilarni tartib bilan chaqiradi
  Demo/
    data/{catalog,brands,apartments,people,reviews,posts}.php
    assets/font.ttf          (OFL)
    DemoCatalogSeeder.php    kategoriya daraxti, brend, mahsulot, variant, rasm
    DemoApartmentSeeder.php  3 apartment, punkt qoldig'i va narxi
    DemoPeopleSeeder.php     rollar, mijozlar, kuryerlar, soxta telegram_id
    DemoReviewSeeder.php     izoh, javob, reyting, so'ng CommentService bilan qayta hisoblash
    DemoPostSeeder.php       maqolalar (moderatsiya holatlari bilan)
    DemoOrderSeeder.php      60 kunlik tarix va har holatdagi "jonli" buyurtmalar (QaScenarioSeeder mantiqi shu yerga ko'chadi)
app/Support/Demo/
  DemoGuard.php             ruxsat tekshiruvi (5-bo'lim)
  DemoImageFactory.php      GD bilan JPEG yaratadi
  DemoReset.php             jadval tozalash va public diskni tozalash, so'ng DemoSeeder
app/Console/Commands/
  DemoFresh.php             demo:fresh
  DemoStatus.php            demo:status
app/Jobs/ResetDemoData.php  QA markazidagi tugma uchun
```

`QaScenarioSeeder`, `PartnerSeeder`, `PostSeeder` va `CourierSeeder` Demo seederlariga ko'chirilib, eskilari o'chiriladi.

## 4. Demo to'plam

| Obyekt | Miqdor | Tarkib |
| --- | --- | --- |
| Kategoriya | 6 asosiy, jami 18 kichik | 2 daraja. Mahsulot kichik kategoriyaga bog'lanadi. Bitta kichik kategoriya ataylab bo'sh (bo'sh holat UI'si uchun). |
| Brend | 8 | logo va cover (yaratilgan JPEG), 2 tasi featured, 1 tasi partnerniki |
| Mahsulot | 48 | 1-3 variant (SKU `DEMO-0001`...), 30% chegirmali, 3 tasida qoldiq 0, 2 tasi nofaol, 2 tasi moderatsiyada, 1 tasi rad etilgan |
| Apartment | 3 | Chilonzor, Yunusobod, Sergeli: koordinata va radius bilan. Har punktda qoldiq va narxi farqli. Bitta mahsulot faqat bitta punktda bor. 4-chi nofaol punkt koordinatasiz (v2 dagi ixtiyoriy joylashuv uchun). |
| Xodim | 1 admin, 1 moderator, 3 operator (har punktga bittadan), 1 partner | `{rol}@demo.test` |
| Mijoz | 8 | turli til (uz/ru/en), 2 tasida Telegram bog'langan (soxta `telegram_id` 9000000001...) |
| Kuryer | 5 | punktlarga taqsimlangan: 2 tasi smenada, 1 tasi pauzada, 1 tasi bloklangan, 1 nomzod (taklif havolasi bilan) |
| Izoh va reyting | har mahsulotga 0-8 ta (jami taxminan 200) | yulduzlar 4-5 tomon og'gan, 15% javob (daraxt), 5% moderatsiyada. Matnlar uz/ru/en aralash. |
| Maqola | 4 | nashr qilingan, qoralama, moderatsiyada, rad etilgan |
| Buyurtma | ~180 tarixiy (60 kun, kuniga 1-6 ta) va har holatda 1-2 ta jonli | yakunlangan, bekor qilingan va yetkazilmagan aralash. Kassada tasdiqlanganlari kuryer ish haqi bilan. |
| Savat va sevimlilar | 3 mijozda | |

Parol hamma demo hisobda `password`. Bunga faqat `DemoGuard` ruxsat bergan muhitda yo'l qo'yiladi.

## 5. Himoya (`DemoGuard`)

Demo buyruqlari, job va `DemoSeeder` ishga tushishdan oldin quyidagilarning **hammasi** tekshiriladi:

1. `APP_ENV` `production` emas. `QA_ALLOW_PRODUCTION` bu qoidani **ochmaydi**.
2. `APP_ENV` `local` yoki `testing`, yoki `QA_MODE=true`.
3. Joriy baza nomi `DEMO_PROTECTED_DATABASES` ro'yxatida emas. Bu ro'yxat `.env` da, vergul bilan ajratiladi, productiondagi baza nomi shu yerga yoziladi.

Shartlardan biri bajarilmasa buyruq xato bilan to'xtaydi va hech narsani o'zgartirmaydi.

## 6. Buyruqlar va avtomatlashtirish

| Qayerda | Nima |
| --- | --- |
| `php artisan demo:fresh` | himoya tekshiruvi, jadvallarni tozalash, `public` diskni tozalash, so'ng `DemoSeeder`. Flaglar: `--seed=2026`, `--if-empty` (`products` bo'sh bo'lsagina ishlaydi), `--force` (tasdiq so'ramaydi). |
| `php artisan demo:status` | har jadvaldagi yozuvlar soni, `public` disk hajmi, oxirgi qayta yaratish vaqti (cache'da saqlanadi) |
| Staging deploy | deploy skriptiga `php artisan demo:fresh --if-empty --force` qo'shiladi: bo'sh bazada demo avtomatik paydo bo'ladi |
| QA markazi | "Demo ma'lumotni qayta yaratish" tugmasi: tasdiq oynasi, so'ng `ResetDemoData` job (`demo:fresh` bilan bir xil). Admin bir xil email va ID bilan qayta yaratiladi. |
| Tungi qayta tiklash (ixtiyoriy) | `DEMO_RESET_DAILY=true` bo'lsa scheduler har kuni 04:00 da `demo:fresh --force` ishga tushiradi |

Seed paytida tashqi ta'sir o'chiriladi: mail `array` drayverida, broadcasting `null` da, Telegram soxta rejimda (`QA_FAKE_TELEGRAM`). Seed oxirida `qa_outbox` tozalanadi.

## 7. Bosqichlar

| Bosqich | Ish | Natija |
| --- | --- | --- |
| T4.1 | `BaseSeeder` va `DemoSeeder` ga ajratish. Productionda sinov admini yaratilmaydi. | `db:seed` productionda xavfsiz |
| T4.2 | `DemoGuard` va uning testlari | rad etish ssenariylari testlangan |
| T4.3 | `DemoImageFactory` va shrift | bitta rasm 30 KB dan kichik, JPEG |
| T4.4 | ma'lumot fayllari va Demo seederlari (katalog, apartment, odamlar, izoh, maqola) | 4-bo'limdagi miqdorlar |
| T4.5 | `DemoOrderSeeder`: tarix va jonli holatlar (`QaScenarioSeeder` mantiqi ko'chiriladi) | dashboard 60 kunlik grafik ko'rsatadi |
| T4.6 | `DemoReset`, `demo:fresh`, `demo:status` | buyruq idempotent |
| T4.7 | QA markazi tugmasi, job, staging deploy qadami, tungi rejim | avtomatik yaratish |
| T4.8 | eski seederlar va ularning testlarini ko'chirish, `docs/DEMO.md`, `.env.example` | hujjat dolzarb |

## 8. Qabul mezonlari

1. `demo:fresh` ikki marta ketma-ket ishlatilganda bir xil sonlar chiqadi (`demo:status` taqqoslanadi).
2. Bog'lanishlar to'g'ri: har mahsulotda kategoriya, brend, kamida bitta faol variant va rasm bor. `rating_avg` va `rating_count` izohlardan qayta hisoblangan qiymatga teng.
3. `public` disk hajmi 3 MB dan kichik. Bazada yo'li yozilmagan fayl yo'q.
4. Himoya: `APP_ENV=production` bo'lsa yoki baza himoyalangan ro'yxatda bo'lsa buyruq rad etadi (testlar bor). Productionda `db:seed` `@demo.test` hisob yaratmaydi (test bor).
5. Tarixiy buyurtmalarda kuryer zimmasi va ish haqi mos keladi: `CourierCustody` va kassa hisobotlari farqsiz.
6. `DemoSeederTest` SQLite'da demo to'plamni to'liq yaratadi va miqdorlarni tekshiradi (30 soniyadan tez). Qolgan to'plam yashil.
7. Pint toza. `docs/DEMO.md` dagi kirish ma'lumotlari va ssenariylar yangi to'plamga mos.

## 9. Tasdiqlanadigan taxminlar

Javob berilmasa standart qiymat bilan bajariladi.

| # | Taxmin | Standart |
| --- | --- | --- |
| A1 | Production bazasi alohida va unda demo kerak emas. QA uchun alohida baza (staging yoki shu serverda ikkinchi sayt) ochiladi. | ha |
| A2 | Local va QA bazasidagi **hamma** hozirgi ma'lumot (buyurtma, kassa, audit, yuklangan fayllar, 23 MB video) o'chirilishi mumkin | ha (production tegilmaydi) |
| A3 | Mahsulot va kategoriya nomlari vitrina tili bilan bir xil (hozir inglizcha), izohlar uz/ru/en aralash | ha |
| A4 | Demo hisoblar `@demo.test` domenida, paroli `password` | ha |
| A5 | Rasmlar haqiqiy foto emas, yaratilgan "kartochka" (rang va nom) | ha. Haqiqiy foto kerak bo'lsa, litsenziyali rasmlar papkasi beriladi va `DemoImageFactory` ularni siqib ishlatadi |
| A6 | Tungi avtomatik qayta tiklash kerakmi | yo'q (o'chiq, `.env` bilan yoqiladi) |
