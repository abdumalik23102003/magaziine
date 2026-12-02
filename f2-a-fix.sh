#!/usr/bin/env bash
set -euo pipefail
ROOT="$(pwd)"
F="$ROOT/config/broadcasting.php"
if [ ! -f "$F" ]; then echo "config/broadcasting.php yo'q: avval f2-a-reverb.sh ni yurgizing"; exit 1; fi
if grep -q "env('BROADCAST_CONNECTION', 'null') ?? 'null'" "$F"; then echo "Allaqachon tuzatilgan."; exit 0; fi
BK="$ROOT/storage/app/script-backups/$(date +%Y%m%d-%H%M%S)/config"
mkdir -p "$BK"; cp "$F" "$BK/broadcasting.php"
perl -pi -e "s/env\('BROADCAST_CONNECTION', 'null'\),/env('BROADCAST_CONNECTION', 'null') ?? 'null',/" "$F"
grep -n "'default'" "$F"
echo "Tuzatildi. Yurgizing: ./vendor/bin/sail artisan config:clear && ./vendor/bin/sail artisan test --filter=LiveSetupTest"
