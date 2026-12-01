#!/usr/bin/env bash
set -euo pipefail

[ -f artisan ] && [ -f .env ] || { echo "XATO: loyiha ildizida ishga tushiring (artisan va .env kerak)"; exit 1; }

KEY=TELEGRAM_BOT_WEBHOOK_SECRET

current=$(perl -ne 'if (/^TELEGRAM_BOT_WEBHOOK_SECRET=(.*?)\s*$/) { $v = $1 } END { $v //= ""; $v =~ s/^(["\x27])(.*)\1$/$2/; print $v }' .env)

if [[ "$current" =~ ^[A-Za-z0-9_-]+$ ]] && [ "${#current}" -le 256 ]; then
    echo "1) .env da secret bor (uzunligi ${#current}), o'zgartirilmadi"
else
    new=$(openssl rand -hex 32)
    if grep -q "^${KEY}=" .env; then
        NEW="$new" perl -0pi -e 's/^TELEGRAM_BOT_WEBHOOK_SECRET=[^\n]*/TELEGRAM_BOT_WEBHOOK_SECRET=$ENV{NEW}/mg' .env
    else
        printf '\n%s=%s\n' "$KEY" "$new" >> .env
    fi
    echo "1) secret bo'sh yoki noto'g'ri edi: yangisi .env ga yozildi"
fi

./vendor/bin/sail artisan config:clear
./vendor/bin/sail restart laravel.test

echo "2) server ko'tarilishi kutilyapti"
for _ in $(seq 1 30); do
    ./vendor/bin/sail exec -T laravel.test curl -sf -o /dev/null http://127.0.0.1/up && break
    sleep 2
done

status=$(./vendor/bin/sail artisan tinker --execute='echo \Illuminate\Support\Facades\Http::withHeaders(["X-Telegram-Bot-Api-Secret-Token" => (string) config("telegram_bot.webhook_secret")])->post("http://127.0.0.1/telegram/bot/webhook", [])->status();' | tr -dc '0-9')
echo "3) lokal webhook javobi: ${status}"
[ "$status" = "200" ] || { echo "XATO: 200 kutilgan edi. Shu chiqishni yuboring."; exit 1; }

./vendor/bin/sail artisan telegram:bot set --drop-pending
./vendor/bin/sail artisan telegram:bot info
echo "Tayyor: endi botga /start yuboring."
