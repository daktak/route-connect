# Deployment Guide

Route Connect is a standard Laravel application, so it can be hosted with
**nginx + PHP-FPM** (with PostgreSQL/PostGIS). This guide covers a dedicated
server block and, for operators with an existing `nginx.conf`, hosting the app
under a sub-path such as `https://example.com/RouteConnect`.

## Supported topology

```
Browser ──► nginx ──► PHP-FPM (8.3) ──► PostgreSQL 16 + PostGIS
                 │
                 └── static assets from public/build
cron ──► php artisan schedule:run   (ride reminders, ride status updates; optional surface analysis)
supervisor ──► php artisan queue:work   (Discord + Matrix notifications)
```

## 1. Requirements

- PHP **8.3** FPM with extensions: `pdo_pgsql`, `pgsql`, `simplexml`, `mbstring`,
  `openssl`, `ctype`, `tokenizer`, `xml`, `fileinfo`, `curl`.
- PostgreSQL **16+** with the **PostGIS** extension.
- Composer 2.
- Node.js **18** (build only — Vite is pinned to 5.x).
- nginx.

## 2. Build the application

```sh
cd /var/www/route-connect

composer install --no-dev --optimize-autoloader
npm ci
npm run build
```

`public/build` is gitignored, so assets **must** be built on the server.

## 3. Configure `.env`

Copy `.env.example` to `.env` and set production values:

```env
APP_NAME="Route Connect"
APP_ENV=production
APP_KEY=            # php artisan key:generate
APP_DEBUG=false
APP_URL=https://example.com          # include the sub-path, see section 9
APP_TIMEZONE=UTC                     # DB clock; ride times are stored as UTC instants
APP_DEFAULT_TIMEZONE=Australia/Melbourne  # fallback ride timezone (legacy rides, unresolved coords)

ADMIN_EMAILS=you@example.com

LOG_LEVEL=error

DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=routes
DB_USERNAME=routes_app
DB_PASSWORD=change-me

SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true

CACHE_STORE=database
QUEUE_CONNECTION=database
```

Optional integrations (defaults work without changes):

```env
# Email delivery (only used if/when email notifications are enabled)
MAIL_MAILER=smtp
MAIL_HOST=...
MAIL_PORT=587
MAIL_USERNAME=...
MAIL_PASSWORD=...
MAIL_FROM_ADDRESS="hello@example.com"

# Weather + air quality (Open-Meteo) and surface analysis (Valhalla)
OPEN_METEO_BASE_URL=https://api.open-meteo.com/v1/forecast
WEATHER_CACHE_TTL=1800
WEATHER_FORECAST_DAYS=16
OPEN_METEO_AIR_QUALITY_URL=https://air-quality-api.open-meteo.com/v1/air-quality
AIR_QUALITY_CACHE_TTL=1800
AIR_QUALITY_FORECAST_DAYS=5
OPEN_METEO_TIMEOUT=5
OPEN_METEO_RETRIES=1
OPEN_METEO_FAILURE_CACHE_TTL=60
VALHALLA_BASE_URL=https://valhalla1.openstreetmap.de
VALHALLA_TIMEOUT=30

# Discord notifications (webhook URL of the target channel; empty disables)
DISCORD_WEBHOOK_URL=
# Public invite link shown in the notification dropdown; empty hides the link
DISCORD_INVITE_URL=
DISCORD_TIMEOUT=5

# Matrix notifications (bot account posting to one or more rooms; empty disables)
# MATRIX_USERNAME may be a full user ID (@bot:matrix.org) or just the localpart.
# MATRIX_ROOM_IDS is comma-separated; the bot must already have joined each room.
# MATRIX_HOMESERVER_URL accepts a bare hostname (normalised to https://) or a full URL.
MATRIX_HOMESERVER_URL=
MATRIX_USERNAME=
MATRIX_PASSWORD=
MATRIX_ROOM_IDS=
# Public invite link shown in the notification dropdown; empty hides the link
MATRIX_INVITE_URL=
MATRIX_TIMEOUT=5
MATRIX_RETRY_ATTEMPTS=2
MATRIX_MAX_RETRY_DELAY_MS=30000

# Browser push notifications (Web Push / VAPID). Generate keys with: php artisan webpush:vapid
# Profile push options are shown only when PUSH_NOTIFICATIONS_ENABLED=true.
PUSH_NOTIFICATIONS_ENABLED=false
VAPID_SUBJECT=
VAPID_PUBLIC_KEY=
VAPID_PRIVATE_KEY=

# Hours before a ride starts that confirmed attendees are reminded
RIDE_REMINDER_HOURS=24

# Days to keep read notifications before the nightly prune deletes them
NOTIFICATION_RETENTION_DAYS=90
```

