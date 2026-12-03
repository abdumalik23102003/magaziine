#!/usr/bin/env bash
# FAZA 2 / E: productionga tayyorlash. Loyiha ildizida ishga tushiring. Qayta ishga tushirsa ham xavfsiz.
set -euo pipefail
test -f artisan || { echo "artisan topilmadi: loyiha ildizida ishga tushiring"; exit 1; }

mkdir -p app/Console/Commands app/Support deploy/live tests/Feature

# 1) Reverb: ruxsat etilgan originlar env dan
R=config/reverb.php
test -f "$R" || { echo "config/reverb.php yo'q. Avval: ./vendor/bin/sail artisan vendor:publish --provider=\"Laravel\\Reverb\\ReverbServiceProvider\""; exit 1; }
if ! grep -q 'REVERB_ALLOWED_ORIGINS' "$R"; then
  cp "$R" "$R.bak-f2e"
  perl -0pi -e 's/\x27allowed_origins\x27\s*=>\s*\[\x27\*\x27\]/\x27allowed_origins\x27 => array_values(array_filter(array_map(\x27trim\x27, explode(\x27,\x27, (string) env(\x27REVERB_ALLOWED_ORIGINS\x27, \x27*\x27)))))/' "$R"
fi
grep -q 'REVERB_ALLOWED_ORIGINS' "$R" || { echo "XATO: $R da allowed_origins topilmadi, qo'lda o'zgartiring (zaxira: $R.bak-f2e)"; exit 1; }

grep -q 'REVERB_ALLOWED_ORIGINS' .env.example || printf '\n# Brauzer ulanishi mumkin bo'"'"'lgan domenlar (vergul bilan). Productionda sayt domenini yozing.\nREVERB_ALLOWED_ORIGINS=*\n' >> .env.example

# 2) Sozlamalarni tekshiruvchi
cat > app/Support/LiveCheck.php <<'PHP'
<?php

namespace App\Support;

/** Jonli rejim (Reverb) sozlamalarini tekshiradi. Productionga chiqishdan oldin: php artisan live:check --connect */
final class LiveCheck
{
    /** @return list<array{level: string, message: string}> */
    public static function run(bool $production, bool $connect = false): array
    {
        $found = [];
        $add = function (string $level, string $message) use (&$found): void {
            $found[] = ['level' => $level, 'message' => $message];
        };

        if (config('broadcasting.default') !== 'reverb') {
            $add('error', 'BROADCAST_CONNECTION=reverb emas (hozir: '.(string) config('broadcasting.default').').');
        }

        $reverb = (array) config('broadcasting.connections.reverb', []);

        foreach (['app_id' => 'REVERB_APP_ID', 'key' => 'REVERB_APP_KEY', 'secret' => 'REVERB_APP_SECRET'] as $field => $env) {
            if (! filled($reverb[$field] ?? null)) {
                $add('error', $env." bo'sh.");
            }
        }

        if (config('queue.default') === 'sync') {
            $add('warn', "QUEUE_CONNECTION=sync: hodisalar so'rov ichida yuboriladi (sekin). database yoki redis va queue:work tavsiya etiladi.");
        }

        if ($production) {
            foreach (['key' => 'REVERB_APP_KEY', 'secret' => 'REVERB_APP_SECRET'] as $field => $env) {
                if (str_starts_with((string) ($reverb[$field] ?? ''), 'local')) {
                    $add('error', $env." hali lokal qiymat: productionda yangi tasodifiy kalit qo'ying.");
                }
            }

            if (config('live.scheme') !== 'https') {
                $add('error', "LIVE_WS_SCHEME=https emas: https saytda brauzer faqat wss ga ulanadi.");
            }

            $host = (string) config('live.host');
            if (in_array($host, ['localhost', '127.0.0.1', 'reverb'], true)) {
                $add('error', 'LIVE_WS_HOST="'.$host."\" brauzerdan ko'rinmaydi: bo'sh qoldiring (sayt domeni) yoki ochiq domen yozing.");
            }

            if ((int) config('live.port') !== 443) {
                $add('warn', 'LIVE_WS_PORT='.(int) config('live.port').": proksi orqali 443 tavsiya etiladi.");
            }
        }

        if ($connect) {
            $host = (string) ($reverb['options']['host'] ?? '');
            $port = (int) ($reverb['options']['port'] ?? 0);
            $socket = $host !== '' ? @fsockopen($host, $port, $errno, $error, 2) : false;

            if ($socket === false) {
                $add('warn', "Reverb serveriga ulanib bo'lmadi ($host:$port): reverb:start ishlayaptimi?");
            } else {
                fclose($socket);
            }
        }

        return $found;
    }
}
PHP

