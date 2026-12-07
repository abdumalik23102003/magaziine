# TZ v3: biriktirish/bog'lash, Excel import, yordam matnlari

Holat: yozildi, bajarilmoqda (progress: `docs/progress.md`). Oldingi TZ: v2.

## Muammo

1. Biriktirish (apartmentga mahsulot, xodim, kuryer; buyurtmaga kuryer) va bog'lash (Telegram/email hisobini bog'lash, hisoblarni birlashtirish)
   bir-bir, ko'p bosqichli: ko'plab elementni bir marta biriktirib bo'lmaydi, natija va xato tushunarsiz.
2. Mahsulotlarni apartmentga katta hajmda kiritishning yo'li yo'q (Excel).
3. Ko'p tugma, maydon va ustun nomi nimaga xizmat qilishi tushunarsiz. Yordam yo'q.

## V1. Yordam matnlari ("?")

- Bitta manba: `lang/uz/help.php` (kalit => matn). Kodda `App\Support\Help::tip('kalit')`.
- Forma maydonlari: `Help::field($component, 'kalit')` => "?" belgisi (hint icon) + tooltip. Tugmalar: `Help::action($action, 'kalit')` => tooltip.
- Qamrov (majburiy): Apartment formasi va 3 ta relation manager, Kuryer amallari (qo'shish, taklif, bloklash, olib tashlash), Buyurtmaga kuryer biriktirish/olib tashlash, Kassa amallari, Foydalanuvchi (rol, faollik), Excel import.
- Qabul: har bir kalit mavjud (test), matn 1-2 gap, "nima qiladi + oqibati" ko'rinishida, texnik atamasiz.

## V2. Biriktirishni takomillashtirish

- Apartment -> Mahsulotlar: bir vaqtda ko'p mahsulot tanlab biriktirish (umumiy qoldiq/narx bilan), "Hammasini qo'shish", qatorni tahrirlash (qoldiq/narx), tanlanganlarga ommaviy qoldiq/narx, ommaviy olib tashlash.
- Apartment -> Xodimlar va Kuryerlar: ko'p tanlab biriktirish; kuryerni boshqa punktdan ko'chirish ogohlantirishi (qaysi punktda ekani ko'rsatiladi).
- Har amaldan keyin natija xabari: nechta qo'shildi / o'tkazib yuborildi.

## V3. Excel / CSV import (Apartment -> Mahsulotlar)

- Format: `.xlsx` yoki `.csv`. Ustunlar: `sku` (yoki `name`), `stock` (bo'sh = umumiy), `price` (bo'sh = umumiy). Birinchi qator sarlavha.
- Mahsulot variant SKU bo'yicha, bo'lmasa aniq nom bo'yicha topiladi. Topilmagan qator xato ro'yxatiga tushadi, qolganlari bajariladi.
- Shablonni yuklab olish tugmasi (`SimpleXlsx`). Natija: qo'shildi, yangilandi, xato (qator raqami + sabab).
- Qo'shimcha kutubxonasiz: o'qish `ZipArchive` + `SimpleXMLElement`. Hajm 2 MB, 5000 qatorgacha.

## V4. Bog'lash (hisob) qadamlari

- Hisobni birlashtirish va Telegram/email bog'lash sahifalarida qadamlar ko'rsatkichi (1. Tasdiqlash, 2. Tekshirish, 3. Tayyor) va har qadamda nima bo'lishi, nima qaytmasligi aniq yozilsin.

## Qabul mezonlari

1. Hamma V1 qamrovidagi tugma/maydonda "?" yoki tooltip bor; `HelpTest` kalitlar to'liqligini tekshiradi.
2. V2 amallari testlangan (ko'p biriktirish, ommaviy qoldiq, ko'chirish ogohlantirishi).
3. V3: to'g'ri fayl, aralash xatoli fayl, noto'g'ri format uchun testlar.
4. Pint, to'liq to'plam yashil, hujjat yangilangan, push.
