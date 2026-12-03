# Demo ssenariy: 12 daqiqa (FAZA F0, T0.3)

Mijoz buyurtma beradi, kassa ko'radi, tayyorlanadi, kuryer oladi va yetkazadi, pul tasdiqlanadi.

## Tayyorgarlik (demo oldidan, 3 daqiqa)

1. `.env`: `QA_MODE=true`, `QA_FAKE_TELEGRAM=true`; `./vendor/bin/sail artisan config:clear`.
2. Ma'lumot: `./vendor/bin/sail artisan migrate:fresh --seed` va `./vendor/bin/sail artisan db:seed --class=CourierSeeder` (faqat local).
3. Ikki oyna: A (oddiy) `admin@magaziine.test` / `password` bilan `/admin` ga kiring; B (inkognito) QA havolasi uchun.
4. A oynada: Sozlamalar, QA markazi. Mijoz (`client@magaziine.test`) va kuryer (`courier1@magaziine.test`) uchun "Havola" tugmalari bilan ikkita havola oling (5 daqiqa, bir marta). Kerak bo'lganda keyin yangisini olasiz.
5. `/admin/cashier` (Kassa terminali) ni alohida tabda oching.

## Qadamlar

| Vaqt | Ekran | Kim | Nima qilinadi | Natija (nimani ko'rsatamiz) |
| --- | --- | --- | --- | --- |
| 0:00 | slayd | | loyiha xaritasi: sayt, bot, Mini App, kuryer ilovasi, panel | `docs/FEATURES.md` 1-bo'lim |
| 1:00 | B oyna, mijoz havolasi | mijoz | havolani oching: Mini App ochiladi, tepada qizil "TEST REJIM" lentasi | brauzerda Telegramsiz kirish |
| 1:30 | Mini App katalog | mijoz | mahsulotni oching, savatga qo'shing, savat, checkout | narxlar so'mda ("15 000 so'm") |
| 3:00 | Mini App checkout | mijoz | manzil, yetkazish usuli (Express), naqd to'lov, "Buyurtma berish" | buyurtma yaratildi |
| 4:00 | A oyna, Kassa terminali | kassir (admin) | "Yangi" bo'limida buyurtma, katta tugma "Qabul qilish" | har kartada bitta rangli tugma, qolganlari "Boshqa amallar" |
| 5:00 | Kassa terminali | kassir | "Tayyorlashni boshlash", so'ng "Tayyor" | holat nomlari hamma joyda bir xil (Yangi, Tayyorlanmoqda, Tayyor) |
| 6:00 | QA markazi | admin | kuryerni smenaga qo'ying (QA buyurtma konsoli: "Smenaga qo'yish") yoki kuryer havolasida smenani o'zi boshlasin | kuryer smenada |
| 6:30 | B oyna (yangi havola), kuryer ilovasi | kuryer | birinchi kirishda 3 qadamli yo'riqnoma, "Tushundim"; "Ochiq" dan buyurtmani "Oldim" | buyurtma kuryer zimmasiga o'tdi, hisobda zimma ko'rinadi |
| 8:00 | Kuryer ilovasi | kuryer | bitta katta tugma: "Yo'lga chiqdim", "Yetib keldim", "Topshirdim" | har qadamda faqat bitta tugma |
| 9:30 | Kassa terminali | kassir | "Pul kutilmoqda" bo'limida "Pul olindi, tasdiqlash" | buyurtma yakunlandi |
| 10:30 | Kuryer hisobi (admin) | kassir | qarz, ish haqi yozildi | `Kuryer hisobi` sahifasi |
| 11:00 | Mini App buyurtmalar | mijoz | buyurtma holati "Yakunlandi" | mijoz tomoni |
| 11:30 | slayd | | roadmap (FEATURES.md 11-bo'lim) | |

## Tezlashtirish va zaxira yo'llari

- Vaqt qisqa bo'lsa: Sozlamalar, **QA buyurtma konsoli**: buyurtmani tanlab har qadamni tugma bilan o'tkazing (Ready, kuryer oladi, yo'lda, yetdi, pul olindi, kassa tasdiqladi). Haqiqiy servislar chaqiriladi, jurnal va ledger yoziladi.
- Mini App yangilanmasa (avtoyangilanish yo'q): sahifani qo'lda yangilang.
- Bot ko'rsatish: haqiqiy Telegramda mijoz `/start`, kuryer `/courier`, `/customer`. `QA_FAKE_TELEGRAM=true` bo'lsa bot xabarlari QA jurnaliga tushadi (haqiqiy Telegramga ketmaydi).
- `web_app` tugmalari faqat HTTPS'da ishlaydi: lokalda ngrok yoki cloudflared kerak.

## Demo tugagach

QA lentasidagi "Chiqish" (admin brauzerida adminni qaytaradi), `.env` da `QA_MODE=false`.