cat > app/Console/Commands/LiveCheckCommand.php <<'PHP'
<?php

namespace App\Console\Commands;

use App\Support\LiveCheck;
use Illuminate\Console\Command;

class LiveCheckCommand extends Command
{
    protected $signature = 'live:check {--connect : Reverb serveriga TCP ulanishni ham tekshiradi}';

    protected $description = 'Jonli rejim (Reverb) sozlamalarini tekshiradi';

    public function handle(): int
    {
        $problems = LiveCheck::run(app()->isProduction(), (bool) $this->option('connect'));
        $errors = 0;

        foreach ($problems as $problem) {
            if ($problem['level'] === 'error') {
                $errors++;
                $this->error($problem['message']);
            } else {
                $this->warn($problem['message']);
            }
        }

        if ($errors === 0) {
            $this->info($problems === [] ? 'Jonli rejim sozlamalari joyida.' : "Xatolar yo'q, lekin yuqoridagi ogohlantirishlarni ko'rib chiqing.");
        }

        return $errors === 0 ? self::SUCCESS : self::FAILURE;
    }
}
PHP

# 3) Server namunalari
cat > deploy/live/nginx.conf <<'CONF'
# Sayt server {} blogi ichiga qo'shing (SSL allaqachon sozlangan bo'lishi kerak).
# Brauzer wss://SAYT/app/... ga ulanadi, nginx uni Reverb ga (127.0.0.1:8080) uzatadi.
location /app {
    proxy_http_version 1.1;
    proxy_set_header Host $http_host;
    proxy_set_header Scheme $scheme;
    proxy_set_header SERVER_PORT $server_port;
    proxy_set_header REMOTE_ADDR $remote_addr;
    proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
    proxy_set_header Upgrade $http_upgrade;
    proxy_set_header Connection "Upgrade";
    proxy_read_timeout 120s;
    proxy_pass http://127.0.0.1:8080;
}
CONF

cat > deploy/live/supervisor.conf <<'CONF'
# /etc/supervisor/conf.d/magaziine-live.conf (yo'llarni o'zgartiring), so'ng:
#   supervisorctl reread && supervisorctl update
[program:magaziine-reverb]
command=php /var/www/magaziine/artisan reverb:start --host=127.0.0.1 --port=8080
directory=/var/www/magaziine
user=www-data
autostart=true
autorestart=true
stopwaitsecs=15
redirect_stderr=true
stdout_logfile=/var/log/magaziine-reverb.log

[program:magaziine-queue]
command=php /var/www/magaziine/artisan queue:work --sleep=1 --tries=3 --timeout=60 --max-time=3600
directory=/var/www/magaziine
user=www-data
process_name=%(program_name)s_%(process_num)02d
numprocs=2
autostart=true
autorestart=true
stopwaitsecs=70
redirect_stderr=true
stdout_logfile=/var/log/magaziine-queue.log
CONF

# 4) Hujjat
if ! grep -q '## Production' docs/live.md; then
cat >> docs/live.md <<'DOC'

## Production

Sxema: brauzer `wss://SAYT/app/...` -> nginx -> Reverb (`127.0.0.1:8080`). Laravel hodisani Reverb ga ichkaridan (`http://127.0.0.1:8080`) yuboradi.
Namunalar: `deploy/live/nginx.conf`, `deploy/live/supervisor.conf`.

