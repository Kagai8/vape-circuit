# Vape Circuit

E-commerce storefront and admin for Vape Circuit — premium vapes, pods and e-liquids, delivered. Laravel 13 (PHP 8.4) + Inertia v2 / React 19 + TypeScript, Tailwind CSS v4 + Vite, PostgreSQL 18, Apache.

The whole runtime (PHP, Apache, PostgreSQL, Mailpit, queue worker, scheduler) runs in Docker, so the Mac does not need PHP or Postgres to serve the app. Node is only needed on the host for the Vite dev server, and Composer is only used once on checkout for dev tooling that the dev overlay mounts.

## Daily routine (macOS + Colima)

Colima stops when the Mac sleeps or shuts down, so steps 1–3 are the morning routine.

1. Start the Colima VM:

   ```sh
   colima start
   ```

2. Confirm it is running (expect `colima is running`):

   ```sh
   colima status
   ```

3. Point Docker at Colima (expect `Current context is now "colima"`):

   ```sh
   docker context use colima
   ```

4. Confirm the CLI reaches the daemon:

   ```sh
   docker info
   ```

5. Start the dev stack from the project root:

   ```sh
   docker compose -f docker-compose.yml -f docker-compose.dev.yml up -d
   ```

6. In a second terminal, start Vite (wait for `VITE ready` and `http://localhost:5173/`):

   ```sh
   npm run dev
   ```

7. Open <http://localhost:8100>.

8. Shut down when finished:

   ```sh
   docker compose -f docker-compose.yml -f docker-compose.dev.yml down
   ```

First time on a new checkout:

```sh
composer install        # host dev tooling (Pint, PHPUnit) mounted into the dev container
npm install             # host Vite dev server
docker compose up -d --build   # builds the app image and initialises Postgres
```

After that, the daily routine above builds nothing and starts in seconds. On a clean machine, `docker compose -f docker-compose.yml -f docker-compose.dev.yml up -d` also builds the image if it is missing, but the explicit first build is faster to diagnose.

## Services and ports

| Service | Host | Container | Purpose |
| --- | --- | --- | --- |
| `app` | 8100 | 8080 | Apache + PHP; the only service that runs migrations |
| `db` | 5435 | 5432 | PostgreSQL 18 (`postgres:18-alpine`), volume `pgdata` |
| `mailpit` | 8027 | 8025 | Local email capture for every outgoing email |
| `queue` | — | — | `queue:work` for emails and background jobs |
| `scheduler` | — | — | `schedule:work` for scheduled tasks (exactly one replica) |
| Vite | 5173 | — | Host dev server (`npm run dev`), HMR for React/Tailwind |

PostgreSQL credentials (local only): user `inventory`, password `secret`. Databases:

- `vape-circuit` — development database, created by Postgres on first boot.
- `vape-circuit-testing` — dedicated PHPUnit database, created once by `docker/postgres/init/01-testing-database.sql` when the `pgdata` volume is first initialised. Tests use `RefreshDatabase` and never touch dev data.

Health check: `GET /up` returns `200 OK` (used by the container healthcheck and safe to open in a browser).

## SMS (Africa's Talking)

Transactional order SMS and bulk offer campaigns are built in under **Admin → SMS offers** (`/admin/sms`) and **Admin → Settings → SMS & offers** (`/admin/settings`). The default provider is Africa's Talking; a `log` provider is available for local/testing only and never sends real messages.

