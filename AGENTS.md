# Route Connect — Agent Guidelines

Laravel web app for cyclists to share GPX routes, discover rides, and coordinate group rides.

## Stack

- **Backend**: Laravel 13 (PHP 8.3), PostgreSQL 16 + PostGIS
- **Frontend**: Blade + Alpine.js + Leaflet.js (OpenStreetMap) + Chart.js, built with Vite 5 / Tailwind CSS 3
- **Auth**: Laravel Breeze (blade stack)
- **Tests**: PHPUnit
- **License**: GPL-3.0

## Environment

- PHP: `/usr/bin/php` (8.3) is on `PATH`.
- Composer: not on `PATH` by default — invoke as `~/.local/bin/composer` or add it: `export PATH=$PATH:$HOME/bin`.
- Node v18 (Vite is pinned to `^5.4.0`; do not upgrade to a Vite that requires newer Node).
- PostgreSQL + PostGIS. Default DB `routes`, user `routes_app`. Create the PostGIS extension as a superuser first if needed.
- `ADMIN_EMAILS` (comma-separated) grants admin; `APP_TIMEZONE` is the DB clock (UTC). Ride times are stored as UTC `timestamptz` and rendered in each ride's location-derived timezone; `APP_DEFAULT_TIMEZONE` (config default `Australia/Melbourne`) is the fallback. See `TimezoneService`.
- Setup: copy `.env.example` to `.env`, set the `pgsql` credentials, then:

  ```sh
  php artisan key:generate
  php artisan migrate
  npm install && npm run build
  ```

## Commands

| Task         | Command                 |
| ------------ | ----------------------- |
| Dev server   | `php artisan serve`     |
| Assets (dev) | `npm run dev`           |
| Assets (prod)| `npm run build`         |
| Migrate      | `php artisan migrate`   |
| Schedule list| `php artisan schedule:list` |
| Format       | `./vendor/bin/pint`     |
| Tests        | `php artisan test`      |

Scheduled commands (`routes/console.php`): `rides:send-reminders` and
`rides:mark-past-completed`, both hourly. Reminders fire once per ride when it
falls within `RIDE_REMINDER_HOURS` (default 24, `config/rides.php`) of its start
time, tracked by `group_rides.reminder_sent_at`.
`notifications:prune` runs daily at 03:00 and deletes read notifications older
than `NOTIFICATION_RETENTION_DAYS` (default 90, `config/notifications.php`);
unread notifications are never pruned automatically.
`routes:analyze-surface` is **not** scheduled and calls the external Valhalla API.
`rides:derive-timezones` backfills the `group_rides.timezone` column via
Open-Meteo and is run manually.
`notifications:send-test-push` is a manual utility that sends a test push notification to a given user (argument: user ID or email).

`pdo_sqlite` is installed, but DB-backed tests cannot use the default in-memory SQLite: the `routes` migration creates a PostGIS `geometry` column and `USING GIST` index, which SQLite rejects. Tests that touch the DB (Auth/Profile) therefore error on migration; tests that avoid the DB run fine. Use a real PostgreSQL+PostGIS connection to exercise DB-backed tests.

## Conventions & Gotchas

