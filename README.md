# Magaziine

**A grocery delivery platform built end to end on Laravel 13 and Filament 5.**
One codebase runs the storefront, a Telegram bot and Mini App, a mobile courier app, a cashier terminal,
an operations board, a partner (brand) portal and the admin back office. Everything is available in
Uzbek, Russian and English, and every user picks their own language.

![Storefront](docs/screenshots/home.jpg)

## Highlights

- **The whole order lifecycle, not just a cart.** Checkout with a map pin, nearest pickup point by real
  road distance (OSRM), delivery ETA, cashier acceptance, packing, courier hand-off, live tracking,
  cash collection and closing at the cash desk.
- **Courier money done properly.** As soon as a courier takes an order, its cash value becomes their
  responsibility (custody). Hand-overs, earnings, bonuses and penalties go through a ledger, and shift
  reports reconcile to the last som.
- **Telegram first.** Customers can shop in a Telegram Mini App, couriers get orders and one-tap steps
  in the bot, and staff link their accounts for notifications. Customers can also sign in without a
  password: email code, Google, GitHub or Telegram.
- **Multi-location.** Products, stock, staff and couriers are bound to pickup points ("apartments").
  Admins can switch between points or see all of them.
- **Partners and moderation.** Brands manage their own products, posts and order lines in a separate
  panel. Key changes go back to a moderation queue.
- **Real-time.** The cashier queue, operations board and courier app update live over Laravel Reverb.
- **Three languages everywhere.** Site, panels, Mini App, courier app, bot, emails and validation
  messages switch with the user's language. A test fails if any text in the code lacks a translation.
- **Tested.** 931 feature and unit tests, an architecture test that guards module boundaries, and CI
  running tests and Pint on every push.

## Screenshots

| Catalog | Product |
| --- | --- |
| ![Catalog](docs/screenshots/catalog.jpg) | ![Product](docs/screenshots/product.jpg) |

| Admin dashboard | Cash terminal |
| --- | --- |
| ![Admin dashboard](docs/screenshots/admin-dashboard.jpg) | ![Cash terminal](docs/screenshots/admin-cashier.jpg) |

| Operations board | Partner portal |
| --- | --- |
| ![Operations board](docs/screenshots/admin-operations.jpg) | ![Partner products](docs/screenshots/partner-products.jpg) |

<p align="center"><img src="docs/screenshots/admin-courier-accounts.jpg" alt="Courier accounts" width="720"></p>
<p align="center"><em>Courier accounts: cash to hand over, cash in hand, closed earnings, pending and today, with one-click hand-over, bonus, penalty and payout</em></p>

<p align="center"><img src="docs/screenshots/courier-app.jpg" alt="Courier app" width="300"></p>
<p align="center"><em>Courier app (mobile web, opened from the Telegram bot)</em></p>

## Architecture

A modular monolith: one Laravel app with clear module boundaries under `app/Services`.
`tests/Unit/ArchitectureTest.php` fails the build if the domain layer depends on Filament or
controllers, or if a new cross-module dependency appears without being declared.

```mermaid
flowchart LR
    subgraph Clients
        Web[Storefront]
        TMA[Telegram Mini App]
        Bot[Telegram bot]
        Courier[Courier app]
        Admin[Admin panel<br/>Filament]
        Partner[Partner panel<br/>Filament]
        API[REST API v1]
    end

    subgraph Domain["Domain services (app/Services)"]
        Orders
        Couriers
        Catalog
        Apartments
        Accounts
        Helpdesk
        Reporting
    end

    subgraph Infra[Infrastructure]
        MySQL[(MySQL)]
        Queue[Queue worker]
        Reverb[Reverb websockets]
        OSRM[OSRM routing]
        Nominatim[Nominatim geocoding]
        TG[Telegram Bot API]
    end

    Web & TMA & Bot & Courier & Admin & Partner & API --> Domain
    Domain --> MySQL
    Domain --> Queue --> TG
    Domain --> Reverb
    Apartments --> OSRM
    Orders --> Nominatim
```

Order lifecycle:

```mermaid
stateDiagram-v2
    [*] --> Pending: customer places order
    Pending --> Confirmed: cashier accepts
    Confirmed --> Preparing
    Preparing --> Ready
    Ready --> Assigned: courier takes it (cash custody starts)
    Assigned --> OnTheWay
    OnTheWay --> Arrived
    Arrived --> Delivered: courier collects payment
    Delivered --> Completed: cashier confirms hand-over
    Completed --> [*]
    Pending --> Cancelled: any stage before the road
    Arrived --> Failed: not delivered
```

More detail in [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md), [docs/FEATURES.md](docs/FEATURES.md) and
[docs/ROLES.md](docs/ROLES.md) (in Uzbek).

## Tech stack

