#!/usr/bin/env bash
set -euo pipefail

[ -f artisan ] && [ -f KURYER-TZ.md ] || { echo "XATO: loyiha ildizida ishga tushiring"; exit 1; }

export OLD="4. Valyuta: hozir config USD; so'mga o'tish kerakmi (kassa hisobi uchun muhim)."
export NEW="4. Valyuta: HAL QILINDI, so'm. Kassa (6-faza) dan oldin o'tkaziladi."
export ANCHOR="- Stek: Laravel 13"
export RULES="- Valyuta: so'm.
- Yakuniy qabul mezoni (har faza shunga mos bo'lsin): mijoz yordamsiz bir necha daqiqada buyurtma beradi; kuryer har qadamda bitta katta tugma bosadi; kassir bir ekrandan chiqmaydi."

if grep -qF -- "$NEW" KURYER-TZ.md; then
    echo "KURYER-TZ.md allaqachon yangilangan"
    exit 0
fi

for text in "$OLD" "$ANCHOR"; do
    grep -qF -- "$text" KURYER-TZ.md || { echo "XATO: anchor topilmadi: $text"; exit 1; }
done

backup="storage/app/script-backups/$(date +%Y%m%d-%H%M%S)"
mkdir -p "$backup"
cp KURYER-TZ.md "$backup/KURYER-TZ.md"

perl -0pi -e 's/\Q$ENV{OLD}\E/$ENV{NEW}/; s/\Q$ENV{ANCHOR}\E/$ENV{RULES}\n$ENV{ANCHOR}/' KURYER-TZ.md

echo "KURYER-TZ.md yangilandi, zaxira: $backup"