Kalitlarni yaratish (har biri alohida):

    php -r "echo bin2hex(random_bytes(16)), PHP_EOL;"

`.env` (production):

    APP_ENV=production
    BROADCAST_CONNECTION=reverb
    QUEUE_CONNECTION=database
    REVERB_APP_ID=<tasodifiy>
    REVERB_APP_KEY=<tasodifiy>
    REVERB_APP_SECRET=<tasodifiy>
    REVERB_HOST=127.0.0.1
    REVERB_PORT=8080
    REVERB_SCHEME=http
    REVERB_SERVER_HOST=127.0.0.1
    REVERB_SERVER_PORT=8080
    REVERB_ALLOWED_ORIGINS=sayt.example.com
    LIVE_WS_HOST=
    LIVE_WS_PORT=443
    LIVE_WS_SCHEME=https
    TRUSTED_PROXIES=*

Tekshirish: `php artisan live:check --connect` (xato bo'lsa chiqish kodi 1).

Har deployda:

    php artisan config:cache
    php artisan queue:restart
    php artisan reverb:restart

Eslatmalar:
- Mini App (Telegram) va sayt faqat `wss` bilan ishlaydi: SSL majburiy.
- Reverb ko'p ulanish ochadi: serverda fayl limiti (`ulimit -n`) kamida 10000 bo'lsin.
- Jonli rejim uzilsa sahifalar avvalgi poll bilan ishlayveradi (60 soniya zaxira), hech narsa buzilmaydi.
- `LIVE_ENABLED=false` jonli rejimni darhol o'chiradi (`config:cache` dan keyin).
DOC
fi

# 5) Testlar
cat > tests/Feature/LiveCheckTest.php <<'PHP'
<?php

namespace Tests\Feature;

use App\Support\LiveCheck;
use Tests\TestCase;

class LiveCheckTest extends TestCase
{
    private function goodReverb(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.app_id' => '1',
            'broadcasting.connections.reverb.key' => 'a1b2c3',
            'broadcasting.connections.reverb.secret' => 'd4e5f6',
        ]);
    }

    /** @param list<array{level: string, message: string}> $problems */
    private function errors(array $problems): int
    {
        return count(array_filter($problems, fn (array $p): bool => $p['level'] === 'error'));
    }

    public function test_it_reports_when_reverb_is_not_the_broadcaster(): void
    {
        $problems = LiveCheck::run(false);

        $this->assertGreaterThanOrEqual(1, $this->errors($problems));
        $this->assertStringContainsString('BROADCAST_CONNECTION', $problems[0]['message']);
    }

    public function test_production_rejects_dev_keys_http_and_localhost(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.app_id' => 'local',
            'broadcasting.connections.reverb.key' => 'local-dev-key',
            'broadcasting.connections.reverb.secret' => 'local-dev-secret',
            'live.scheme' => 'http',
            'live.host' => 'localhost',
            'live.port' => 8080,
            'queue.default' => 'database',
        ]);

        $problems = LiveCheck::run(true);

        $this->assertSame(4, $this->errors($problems));
        $this->assertSame(0, $this->errors(LiveCheck::run(false)));
    }

    public function test_a_correct_production_setup_has_no_problems(): void
    {
        $this->goodReverb();
        config(['live.scheme' => 'https', 'live.host' => 'shop.example.com', 'live.port' => 443, 'queue.default' => 'database']);

        $this->assertSame([], LiveCheck::run(true));

        config(['live.host' => null]);

        $this->assertSame([], LiveCheck::run(true));
    }

    public function test_the_command_exit_code_follows_the_errors(): void
    {
        $this->artisan('live:check')->assertExitCode(1);

        $this->goodReverb();

        $this->artisan('live:check')->assertExitCode(0);
    }
}
PHP

echo "Tayyor. Endi: ./vendor/bin/sail artisan test --filter=Live && ./vendor/bin/sail artisan live:check"