| Area | Tools |
| --- | --- |
| Backend | PHP 8.3+, Laravel 13, Laravel Reverb, Socialite |
| Admin and partner UI | Filament 5, Livewire |
| Frontend | Blade, Tailwind CSS 4, Vite, vanilla JS |
| Data | MySQL 8, queues and cache on the database driver |
| Integrations | Telegram Bot API and Mini Apps, OSRM, Nominatim, Leaflet maps |
| Quality | PHPUnit (931 tests), Laravel Pint, GitHub Actions |
| Local environment | Docker via Laravel Sail, Mailpit |

## Getting started

Requirements: Docker. Everything else runs in containers.

```bash
cp .env.example .env
composer install
./vendor/bin/sail up -d
./vendor/bin/sail artisan key:generate
./vendor/bin/sail artisan migrate
./vendor/bin/sail artisan demo:fresh
./vendor/bin/sail npm install
./vendor/bin/sail npm run dev
```

Open http://localhost (site) and http://localhost:8025 (Mailpit).

### Demo data and logins

`demo:fresh` builds a complete, reproducible demo: categories, brands, 51 products with photos,
3 pickup points, staff, customers, couriers, reviews, blog posts, 60 days of order history and live
orders in every status. `demo:status` shows what is there. Demo data is refused on a production
database (`DemoGuard`).

Every demo account uses the password `password`.

| Role | Email | Where |
| --- | --- | --- |
| Admin | `admin@demo.test` | `/admin` |
| Moderator | `moderator@demo.test` | `/admin` |
| Operator (cashier) | `operator1@demo.test` | `/admin/cashier` |
| Partner | `partner@demo.test` | `/partner` |
| Courier | `courier1@demo.test` | `/courier` |
| Customer | `customer1@demo.test` | `/` |

A 12-minute guided demo (customer order to cash closed) is in [docs/DEMO.md](docs/DEMO.md).
With `QA_MODE=true`, the admin QA Center hands out one-time links that open the Mini App and courier
app in a normal browser, without Telegram.

### Public demo server

To put the demo on the internet, deploy as usual (see Production notes) with these `.env` values:

```
APP_ENV=staging          # never "production": demo data and public demo mode refuse to run there
APP_DEBUG=false
QA_MODE=true             # lets demo:fresh run outside local
QA_FAKE_TELEGRAM=true    # bot messages go to the QA log, not to real people
MAIL_MAILER=log
DEMO_PUBLIC=true
DEMO_RESET_DAILY=true    # demo:fresh runs every day at 04:00 (needs the scheduler cron)
```

Then run `php artisan demo:fresh --force` once. With `DEMO_PUBLIC=true`:

- every page and panel shows a "this is a demo" banner;
- the login pages list the demo accounts, and on the site login one click fills in the email and password;
- demo accounts (`@demo.test`) cannot have their email, password, role or active status changed, and cannot be
  deleted, so one visitor cannot lock the next one out. Everything else can be changed and is reset overnight.

### Telegram (optional)

Set `TELEGRAM_BOT_TOKEN` and `TELEGRAM_BOT_USERNAME`. Mini App buttons and the login widget need a public
HTTPS URL, so use a tunnel (ngrok, cloudflared) locally. `QA_FAKE_TELEGRAM=true` writes bot messages
to a QA log instead of sending them.

### Social sign-in (optional)

```
GOOGLE_CLIENT_ID=   GOOGLE_CLIENT_SECRET=    # redirect: APP_URL/auth/google/callback
GITHUB_CLIENT_ID=   GITHUB_CLIENT_SECRET=    # redirect: APP_URL/auth/github/callback
```

A sign-in button appears only when its keys are set. Passwordless sign-in is for customers only; staff
and partner panels need a password.

## Tests and code style

```bash
./vendor/bin/sail artisan test
./vendor/bin/sail bin pint --test
```

GitHub Actions (`.github/workflows/ci.yml`) runs both on every push and pull request.

## Production notes

- `php artisan migrate --force`, `config:cache`, `route:cache`, `npm run build`
- Long-running processes: `queue:work`, `reverb:start`, and cron `* * * * * php artisan schedule:run`
- `.env`: `APP_DEBUG=false`, real `APP_URL`, `MAIL_*`, `TELEGRAM_*`
- `php artisan db:seed` creates only reference data; set `ADMIN_EMAIL` and `ADMIN_PASSWORD` for the
  first admin. `php artisan live:check` verifies the Reverb (real-time) setup. See [docs/live.md](docs/live.md).

## Project layout

```
app/
  Filament/          admin panel (Resources, Pages, Widgets) and Partner panel
  Http/Controllers/  storefront, Mini App (Tma), courier app, API v1
  Services/          domain modules: Orders, Couriers, Catalog, Apartments, Accounts, Helpdesk, ...
  Services/Telegram/ bot kernel, screens and notifiers
lang/                uz, ru, en (JSON keys plus group files)
routes/              web, tma, courier, api, telegram, support, ...
docs/                architecture, features, roles, demo script, API (OpenAPI and Postman), specs
tests/               Feature and Unit tests
```

The REST API is described in [docs/api](docs/api) (OpenAPI and a Postman collection).
