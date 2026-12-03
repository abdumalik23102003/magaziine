#!/usr/bin/env bash
set -euo pipefail
ROOT="$(pwd)"
if [ ! -f "$ROOT/artisan" ]; then echo "Loyiha ildizida ishga tushiring"; exit 1; fi
BK="$ROOT/storage/app/script-backups/$(date +%Y%m%d-%H%M%S)"
mkdir -p "$BK" "$ROOT/docs"

backup() {
  local f="$1"
  if [ -f "$ROOT/$f" ]; then
    mkdir -p "$BK/$(dirname "$f")"
    cp "$ROOT/$f" "$BK/$f"
  fi
}

backup docs/ux-audit.md
cat > "$ROOT/docs/ux-audit.md" <<'EOF'
# FAZA U, TU.1: UX audit (kassa terminali va kuryer ilovasi)

Skrinshotlar berilmadi, shuning uchun audit kod bo'yicha qilindi: `Cashier.php`, `cashier.blade.php`, `filament/cashier/card.blade.php`, `resources/views/courier/*`, `CourierOrderService`. Har muammo uchun variant berilgan; **A** tavsiya etiladi va muallif boshqasini tanlamaguncha shu amalga oshiriladi.

## A. Kassa terminali

| # | Muammo (kodda nima bor) | Variantlar | Qaysi TU |
| --- | --- | --- | --- |
| K1 | Bitta sahifada 5 ta ko'rsatkich, kuryerlar stoykasi va buyurtmalar. Buyurtmalar ekranning pastida, kassir "hozir nima qilish kerak?" ni ko'rmaydi. | **A:** 3 ta tab: Navbat (asosiy) / Buyurtmalar (qidiruv, filtr) / Hisob-kitob (ko'rsatkich, qarz, smena qabuli). B: bitta sahifa, tepada navbat. | TU.2 |
| K2 | Kartada "Tasdiqlash" faqat pul uchun. Yangi buyurtmani qabul qilish yoki "Tayyor" qilish tugmasi yo'q: buyurtma sahifasiga o'tish kerak. | **A:** holatga qarab bitta asosiy tugma: Qabul qilish, Tayyorlashni boshlash, Tayyor, Kuryer biriktirish, Kuryerga qo'ng'iroq, Pul olindi (tasdiqlash). B: tugmalar o'sha-o'sha, faqat nomlari tuzatiladi. | TU.2 |
| K3 | Kartada 3 ta tugma bir xil og'irlikda (Tasdiqlash / Kuryer biriktirish / Ko'rish). | **A:** bitta rangli tugma + "⋯" menyusi (ko'rish, qo'ng'iroq, kuryerni almashtirish, bekor qilish). | TU.2 |
| K4 | Kartada mahsulot nomi o'rniga texnik kod (`P12·V34 ×2`). | **A:** mahsulot nomi va soni (2 tagacha, qolgani "+N"). B: kodlar tooltipda. | TU.2 |
| K5 | Tab nomlari (Faol / Tasdiq kutmoqda / Yangi) holat filtri bilan aralashadi; "Tasdiq kutmoqda" tepada ham, tabda ham chiqadi. | **A:** bo'limlar ish bo'yicha: Yangi, Tayyorlanmoqda, Kuryer kerak, Yo'lda, Pul kutilmoqda. | TU.2 |
| K6 | Jargon: "Stoyka", uzun izoh matnlari. | **A:** "Kuryerlar", bir qatorli izoh. | TU.2 |
| K7 | Filtr qatori (6 ta maydon) doim ochiq. | **A:** faqat "Buyurtmalar" tabida. | TU.2 |
| K8 | Holat nomlari Filament'da inglizcha (Pending, Courier assigned, Not delivered), kuryer ilovasida o'zbekcha. | **A:** bitta manba (uz/ru/en), bir xil rang. | TU.4 |

## B. Kuryer ilovasi

| # | Muammo | Variantlar | Qaysi TU |
| --- | --- | --- | --- |
| C1 | Ro'yxat kartasi butunlay `<a>`, ichida `<form><button>`: ichma-ich interaktiv element, tugma o'rniga buyurtma sahifasi ochilib ketishi mumkin. | **A:** karta `div`, bosiladigan joyi alohida, tugma alohida. | TU.3 |
| C2 | "Menda" ro'yxatida hamma buyurtma bir xil; qaysi biri hozirgi ekani aniq emas. | **A:** tepada bitta "joriy buyurtma" kartasi, qolganlari ostida kichik ro'yxat. B: alohida ekran. | TU.3 |
| C3 | Buyurtma sahifasida keyingi qadam tugmasi yo'q ("Yo'lga chiqdim", "Yetib keldim" faqat ro'yxatda): kuryer ortga qaytishi kerak. | **A:** buyurtma sahifasida ham, kartada ham bitta katta qadam tugmasi. | TU.3 |
| C4 | "Topshirdim" formasi `on_the_way` holatida ham ko'rinadi, lekin `CourierOrderService::collect` faqat `arrived` da ishlaydi (`bad_step`). Pul formasi va "Yetkazilmadi" formasi bir sahifada bir xil uslubda. | **A:** pul formasi faqat "Yetib keldim" dan keyin; "Yetkazilmadi" ikkinchi darajali, tasdiq bilan. | TU.3 |
| C5 | Qo'ng'iroq faqat matnli havola, xarita tugmasi yo'q (`Order::map_url` bor, ko'rsatilmaydi). | **A:** katta "Qo'ng'iroq" va "Xarita" tugmalari. | TU.3 |
| C6 | Masofa/vaqt yo'q (`eta_at` bor, ko'rsatilmaydi); manzil kichik kulrang matnda. | **A:** manzil yirik, ETA bo'lsa chiqadi. Masofa: lokatsiya bor bo'lsagina. | TU.3 |
| C7 | Smena paneli har sahifada tepada. | TZ (TU.3) da smena paneli yo'q: **o'zgartirilmaydi**, keyin muallif xohlasa alohida band qilinadi. | - |
| C8 | Mahsulotni "Tovar yo'q" deb belgilash tugmalari ~28px: 48px dan kichik. | **A:** barcha tugma kamida 48px. | TU.3 |
| C9 | Holat matni kichik, rangsiz. Bo'sh ro'yxatda sabab aytilmaydi (smena yopiq bo'lsa ham bir xil matn). | **A:** rangli holat nishoni; bo'sh holatda sababga qarab tushuntirish ("Smenani boshlang"). | TU.3, TU.4 |

## C. Birinchi kirish

Kassir va kuryer uchun yo'riqnoma yo'q: yangi odam tugmalar ma'nosini bilmaydi. **A:** 3 qadamli qisqa ko'rsatma, bir marta chiqadi va "Yordam" orqali qayta ochiladi. TU.5.

## Tartib

TU.2 kassa navbati -> TU.3 kuryer ilovasi -> TU.4 holat nomlari va ranglari -> TU.5 yo'riqnoma.
EOF

# ------------------------------------------------- progress.md
PL="$(mktemp)"
cat > "$PL" <<'EOF'
use strict;
use warnings;
use File::Path qw(make_path);
use File::Copy qw(copy);

my $root = $ENV{ROOT};
my $bk = $ENV{BK};

# docs/progress.md: "U" qatori va "FAZA U: holat" bloki (har skript to'liq qayta yozadi)
my $pf = "$root/docs/progress.md";
if (-f $pf) {
  open(my $in, '<:raw', $pf) or die "O'qib bo'lmadi\n";
  my $txt = do { local $/; <$in> };
  close $in;
  my $orig = $txt;

  my $block = <<'BLOCK';
<!-- faza-u:start -->
## FAZA U: holat (TZ 7-bo'lim, TU.1-TU.5)

| Band | Holat | Fayl / skript |
| --- | --- | --- |
| TU.1 UX audit | tayyor | `docs/ux-audit.md`, `u-tu1-audit.sh` |
| TU.2 Kassa: "Nima qilish kerak" navbati | __TU2__ | `u-tu2-kassa.sh` |
| TU.3 Kuryer ilovasi: bitta joriy buyurtma | __TU3__ | `u-tu3-kuryer.sh` |
| TU.4 Holat so'zlari/ranglari yagona, bo'sh holatlar | keyingi | |
| TU.5 Birinchi kirish ko'rsatmasi | boshlanmagan | |

Keyingi qadam: __NEXT__
Skriptlar yozilgan, lekin muallif testlarni yurgizib tasdiqlamaguncha "tayyor" faqat kod yozilganini bildiradi.
<!-- faza-u:end -->
BLOCK
  $block =~ s/__TU2__/keyingi/;
  $block =~ s/__TU3__/keyingi/;
  $block =~ s/__NEXT__/TU.2 (kassa navbati), so'ng TU.3, TU.4, TU.5./;

  $txt =~ s/^\| \*\*U \(kassa\/kuryer UX\)\*\* \|.*$/| **U (kassa\/kuryer UX)** | **jarayonda** | Tafsilot pastda: "FAZA U: holat" |/m;

  if ($txt =~ /<!-- faza-u:start -->.*?<!-- faza-u:end -->/s) {
    $txt =~ s/<!-- faza-u:start -->.*?<!-- faza-u:end -->\n?/$block/s;
  } else {
    $txt =~ s/\s*\z/\n\n$block/;
  }

  if ($txt ne $orig) {
    make_path("$bk/docs");
    copy($pf, "$bk/docs/progress.md");
    open(my $out, '>:raw', $pf) or die "Yozib bo'lmadi\n";
    print $out $txt;
    close $out;
  }
}
print "docs/ux-audit.md yozildi, progress.md yangilandi.\n";
EOF
ROOT="$ROOT" BK="$BK" perl "$PL"
rm -f "$PL"

echo
echo "TU.1 tayyor: docs/ux-audit.md. Keyingi: bash u-tu2-kassa.sh"
