#!/usr/bin/env bash
# CourierLocationTest: order() yordamchisi bool qaytarayotgan edi (saveQuietly). Tuzatish.
set -euo pipefail
cd "$(dirname "$0")"
f=tests/Feature/CourierLocationTest.php
[ -f "$f" ] || { echo "$f topilmadi"; exit 1; }
cp "$f" "$f.bak-f3b"
perl -0pi -e 's/        return \$pin \? tap\(\$order\)->forceFill\(\[\x27delivery_lat\x27 => 41\.3111, \x27delivery_lng\x27 => 69\.2797\]\)->saveQuietly\(\) : \$order;/        if (\$pin) {\n            \$order->forceFill([\x27delivery_lat\x27 => 41.3111, \x27delivery_lng\x27 => 69.2797])->saveQuietly();\n        }\n\n        return \$order->refresh();/' "$f"
grep -q 'return $order->refresh();' "$f" || { echo "XATO: almashtirilmadi"; exit 1; }
echo "Tuzatildi. Endi: ./vendor/bin/sail artisan test --filter=CourierLocationTest"