Then:

```sh
php artisan key:generate
```

> Never commit `.env` or set `APP_DEBUG=true` in production.

## 4. Database & PostGIS

PostGIS must be created by a superuser **before** migrating: the `routes` table
is created with a PostGIS `geometry` column and GiST index, so the extension has
to exist before the first migration runs (a later migration also runs
`CREATE EXTENSION`, which requires elevated privileges):

```sh
sudo -u postgres psql -d routes -c "CREATE EXTENSION IF NOT EXISTS postgis;"
sudo -u postgres psql -d routes -c 'CREATE EXTENSION IF NOT EXISTS "uuid-ossp";'
sudo -u postgres psql -d routes -c "CREATE EXTENSION IF NOT EXISTS pg_trgm;"
```

Then apply migrations:

```sh
php artisan migrate --force
```

## 5. File permissions

PHP-FPM (typically `www-data`) must own the writable directories:

```sh
sudo chown -R www-data:www-data storage bootstrap/cache
sudo find storage bootstrap/cache -type d -exec chmod 775 {} \;
sudo find storage bootstrap/cache -type f -exec chmod 664 {} \;
sudo chmod -R ug+rwX storage bootstrap/cache
```

GPX uploads are stored on the private `local` disk
(`storage/app/private/gpx`) and streamed by the application, so they do not need
a public link. Public uploads **do**: group logos are written to the `public`
disk (`storage/app/public/group-logos`) and served by the web server through
`public/storage`, so create the symlink once per checkout as the user that owns
`storage`:

```sh
sudo -u www-data php artisan storage:link
```

`public/storage` is gitignored, so it never arrives via `git pull` and must be
recreated in every new deploy directory. Use `php artisan storage:link
--relative` when deploying to release directories (the link then points at the
shared `storage` rather than into a specific release). Without the link nginx
falls through to Laravel and logo URLs return 404.

## 6. Cache configuration and routes

```sh
php artisan optimize        # config + route + view + event cache
```

Re-run `php artisan optimize` after every deploy that changes `.env`, routes,
or config. To clear: `php artisan optimize:clear`.

## 7. Scheduler and queue

The scheduled commands live in `routes/console.php` and require cron:

- `rides:send-reminders` — hourly; reminds confirmed attendees once per ride when it falls within `RIDE_REMINDER_HOURS` (default 24, `.env`) of its start time. Sent-once is tracked by `group_rides.reminder_sent_at`.
- `rides:mark-past-completed` — hourly; marks planned/confirmed rides as completed once the ride's start time plus its estimated duration (`routes.estimated_time_min`, null or zero → start time; multi-route rides use the most-voted route with the primary as fallback) has passed. Cancelled rides are left untouched.

Both run `->withoutOverlapping()`; the scheduler process (also required for the queue) handles them.

```cron
* * * * * cd /var/www/route-connect && php artisan schedule:run >> /dev/null 2>&1
```

`rides:derive-timezones` is **not** scheduled; run it manually once after
deploying the timezone support to backfill `group_rides.timezone` from each
ride's coordinates (`--dry-run` first). It calls the external Open-Meteo API.

`routes:analyze-surface` is **not** scheduled. If you want surface percentages
computed server-side, schedule it yourself (it calls the external Valhalla API,
so it needs outbound network access):

```cron
30 3 * * * cd /var/www/route-connect && php artisan routes:analyze-surface --missing >> /dev/null 2>&1
```

