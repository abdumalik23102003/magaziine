#!/usr/bin/env bash
set -euo pipefail
ROOT="$(pwd)"
if [ ! -f "$ROOT/artisan" ] || [ ! -d "$ROOT/docs" ]; then echo "Loyiha ildizida ishga tushiring"; exit 1; fi
BK="$ROOT/storage/app/script-backups/$(date +%Y%m%d-%H%M%S)"
mkdir -p "$BK/docs"
for f in docs/FEATURES.md docs/ROLES.md docs/DEMO.md docs/progress.md docs/permissions.md; do
  if [ -f "$ROOT/$f" ]; then cp "$ROOT/$f" "$BK/$f"; fi
done

cat > "$ROOT/docs/FEATURES.md" <<'EOF'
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
| Demo ma'lumot | `php artisan db:seed` (admin, moderator, operator, partner), `--class=CourierSeeder` (kuryerlar, mijoz, 3 buyurtma) |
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
EOF

cat > "$ROOT/docs/ROLES.md" <<'EOF'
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
- Demo hisoblar: `admin@`, `moderator@`, `operator@`, `partner@magaziine.test` (parol `password`); kuryerlar `courier1..4@magaziine.test`, mijoz `client@magaziine.test`.
EOF

cat > "$ROOT/docs/DEMO.md" <<'EOF'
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
EOF

PL="$(mktemp)"
cat > "$PL" <<'EOF'
use strict;
use warnings;

my $root = $ENV{ROOT};
my $path = "$root/docs/progress.md";
die "docs/progress.md yo'q\n" unless -f $path;
open(my $in, '<:raw', $path) or die "O'qib bo'lmadi\n";
my $txt = do { local $/; <$in> };
close $in;

my @edits = (
  ["| F0 (xarita, demo) | boshlanmagan | U dan keyin |",
   "| **F0 (xarita, demo)** | **tayyor (hujjat)** | `f0-hujjatlar.sh`: `docs/FEATURES.md`, `docs/ROLES.md`, `docs/DEMO.md` |"],
  ["| **U (kassa/kuryer UX)** | **jarayonda** | Tafsilot pastda: \"FAZA U: holat\" |",
   "| **U (kassa/kuryer UX)** | **tayyor** | TU.1-TU.5 skriptlari yozilgan, tafsilot pastda: \"FAZA U: holat\" |"],
  ["| TU.4 Holat so'zlari/ranglari yagona, bo'sh holatlar | keyingi | |",
   "| TU.4 Holat so'zlari/ranglari yagona, bo'sh holatlar | tayyor | `u-tu4-holat.sh` (`lang/*/status.php`, `OrderStatus::label()/icon()`, `StatusUnifiedTest`) |"],
  ["| TU.5 Birinchi kirish ko'rsatmasi | boshlanmagan | |",
   "| TU.5 Birinchi kirish ko'rsatmasi | tayyor | `u-tu5-yoriqnoma.sh` (`partials/first-run`, `lang/*/ux_guide.php`, `FirstRunGuideTest`) |"],
  ["Keyingi qadam: TU.4 (holat nomlari va ranglari, bo'sh holatlar), so'ng TU.5. FAZA U tugagach F0.",
   "FAZA U tugadi, F0 hujjatlari yozildi. Keyingi: 2-guruh, FAZA M (kuryer qarzi va ish haqi qoidasi)."],
);

for my $e (@edits) {
  my ($old, $new) = @$e;
  next if index($txt, $new) >= 0;
  die "Anchor topilmadi: $old\n" if index($txt, $old) < 0;
  my $pos = index($txt, $old);
  substr($txt, $pos, length($old), $new);
}

my $marker = "<!-- ochiq-masalalar:start -->";
if (index($txt, $marker) < 0) {
  $txt =~ s/\s*\z/\n/;
  $txt .= "\n$marker\n## Ochiq masalalar\n\n"
    . "- Kassa qidiruvi (`FiltersCashierOrders`): raqamli qidiruv buyurtma ID bilan birga telefon raqamini ham qidiradi (masalan `44` telefonida `44` bor boshqa buyurtma ham chiqadi). Tuzatish kechiktirilgan, test o'zgartirilmaydi, `CourierMoneyPagesTest` 8/8 o'tgan.\n"
    . "- Muallif testlarni yurgizib tasdiqlamaguncha \"tayyor\" faqat kod yozilganini bildiradi.\n"
    . "<!-- ochiq-masalalar:end -->\n";
}

open(my $out, '>:raw', $path) or die "Yozib bo'lmadi\n";
print $out $txt;
close $out;
print "docs/progress.md yangilandi.\n";
EOF
ROOT="$ROOT" perl "$PL"
rm -f "$PL"

PL2="$(mktemp)"
cat > "$PL2" <<'EOF'
use strict;
use warnings;
my $path = "$ENV{ROOT}/docs/permissions.md";
open(my $in, '<:raw', $path) or die "O'qib bo'lmadi\n";
my $txt = do { local $/; <$in> };
close $in;
my $note = "> Eslatma (2026-12-03): bu hujjat faqat 1-faza va hamkor uchun. Joriy to'liq jadval (kuryer, kassa, support, QA): [ROLES.md](ROLES.md).\n\n";
exit 0 if index($txt, $note) >= 0;
$txt =~ s/\A(# [^\n]*\n\n)/$1$note/ or die "Sarlavha topilmadi\n";
open(my $out, '>:raw', $path) or die "Yozib bo'lmadi\n";
print $out $txt;
close $out;
print "docs/permissions.md ga ROLES.md havolasi qo'shildi.\n";
EOF
ROOT="$ROOT" perl "$PL2"
rm -f "$PL2"

echo
echo "F0 tayyor. Hujjatlar: docs/FEATURES.md, docs/ROLES.md, docs/DEMO.md; docs/progress.md yangilandi."
echo "Test shart emas (faqat hujjat). Tekshirish: DEMO.md dagi qadamlarni bir marta qo'lda o'ting va farqni menga yozing."