1. In the [Africa's Talking dashboard](https://account.africastalking.com/), open **Settings → API Key** and copy the key for either sandbox or live.
2. In the app, go to **Admin → Settings → SMS & offers**, choose the provider and environment (`sandbox` for testing, `live` for production), paste the API key, and save. Keys are stored encrypted in the database and are never logged or shown back in full.
3. Sandbox: the username is always `sandbox` (forced by the form). Create a simulated number on the Africa's Talking simulator at <https://simulator.africastalking.com:1517/>, then send a test SMS from `/admin/sms` or run `php artisan app:sms-test +2547XXXXXXXX` and watch it arrive in the simulator.
4. Live: enter your live Africa's Talking username, API key, and an approved alphanumeric sender ID (max 11 characters, no spaces). The sender ID must be registered and approved in the Africa's Talking dashboard; if left blank Africa's Talking uses a shared sender.
5. Order SMS notifications are controlled by the **Order placed SMS** and **Payment & status SMS** toggles in settings. They send on order placement, payment confirmation/review, dispatch (including courier and tracking), delivery, cancellation, and refund status changes.
6. Bulk offers on `/admin/sms`: compose a message, choose an audience segment (all customers, inactive 30/60/90 days, e-liquid buyers, device buyers) or paste a manual recipient list (comma, semicolon or whitespace separated; formatted Kenyan numbers like `0712 345 678` are accepted), pick a saved template, optionally schedule it for later, and see the recipient/part estimate and estimated cost before sending. The opt-out registry skips opted-out numbers for every campaign and manual send. Campaigns scheduled for later are queued by the scheduler running `sms:dispatch-scheduled` every minute (`schedule:work` in the `scheduler` service). Track delivery per recipient and retry failed messages.

Useful commands and environment variables:

```sh
docker compose exec app php artisan app:sms-test +2547XXXXXXXX --message="Test from Vape Circuit"
docker compose exec app php artisan ops-check
```

Environment fallbacks (used when no key is saved in Admin Settings): `SMS_PROVIDER=africastalking|log`, `AFRICASTALKING_API_KEY`, `AFRICASTALKING_USERNAME` (force `sandbox` for sandbox), `AFRICASTALKING_ENVIRONMENT=sandbox|live`, `AFRICASTALKING_SENDER_ID`, `SMS_NOTIFY_ORDER_PLACED`, `SMS_NOTIFY_ORDER_STATUS`, `SMS_CAMPAIGN_BATCH_SIZE`. Never commit real keys to `.env` files or paste them into chat.

## Admin workflow tools

- **Customers** (`/admin/customers`): searchable list grouped by email with order count, lifetime value, last order and account/guest flag. The customer page shows order history, internal notes, a quick "New order for customer" link and "Resend latest receipt" action (requires `customers.view` / `customers.manage`).
- **Fulfilment** (`/admin/orders`): queue tabs for Awaiting packing, Dispatch today, In transit and Delivered. Select orders to bulk-mark processing/dispatched/delivered, optionally adding courier, tracking reference and a note. Every order has a printable packing slip at `/admin/orders/{order}/packing-slip`.
- **Manual and phone orders** (`/admin/orders/create`, from the Orders page or a customer page): pick products and quantity, delivery or pickup, record clean/unpaid or paid upfront, auto-link an existing customer account by email, and later record a manual payment (cash, M-Pesa, bank transfer, card, other) or link a registered account from the order page.
- **Stock alerts and bulk editing** (`/admin/products/bulk`): set a per-variant low-stock threshold on the product form. The dashboard lists low/out-of-stock variants with reserved stock, product filters include Low stock / Out of stock, and the bulk editor updates price, stock and threshold for up to 100 variants at once with audit details.
- **Order communication log**: each order page lists every email and SMS sent for it (queued/sent/failed with errors) and can resend the receipt or current status email.
- **Content previews and links**: preview draft pages at `/admin/content/pages/{page}/preview` and the draft homepage at `/admin/content/homepage/preview` (admin-only, noindex, includes inactive/scheduled sections). `/admin/content/links` checks page bodies, homepage sections, navigation and announcement links for broken internal targets.
- **Audit trail** (`/admin/activity`, permission `audit.view`, admin only): filterable log of admin changes (prices, stock, order status/refunds, manual payments, settings, SMS opt-outs, notes, failed-job actions) with expandable property details. Secrets and tokens are stripped before saving.
- **Setup and operations**: the admin dashboard shows a health checklist for Mail, Payments, Delivery, SMS, Storage and Queue (with test email and test SMS actions). `/admin/operations` lists failed jobs with retry/delete, queue backlog and backup status, plus a restore runbook. Backup status reads `BACKUP_STATUS_DIR` (default `backups/`), expecting `backup-*` folders with database dump, uploads archive and optional `SHA256SUMS`/`manifest.txt`; set the env var if the host backup directory is mounted elsewhere.

Role permissions are seeded by `RolesAndPermissionsSeeder`: staff get catalogue, stock, order and customer permissions, while `audit.view` is admin-only. Re-run `php artisan db:seed --class=RolesAndPermissionsSeeder` after pulling permission changes.

## Two ways to run the stack

| Mode | Command | Behaviour |
| --- | --- | --- |
| Dev overlay | `docker compose -f docker-compose.yml -f docker-compose.dev.yml up -d` | Bind-mounts the repo into `app`, `queue`, `scheduler`; clears config/view caches on boot; OPcache revalidation on; uses `docker/php.dev.ini` and `.env.docker` read-only |
| Production-like baked image | `docker compose up -d --build` | Code and compiled assets baked into the image; cached config/events/views; OPcache timestamps off; fast |

In dev overlay mode, a saved PHP/TSX/Tailwind file is live on the next request (PHP via the bind mount, frontend via Vite HMR in the second terminal). Queue and scheduler containers get the same mounts, so jobs and scheduled tasks run your latest code.

Both modes share the same `pgdata` and `storage-public` volumes, so the database and uploads survive switching modes and `down`/`up` cycles. Neither deletes data.

Frontend production build (used by the baked image):

```sh
npm run build
```

## Tests and quality gates

With the dev stack running from the project root:

```sh
# PHPUnit against the vape-circuit-testing database, inside the app container
docker compose -f docker-compose.yml -f docker-compose.dev.yml exec app vendor/bin/phpunit

# Or on the host (uses .env: 127.0.0.1:5435, still forced to vape-circuit-testing)
vendor/bin/phpunit

# Frontend checks on the host
npm run types          # tsc --noEmit
npm run lint:check     # ESLint
npm run format:check   # Prettier

# PHP style (inside the dev container)
docker compose -f docker-compose.yml -f docker-compose.dev.yml exec app vendor/bin/pint --test
```

## Useful commands

```sh
# With the dev overlay active
docker compose -f docker-compose.yml -f docker-compose.dev.yml logs -f app
docker compose -f docker-compose.yml -f docker-compose.dev.yml exec app php artisan migrate:status
docker compose -f docker-compose.yml -f docker-compose.dev.yml exec app php artisan optimize:clear
docker compose -f docker-compose.yml -f docker-compose.dev.yml exec app php artisan db:seed --force
docker compose -f docker-compose.yml -f docker-compose.dev.yml exec db psql -U inventory -d vape-circuit -c "\dt"

# Baked mode uses the same commands without the -f overlay(s)
docker compose logs -f app
docker compose exec app php artisan about
```

Queue and scheduler reuse the `app` image, wait for Postgres and `app`, and set `SKIP_MIGRATE=true` / `SKIP_CACHE=true` so they never race the schema. Seeding is opt-in (`RUN_SEEDERS=true` or the `db:seed` command above).

## How the app is wired

- `docker-compose.yml` is the local production-style stack: multi-stage `Dockerfile` (`php:8.4-cli` + Node 26 build stage → `php:8.4-apache` runtime), `postgres:18-alpine`, Mailpit, and worker services sharing the built image.
- `docker/entrypoint.sh` validates `APP_KEY` in production, rewrites Apache's port to `$PORT` (8080 locally), links storage, waits for Postgres, runs migrations on the web container, optionally seeds, and clears or warms caches depending on `SKIP_CACHE`.
- `docker/php.ini` / `docker/php.dev.ini` share upload, memory and error limits; only OPcache timestamp validation differs between baked and dev modes.
- Frontend: Laravel serves Inertia responses from `routes/web.php` into `resources/views/app.blade.php`; React entry is `resources/js/app.tsx`, pages live in `resources/js/pages`, Tailwind v4 tokens in `resources/css/app.css`, typed routes generated by Laravel Wayfinder during Vite startup/build.
- Local environment for containers is `.env.docker` (never baked into the image; overridden per service in `docker-compose.yml`). Host tooling and tests read `.env`. No real production secrets belong in either file.

## Project layout

| Path | What lives there |
| --- | --- |
| `app/` | Laravel controllers, middleware, models, providers |
| `routes/` | `web.php` (Inertia pages), console schedules |
| `resources/js/` | Inertia entry, React pages, components, types |
| `resources/css/` | Tailwind CSS v4 entry and brand theme tokens |
| `resources/views/` | Root Blade template and mail views |
| `database/` | Migrations, factories, seeders |
| `docker/` | PHP configs, entrypoint, Postgres init script |
| `tests/` | PHPUnit unit and feature tests |
| `Dockerfile`, `docker-compose*.yml` | Local container foundation |

## Troubleshooting

- **`Cannot connect to the Docker daemon`** — Colima is stopped or the context is wrong; run steps 1–4 of the daily routine.
- **Port already in use** — check what owns 8100, 5435, 8027 or 5173 (`lsof -i :8100`). This stack intentionally uses fresh ports alongside the other local stacks.
- **500 on every page in dev overlay** — check `docker compose -f docker-compose.yml -f docker-compose.dev.yml logs app`; a missing host `vendor/` breaks the bind mount (run `composer install`), and a missing `.env.docker` stops config load.
- **Stale PHP after switching modes** — the baked image serves its own copy of the code: run `docker compose up -d --build` after backend changes before testing baked mode.
- **Testing database missing** — it is created only when the `pgdata` volume is first initialised. On an existing volume create it manually:
  ```sh
  docker compose exec db psql -U inventory -d vape-circuit -c 'CREATE DATABASE "vape-circuit-testing"'
  ```
