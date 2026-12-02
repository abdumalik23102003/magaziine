#!/usr/bin/env bash
set -euo pipefail
T=tests/Feature/LivePagesTest.php
test -f "$T" || { echo "$T topilmadi"; exit 1; }
if ! grep -q "forceFill(\['telegram_id'" "$T"; then
  cp "$T" "$T.bak-f2c"
  perl -0pi -e 's/(public function test_customer_order_pages_declare_their_live_channel\(\): void\n    \{\n        \$owner = User::factory\(\)->create\(\);\n)/$1        \/\/ Mini App marshrutlari faqat Telegram orqali kirgan mijozga ochiladi.\n        \$owner->forceFill([\x27telegram_id\x27 => 555002, \x27locale\x27 => \x27uz\x27])->save();\n/' "$T"
fi
grep -q "forceFill(\['telegram_id'" "$T" || { echo "XATO: patch tushmadi (zaxira: $T.bak-f2c)"; exit 1; }
echo "Tayyor."