- **Layouts**: use Breeze class components `<x-app-layout>` / `<x-guest-layout>`. Do **not** use `<x-layouts.app>` (conflicts with `App\View\Components\AppLayout`).
- **Controllers**: never call `$this->middleware(...)` in a controller constructor (removed in this Laravel version). Register middleware in `routes/web.php` instead.
- **Ratings**: `avg_rating` / `rating_count` are **not** columns on `routes`; they live in the `route_avg_ratings` materialized view. `leftJoin('route_avg_ratings as rav', ...)` or use the model accessor — never `select` them from `routes`.
- **Blade + Alpine**: `@if(...)`, `{{ }}` and `@@` are server-side. For JS variables inside `x-data` / `x-for` scopes, use Alpine bindings (`x-show`, `x-text`, `:class`) or `@{{ }}` / `@@` escapes. Never use Blade `@if($jsVar)`.
- **Migrations with PostGIS**: use `DB::unprepared()` for multi-statement SQL (functions, triggers, views). Do not add `notifications` to trigger-managed tables.
- **Route preferences**: `route_filters` (JSON) and `route_view_mode` are columns on `users`, written by `RoutePreferenceController` — not cookies.
- **Ride comments**: `ride_comments` table + `RideComment` model (comments + replies via `parent_id`, no star ratings; separate from route `route_comments`). `RideCommentController` (`rides.comments.store`, `ride-comments.update`, `ride-comments.destroy`, auth). `RideCommentPolicy`: author can edit/delete own, app/group admin can manage; **posting requires `GroupRide::isAttendee()`** (confirmed attendee at current `ride_version`) or group admin, plus visibility and group `allow_ride_comments`/`group_ride.comment` where applicable. Comments card on `rides.show`; `GroupRide::comments()` top-level + `replies`. `RideCommentCreated` dispatches `NewRideComment` / `RideCommentReply` in-app notifications and global/group Discord-Matrix messages through `NotifyRideCommentCreated`. Admin `comments_count` includes `User::rideComments()`.
- **Weather / air quality**: transient attributes attached to `GroupRide` models in `RideController` (`WeatherService`, `AirQualityService`), not database columns.
- **Notifications**: database notifications are always stored. Optional email is delivered only when `EMAIL_NOTIFICATIONS_ENABLED=true` and mail is configured; per-category preferences and daily/weekly digests live on the profile. `telegram_chat_id` is stored but Telegram delivery is not implemented. Global Discord/Matrix broadcasts are for open/public events only; targeted in-app notifications still go to relevant users. Groups may configure `matrix_room_id` + `matrix_notifications_mode=group|group_and_open`; group Matrix posting also requires the Matrix connection settings.
- **Discord / Matrix**: `DiscordService` posts messages to the webhook in `DISCORD_WEBHOOK_URL`; `MatrixService` logs in with `MATRIX_USERNAME`/`MATRIX_PASSWORD` and posts to every room in the comma-separated `MATRIX_ROOM_IDS`. Both are disabled when their settings are empty. Actions dispatch events (`app/Events/`) whose listeners send the database notification and queue `SendDiscordMessage` / `SendMatrixMessage` jobs, so a `php artisan queue:work` worker must be running for Discord or Matrix posts to be delivered. Ride creation posts to the configured channels. Add new room messages in the relevant listener under `app/Listeners/`; they compose text via the `BuildsDiscordMessages` trait (which dispatches both jobs), using its `link()` helper for masked links and `escapeLabel()` for user-supplied names.
- **Admin**: `User::isAdmin()` matches the user's (mutable) `email` against the `ADMIN_EMAILS` config list or the `app_admin` role in `user_roles`; admin routes rely on `UserPolicy`. App roles are managed from the admin user edit page.
- **Code style**: run `./vendor/bin/pint` before committing. Do not add comments unless requested.

## Database

The `add_postgis_extension_and_functions` migration creates the PostGIS extension, the `route_avg_ratings` materialized view, `updated_at` triggers, and the functions `clear_attendees_on_version_change`, `refresh_route_avg_rating`, `get_nearby_routes`, and `get_user_route_stats`.

Migrations are the source of truth — `database/schema.sql` is a legacy dump and
may lag. The `routes` table uses a PostGIS `geometry` column, so the PostGIS
extension must exist **before** the first migration. There are two
notification-preferences migrations (`2026_10_10_105602_...` and the guarded
`2026_10_10_110842_..._v2`); the v2 migration is a no-op when the columns already
exist.

## Git

- Commit only when asked. Use conventional commits: `feat:`, `fix:`, `refactor:`, `test:`, `chore:`.
