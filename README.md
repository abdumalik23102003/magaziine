# Magaziine

Laravel 13 + Filament 5 asosidagi onlayn do'kon: vitrina, savat, checkout (xaritada manzil tanlash),
blog, brendlar, Telegram bot va Telegram Mini App, admin va hamkor panellari.

## Imkoniyatlar

- Katalog, kategoriyalar, brendlar (video hikoya), blog, sharh va reytinglar
- Savat va sevimlilar (mehmon ham, foydalanuvchi ham), checkout, buyurtmani tahrirlash/bekor qilish/qayta buyurtma
- Ombor qoldig'i tranzaksiyada kamayadi, bekor qilinganda qaytariladi
- Parolsiz kirish: email kod, Google, GitHub, Telegram
- Telegram bot, Mini App (`/tma`), qo'llab-quvvatlash chati
- Filament: admin paneli, hamkor paneli, moderatsiya navbati, audit log

## Talablar

- PHP 8.4+ (`composer.lock` Symfony 8 ni talab qiladi)
- Composer, Node.js 20+
- MySQL 8 (Docker/Sail orqali) yoki mos DB

## Ishga tushirish (Sail)

```bash
cp .env.example .env
composer install
./vendor/bin/sail up -d
./vendor/bin/sail artisan key:generate
./vendor/bin/sail artisan migrate --seed
./vendor/bin/sail npm install
./vendor/bin/sail npm run dev
```

Sayt: http://localhost, Mailpit: http://localhost:8025

## Testlar va kod uslubi

```bash
./vendor/bin/sail artisan test
./vendor/bin/sail bin pint --test
```

Har push va pull request'da GitHub Actions (`.github/workflows/ci.yml`) shu ikkalasini ishga tushiradi.

## Ishlab chiqarishga joylash

- `php artisan migrate --force`, `php artisan config:cache`, `php artisan route:cache`, `npm run build`
- Navbat uchun doimiy worker: `php artisan queue:work` (xabarnomalar `ShouldQueue`)
- Cron: `* * * * * php /path/to/artisan schedule:run`
- `.env` da `APP_DEBUG=false`, haqiqiy `APP_URL`, `MAIL_*`, `TELEGRAM_*` kalitlari

## Authentication

Customers can sign in with a password or without one:

- **Email code**: a 6-digit one-time code is emailed (`/login/code`). A new email creates an account automatically.
- **Google / GitHub**: Laravel Socialite. A button shows only when its keys are set.
- **Telegram**: Mini App (`/tma`) and the website Login Widget share the same `users.telegram_id`.

Passwordless sign-in is allowed only for active customer accounts. Staff and partner panels need a password. An existing account is linked by email only when that email is verified.

### Configuration (`.env`)

```
MAIL_MAILER=log              # the code appears in storage/logs/laravel.log
# or Mailpit (included in compose.yaml): MAIL_MAILER=smtp MAIL_HOST=mailpit MAIL_PORT=1025 -> http://localhost:8025

GOOGLE_CLIENT_ID=   GOOGLE_CLIENT_SECRET=
GITHUB_CLIENT_ID=   GITHUB_CLIENT_SECRET=
TELEGRAM_BOT_TOKEN= TELEGRAM_BOT_USERNAME=   # widget also needs a public HTTPS domain
```

### Creating the OAuth apps

- **Google**: Google Cloud Console, APIs & Services, OAuth consent screen, then Credentials, Create OAuth client ID (Web application). Authorized redirect URI: `APP_URL/auth/google/callback`.
- **GitHub**: Settings, Developer settings, OAuth Apps, New OAuth App. Authorization callback URL: `APP_URL/auth/github/callback`.
- **Telegram widget**: in @BotFather run `/setdomain` with your public HTTPS domain (localhost does not work; use a tunnel).

### Maintenance

Old email codes are pruned daily (`model:prune`, scheduled in `routes/console.php`). Run `php artisan schedule:work` locally or a cron entry for `schedule:run` in production.