Current notifications use the database channel synchronously, but **Discord and
Matrix notifications are queued** (`App\Jobs\SendDiscordMessage` and
`App\Jobs\SendMatrixMessage`, `QUEUE_CONNECTION=database`). A queue worker is
therefore **required for Discord or Matrix posts to be delivered** — without one the
jobs pile up in the `jobs` table and nothing reaches the channels. Run a worker under
Supervisor (or systemd):

```ini
[program:route-connect-queue]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/route-connect/artisan queue:work --sleep=3 --tries=3 --max-time=3600
directory=/var/www/route-connect
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
user=www-data
numprocs=2
redirect_stderr=true
stdout_logfile=/var/www/route-connect/storage/logs/worker.log
stopwaitsecs=3600
```

```sh
sudo supervisorctl reread && sudo supervisorctl update
sudo supervisorctl start route-connect-queue:*
```

- `--max-time=3600` recycles workers hourly to bound memory growth; `autorestart=true`
  starts fresh ones. `--tries=3` matches the job's own retry limit.
- `numprocs=2` (or more) gives concurrency; the database queue supports multiple workers.
- Workers are long-lived, so **restart them after every deploy** that changes code or
  config: `php artisan queue:restart` (graceful — workers exit after the current job).
- Since `php artisan optimize` caches config, changing Discord or Matrix settings
  requires `php artisan optimize` **followed by** `php artisan queue:restart`.
  Matrix also needs the bot to be joined to every room in `MATRIX_ROOM_IDS`.

If email/Telegram delivery is implemented later, configure `MAIL_*` / those channels
then; the `email_notifications` / `telegram_chat_id` profile preferences are stored but
delivery is still **not implemented**.

### Gentoo / OpenRC

On Gentoo (OpenRC) use the bundled service instead of Supervisor:

```sh
install -m 0755 deploy/gentoo/route-connect-queue /etc/init.d/route-connect-queue
rc-update add route-connect-queue default
rc-service route-connect-queue start
```

It runs as `apache:apache` from `/pub/git/route-connect` under `supervise-daemon`
(auto-restart) and logs to `/var/log/route-connect-queue.log`. After a deploy,
`rc-service route-connect-queue reload` runs `queue:restart` gracefully. Edit the
`directory`/`command_user`/log paths at the top of the script to match your install.

## 8. Web server

### Option A — dedicated server block (simplest)

```nginx
server {
    listen 80;
    server_name routes.example.com;
    root /var/www/route-connect/public;

    index index.php;
    charset utf-8;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }

    error_page 404 /index.php;

    location ~ ^/index\.php(/|$) {
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
        fastcgi_hide_header X-Powered-By;
    }

    location ~ \.php$ {
        return 404;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
```

Add a `listen 443 ssl` variant for TLS (see section 10). The application's
health endpoint is available at `/up`.

### Option B — sub-path inside an existing `nginx.conf` (`/RouteConnect`)

Use this when you already have a `server {}` block for a site and want to expose
Route Connect at `https://example.com/RouteConnect`.

1. **Expose the `public` directory inside the existing web root** via a symlink.
   This keeps only the public assets reachable and lets the shared PHP handler
   resolve the real file:

   ```sh
   # web root from the existing server block, e.g. root /var/www/html;
   sudo ln -s /var/www/route-connect/public /var/www/html/RouteConnect
   ```

2. **Add one location to the existing `server {}` block** (no new server block
   needed):

   ```nginx
   location /RouteConnect {
       try_files $uri $uri/ /RouteConnect/index.php?$query_string;
   }
   ```

   The server must already have a PHP handler such as the common Debian/Ubuntu
   snippet:

   ```nginx
   location ~ \.php$ {
       include snippets/fastcgi-php.conf;   # sets SCRIPT_FILENAME
       fastcgi_pass unix:/run/php/php8.3-fpm.sock;
   }
   ```

   How it fits together:
   - Requests for `…/RouteConnect/...` match the longer `/RouteConnect` prefix,
     so static assets are served from the symlinked `public` directory.
   - Because the prefix is a **plain prefix (not `^~`)**, the existing
     `~ \.php$` regex location still handles PHP files.
   - `$document_root$fastcgi_script_name` (or `$realpath_root…`) resolves
     `…/public/index.php` through the symlink, so no extra PHP config is needed.

