# TZ v4: test ma'lumotlarini noldan qayta yaratish va test rejimida avtomatik yaratish

Holat: **qoralama** (savollari bilan). Keyingi qadam: Opus bilan optimallashtirish, savollarga javob, so'ng amalga oshirish.
Oldingi TZ: v2 (apartments, API, modullar), v3 (biriktirish, Excel, yordam).

## 1. Muammo (hozirgi holat, koddan tekshirilgan)

- Demo ma'lumot bir necha joyda, bir-biriga bog'liq emas: `DatabaseSeeder` (brend, kategoriya, mahsulot, ~670 qator seederlar), `PartnerSeeder`, `PostSeeder`, `CourierSeeder`, `CannedReplySeeder`, `QaScenarioSeeder`.
- Bazada vaqt o'tishi bilan qo'lda va testda yaratilgan yozuvlar yig'ilgan; qaysi biri "test", qaysi biri "haqiqiy" ekanini ajratib bo'lmaydi (modellarda `is_test` kabi belgi yo'q).
- Rasmlar: `storage/app/public` ~25 MB, shundan ~23 MB `brands/videos` (brend videolari), `brands/covers` ~0.3 MB, mahsulot rasmlari ~0.5 MB. Mahsulot rasmlari `public/foodmart/images` (49 fayl) dan olinadi, ya'ni bir xil rasm ko'p mahsulotga takrorlanadi.
- Reyting, izoh (`Comment`), kichik kategoriya (daraxt) va bir nechta apartment uchun tayyor, izchil demo to'plam yo'q.
- Test rejimi (`QA_MODE`) faqat taqlid qilish (impersonation) va soxta Telegram uchun; ma'lumot yaratmaydi. `QaScenarioSeeder` faqat local/testing da qo'lda ishga tushadi.

## 2. Maqsad

1. Test ma'lumotlarini **0 dan** qayta yaratish: kategoriyalar va kichik kategoriyalar, brendlar, mahsulotlar (variantlar bilan), apartmentlar (xaritadagi nuqtalar), foydalanuvchilar (har rol), kuryerlar, reyting va izohlar, buyurtmalar.
2. **Yengil** rasmlar: kichik hajm, takrorlanmaydigan, bitta joyda.
3. Test rejimi yoqilganda bu ma'lumotlar **avtomatik** yaratilishi va o'chirilishi, **production ma'lumotidan to'liq ajratilgan** holda.
4. Bitta buyruq bilan qayta tiklash (idempotent), xavfsiz himoya (productionda tasodifan ishga tushmasin).

## 3. Talablar

### 3.1 Ma'lumot to'plami (qamrov)

| Obyekt | Miqdor (taklif) | Izoh |
| --- | --- | --- |
| Kategoriya + kichik kategoriya | 6 asosiy, har birida 2-4 kichik | daraxt (`parent_id`), nomlar uz/ru/en agar modelda til bo'lsa |
| Brend | 8 | yengil logo |
| Mahsulot | 40-60 | 1-3 variant, chegirmali va chegirmasiz, qoldiqli va qoldig'i 0, nofaol va moderatsiyada kutayotgan |
| Apartment | 3 | Toshkent ichida turli nuqta, har birida mahsulot qoldig'i/narxi farqli, bittasi vaqt zonasi boshqa |
| Foydalanuvchi | admin, moderator, operator (har apartmentga), partner, 5 mijoz | parol umumiy (`password`), email `*@magaziine.test` |
| Kuryer | 4 | turli apartment, smenada va smenasiz, bittasi bloklangan |
| Reyting va izoh | har mahsulotga 0-8, javoblar (daraxt), turli yulduz | haqiqiy taqsimot, ba'zilari moderatsiyada |
| Buyurtma | har holatda 1-2 ta | mavjud `QaScenarioSeeder` mantiqi bilan |
| Maqola (Post) | 4 | moderatsiya holatlari bilan |

### 3.2 Rasmlar

- Mahsulot/brend/maqola rasmlari kichik (taxminan <= 30 KB, 600 px gacha, WebP/JPEG), har mahsulotga o'ziga xos yoki nom bo'yicha generatsiya qilingan placeholder (ranglangan SVG/PNG, tashqi tarmoqsiz).
- Barchasi bitta papkada (`database/seeders/assets/` yoki `storage/app/public/demo/`) va ro'yxatdan aniqlanadi; eski og'ir fayllar (`brands` 24 MB) tozalanadi.
- Seeder rasmlarni `storage` ga nusxalaydi, tarmoqqa chiqmaydi.

### 3.3 Test rejimi va productiondan ajratish

- Demo yozuvlarni belgilash: **tanlov kerak** (savol Q1): `is_demo` ustuni, yoki alohida baza/ulanish, yoki email/slug prefiksi.
- Test rejimi (`QA_MODE=true`) yoqilganda ilova yuklanishida/`php artisan qa:fresh` da demo to'plam yaratiladi; o'chirilganda `qa:purge` faqat demo yozuvlarni o'chiradi.
- Productionda (`APP_ENV=production` va `QA_ALLOW_PRODUCTION=false`) buyruqlar rad etadi; demo yozuvlar production ro'yxatlarida (vitrina, hisobot, API) ko'rinmaydi yoki umuman bo'lmaydi.
- `.env.example` va `docs/DEMO.md` yangilanadi.

### 3.4 Buyruqlar

- `php artisan qa:fresh` (to'liq qayta yaratish, `--keep-users` kabi flaglar), `qa:purge`, `qa:status` (nechta demo yozuv va rasm hajmi).
- Hamma ketma-ketlik bitta tranzaksiya/tartibda, takror ishga tushirish bir xil natija beradi (tasodifiy emas, `--seed=` bilan qayta ishlab chiqariladigan).

## 4. Qabul mezonlari

1. `qa:fresh` dan keyin 3.1 jadvalidagi miqdorlar bor, hammasi bog'langan (mahsulot -> kategoriya, brend, apartment qoldig'i; izoh -> mahsulot/foydalanuvchi).
2. Rasmlar umumiy hajmi <= 3 MB (maqsad), `storage/app/public` da yetim fayl yo'q.
3. Productionda ishga tushirishga urinish xato bilan to'xtaydi (test bor); demo yozuvlar production so'rovlarida ko'rinmaydi (test bor).
4. `qa:purge` demo bo'lmagan yozuvga tegmaydi (test bor).
5. Mavjud 903 test yashil, yangi testlar qo'shilgan, hujjat yangilangan.

## 5. Ochiq savollar (javob kerak, Opus bilan hal qilinadi)

**Ma'lumot va xavfsizlik**
- Q1. Ajratish usuli: `is_demo` ustuni (ko'p jadvalda migratsiya) vs alohida baza (`qa` ulanishi) vs faqat tozalab to'ldirish (production bazasida demo bo'lmaydi)? Qaysi biri sizning joylashtirishingizga mos (bitta server yoki test alohida)?
- Q2. "0 dan" degani **mavjud barcha** mahsulot/foydalanuvchi/kategoriyalarni o'chirishmi? Bazada hozir haqiqiy (production) ma'lumot bormi? Bo'lsa zaxira va qaysilarini saqlash kerak (masalan haqiqiy admin hisobi)?
- Q3. Buyurtmalar, kassa yozuvlari, audit jurnali va Telegram bog'lanishlari ham o'chirilsinmi yoki faqat katalog/foydalanuvchi/izohmi?
- Q4. Productionga test rejimini umuman yoqishga ruxsat bormi (`QA_ALLOW_PRODUCTION`), yoki test faqat alohida staging muhitdami?

**Test rejimida avtomatik yaratish**
- Q5. "Avtomatik" aniq qachon: (a) `QA_MODE` yoqilib ilova birinchi ishga tushganda, (b) deploy/migratsiyadan keyin, (c) admin panelda "Test ma'lumotlarini yaratish" tugmasi, yoki (d) har kuni tungi qayta tiklash? Tavsiya: (c) + buyruq, avtomatik faqat bo'sh bazada.
- Q6. Demo ma'lumot har qayta tiklanganda foydalanuvchi sessiyalari/tokenlari yo'qolishi mumkin: bu qabul qilinadimi? Mini App/bot sinov hisoblari (soxta `telegram_id`) saqlansinmi?

**Tarkib**
- Q7. Til: nomlar va izohlar faqat o'zbekchami, yoki uz/ru/en? Mahsulot nomlari haqiqiy do'kon assortimentiga (oziq-ovqat) o'xshashmi yoki umumiy?
- Q8. Reyting hozir `Comment.rating` ustunida (izoh bilan birga, `CommentService` belgilaydi). Shu tuzilma qoladimi, va reytingli izoh bilan reytingsiz javoblar nisbati qanday bo'lsin?
- Q9. `Category` da `parent_id` bor (daraxt). Demo uchun faqat 2 daraja (kategoriya, kichik kategoriya) yetadimi, mahsulot kichik kategoriyaga bog'lanadimi?
- Q10. Foydalanuvchilar sonini va rollarini tasdiqlang; parol `password` qoladimi (faqat staging uchun xavfsiz)?

**Rasmlar**
- Q11. Rasm manbasi: o'zimiz generatsiya qilgan placeholderlarmi (tarmoqsiz, yengil) yoki haqiqiy mahsulot fotosuratlari (sizda litsenziyali rasmlar bormi)? Hajm chegarasi va format (WebP) mosmi?
- Q12. Brend videolari (`brands/videos`, ~23 MB) saqlansinmi yoki demo uchun videosiz bo'lsinmi? `public/foodmart/images` (49 fayl) ni to'liq almashtirish mumkinmi? Sayt dizaynida (landing, hero, blog) ishlatiladigan rasmlar ajratilsinmi (ularni tegmaslik kerak)?

**Texnik**
- Q13. Testlar (`phpunit`) hozirgi factory/seederlarga tayanadi (903 test); yangi to'plam ularni buzmasligi uchun test uchun alohida minimal to'plam, demo uchun alohida to'plam qilinsinmi? (tavsiya: ha)
- Q14. Seeder tarkibini kodda (PHP massiv) yoki yuklanadigan fayllarda (JSON/CSV, v3 import bilan bir xil format) saqlaymizmi? Ikkinchisi tahrirlash va Excel bilan yangilashni osonlashtiradi.
- Q15. Takrorlanuvchanlik: tasodifiy ma'lumot (faker) yoki qat'iy, qo'lda yozilgan ro'yxat? Tavsiya: qat'iy ro'yxat + faqat reyting/izoh taqsimoti uchun seed.
