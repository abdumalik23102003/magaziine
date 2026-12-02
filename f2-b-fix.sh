#!/usr/bin/env bash
set -euo pipefail
T=tests/Feature/LiveEventsTest.php
test -f "$T" || { echo "$T topilmadi"; exit 1; }
if ! grep -q "Broadcast::purge('reverb')" "$T"; then
  cp "$T" "$T.bak-f2b"
  perl -i -pe 's/^(\s*)\$request = \$user \? \$this->actingAs\(\$user\) : \$this;\n/$1\/\/ Kanallar ilova yuklanganda "null" drayverga yozilgan: Reverb drayverida qayta ro\x27yxatdan o\x27tkazamiz.\n$1\\Illuminate\\Support\\Facades\\Broadcast::purge(\x27reverb\x27);\n$1require base_path(\x27routes\/channels.php\x27);\n\n$&/' "$T"
fi
grep -q "Broadcast::purge('reverb')" "$T" || { echo "XATO: patch tushmadi"; exit 1; }
echo "Tayyor."