3. **Reload nginx:**

   ```sh
   sudo nginx -t && sudo systemctl reload nginx
   ```

> Do **not** use `location ^~ /RouteConnect` and do **not** add an `alias`
> combined with `try_files` for this pattern — the `^~` flag would bypass the
> shared PHP handler, and `alias` + `try_files` mis-resolves paths.

## 9. Sub-path URL configuration (`.env`)

When hosted under a sub-path, point Laravel at the full public URL so both web
requests and CLI-generated links (notifications, scheduled commands) include the
prefix:

```env
APP_URL=https://example.com/RouteConnect
ASSET_URL=https://example.com/RouteConnect
APP_FORCE_ROOT_URL=true
```

- `APP_URL` — the canonical base URL, including the sub-path.
- `ASSET_URL` — makes `asset()` / `@vite` emit `/RouteConnect/build/...`.
- `APP_FORCE_ROOT_URL=true` — forces URL generation to use `APP_URL`. This is
  required when nginx strips the prefix before forwarding to PHP, and keeps
  CLI/scheduled URLs consistent. It is implemented in
  `app/Providers/AppServiceProvider.php`.

After changing these values run `php artisan optimize` (or `optimize:clear`
first if you are debugging).

## 10. TLS and reverse proxies

- Terminate TLS in nginx (or a load balancer). Keep `APP_URL` on `https://` to
  avoid mixed-content asset warnings.
- If TLS terminates at an upstream proxy and nginx forwards plain HTTP, either
  add `fastcgi_param HTTPS on;` to the PHP location, or register trusted proxies
  in `bootstrap/app.php`:

  ```php
  ->withMiddleware(function (Middleware $middleware): void {
      $middleware->trustProxies(at: '*');
  })
  ```

- Set `SESSION_SECURE_COOKIE=true` once the site is served over HTTPS.

## 11. Verification checklist

1. `curl -I https://example.com/RouteConnect/up` → `200`.
2. Load `/RouteConnect` — assets resolve to `/RouteConnect/build/...` (no 404s,
   no mixed content) and the Group Rides page renders.
3. Log in, then create/join a ride and confirm pages work through the prefix.
4. Confirm a private GPX download works
   (`/RouteConnect/routes/{id}/download`).
5. `php artisan schedule:list` shows `rides:send-reminders` and `rides:mark-past-completed`.
6. `public/storage` exists (`ls -l public/storage`) and a group logo URL under `/storage/group-logos/...` returns `200`.
7. The queue worker is running (`sudo supervisorctl status route-connect-queue:*`); create
   or join a ride and confirm the post appears in the configured Discord channel and in
   each Matrix room listed in `MATRIX_ROOM_IDS`.
8. `php artisan queue:failed` is empty (no repeatedly failing Discord or Matrix jobs).
9. `tail storage/logs/laravel.log` is free of errors.

## 12. Redeploying

```sh
cd /var/www/route-connect
git pull --ff-only
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan optimize
php artisan queue:restart
sudo systemctl reload php8.3-fpm
# One-time per checkout/release dir (public/storage is gitignored):
# php artisan storage:link --relative
> If you changed `.env` during this deploy, `php artisan optimize` re-caches the new
> values and `queue:restart` picks them up for the worker. Discord/Matrix vars
> (`DISCORD_WEBHOOK_URL`, `DISCORD_INVITE_URL`, `MATRIX_INVITE_URL`, and all other
> `MATRIX_*` settings) and
> `APP_URL`/`ASSET_URL`/`APP_FORCE_ROOT_URL` need the same sequence; `ASSET_URL`
> changes also require `npm run build` (already above).
```

Enable a short maintenance window for schema changes with
`php artisan down` / `php artisan up` if needed.
