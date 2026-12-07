# Rollar matritsasi (FAZA F0, T0.2)

Manba: `app/Enums/UserRole.php`, `app/Support/Staff.php`, `app/Policies/*`, `canAccess()` Filament sahifalarida (2026-12-03).
Rollar: `customer`, `admin`, `moderator`, `operator`, `partner`. **Kuryer alohida rol emas:** `customer` hisobi + `couriers` jadvalidagi profil (shuning uchun kuryer mijoz sifatida ham buyurtma bera oladi).
Admin barcha policy'larda faol bo'lsa hamma narsaga ruxsat oladi (`AdminOnlyByDefault::before`). Nofaol hisob hech narsaga kira olmaydi.
Panellar: `/admin` (admin, moderator, operator), `/partner` (partner, admin).

## Matritsa

| Imkoniyat | admin | moderator | operator | partner | kuryer | mijoz |
| --- | --- | --- | --- | --- | --- | --- |
| Do'kon (sayt, Mini App, bot), o'z buyurtmasi | ha | ha | ha | ha | ha | ha |
| Kuryer ilovasi, smena, buyurtma olish | - | - | - | - | ha | - |
| Kassa terminali | ha | ha | - | - | - | - |
| Pulni tasdiqlash (`confirmPayment`) | ha | ha | - | - | - | - |
| Kuryer biriktirish/olib tashlash (`assignCourier`) | ha | ha | ha | - | - | - |
| Buyurtmalarni ko'rish va holatini o'zgartirish | ha | ha | ha | - | faqat o'ziniki (qadamlar) | faqat o'ziniki (tahrir/bekor) |
| Kuryerlar (qo'shish, bloklash), kuryer hisobi va hisobotlari | ha | ha | - | - | o'z hisobini ko'radi | - |
| Mahsulot: ko'rish | ha | ha | - | o'z brendi | - | - |
| Mahsulot: yaratish, tahrir, tasdiqlashga yuborish | ha | - | - | o'z brendi | - | - |
| Mahsulot: tasdiqlash/rad etish, moderatsiya navbati | ha | ha | - | - | - | - |
| Maqola (Post) | ha | ko'rish, tasdiqlash, rad, tahrir | - | o'z brendi: yaratish, yuborish | - | - |
| Support inbox, tayyor javoblar | ha | - | ha | - | - | - |
| Support suhbatini boshqa operatorga o'tkazish | ha | - | - | - | - | - |
| Foydalanuvchilar, rollar | ha | - | - | - | - | - |
| Audit jurnali (Faoliyat) | ha | - | - | - | - | - |
| QA markazi va QA buyurtma konsoli (`QA_MODE=true`) | ha | - | - | - | - | - |
| Xodim Telegramini ulash | ha | ha | ha | ha | - | - |

## Eslatmalar

- Brend, kategoriya, birlik policy'lari: admin to'liq; boshqa rollar uchun `docs/permissions.md` (1-faza) dagi jadvalga qarang, u qisman eskirgan (kuryer va kassa yo'q) va shu hujjat bilan to'ldiriladi.
- "Moderator" kassa va kuryer boshqaruvini ham oladi (`Staff::isModerator` admin'ni ham qamraydi). Operator pulni tasdiqlay olmaydi, lekin kuryer biriktira oladi.
- Test rejimida (QA) admin faqat `customer` hisobi (va kuryer profili bor bo'lsa kuryer) nomidan kira oladi; xodim va hamkor hisoblariga kirib bo'lmaydi.
- Demo hisoblar (`php artisan demo:fresh`): `admin@`, `moderator@`, `operator1..3@`, `partner@demo.test`; kuryerlar `courier1..5@demo.test`; mijozlar `customer1..8@demo.test` (hammasi parol `password`).
