# Cycling Routes

A Laravel web application for cyclists to share routes, discover rides, and coordinate group rides.

![](screenshots/routes-routes.png?raw=true)

## Features

- **GPX Route Upload** - Drag & drop GPX files, automatic parsing with distance/elevation calculation, optional start/end cropping. Routes are stored as PostGIS `LINESTRING` + JSONB and downloadable as clean GPX (with elevation when available).
- **Route Discovery** - Filterable list and interactive map view with OpenStreetMap; toggle between card and list layouts. Filters (search, difficulty, distance, elevation, features, sort) and the view mode are saved to your account.
- **Feature Marking** - Tag routes with predefined features (gravel, steep, technical, scenic, road, bike path, water, cafe, shop, MTB) plus free-form custom features.
- **Surface Analysis** - Compute paved/gravel percentages from OpenStreetMap data via Valhalla (on upload and with the `routes:analyze-surface` command).
- **Social Features** - Rate routes (1-5 stars, averaged via a materialized view) and threaded comments.
- **User Groups / RBAC** - Reusable groups with `member`/`admin` roles, multiple memberships, admin-managed invitations, and per-group permissions for route comments, route ratings, group ride creation, and group route creation. Site-wide `GROUPS_ENABLED`, `ANYONE_CAN_CREATE_GROUPS`, and `ALLOW_NONMEMBER_INVITE_ONLY_RIDES`.
- **Route Visibility** - Routes can be `public`, `private`, or `group`-only.
- **Ride Visibility** - Rides can be `open`, `group`-only, or `invite_only`.
- **Group Ride Coordination** - Create rides, join/leave, automatic attendee clearing when route/date changes, multi-route voting, and ride invitations.
- **Group Ride Discovery** - Group Rides is the default landing page; filter by status (upcoming/past/all) and date range, defaulting to upcoming rides.
- **Meeting Point Picker** - Click the map to set a ride meeting point, with reverse-geocoded place names.
- **Weather & Air Quality** - Open-Meteo forecasts for upcoming rides.
- **Notifications** - In-app ride changes, cancellations, joins, reminders, route and ride comments, replies, group invitations, and ride invitations (database channel). Optional browser push (Web Push/VAPID) and optional instant email plus daily/weekly digests when enabled and configured. Global Discord/Matrix broadcasts are for open/public events. Groups can configure Matrix rooms and/or Discord webhooks with `group` or `group_and_open` modes and per-event toggles.
- **Admin User Management** - Users listed in `ADMIN_EMAILS` can view, edit, and delete other users.

 > **Notifications:** in-app notifications are always stored. Browser push options appear on the profile only when `PUSH_NOTIFICATIONS_ENABLED=true` (and require VAPID keys to subscribe). Email is delivered only when enabled globally and configured in `.env`; users control categories and digest frequency on their profile. Telegram delivery is not implemented.

## Tech Stack

- **Backend**: Laravel 13, PHP 8.3+
- **Database**: PostgreSQL 16+ with PostGIS
- **Frontend**: Blade templates + Alpine.js 3, built with Vite 5 / Tailwind CSS 3
- **Maps**: Leaflet.js + OpenStreetMap tiles
- **Charts**: Chart.js for elevation profiles
- **Queue**: `database` driver is configured; Discord/Matrix and in-app notifications are queued, so `php artisan queue:work` is required for external delivery
- **Auth**: Laravel Breeze (blade stack)

## Requirements

- PHP 8.3+ with `pdo_pgsql`, `pgsql`, `simplexml`, `mbstring`, `openssl`, `ctype`, `tokenizer`, `xml`, `fileinfo`, `curl`
- Composer 2+
- PostgreSQL 16+ with the PostGIS extension
- Node.js 18 (Vite is pinned to Vite 5)

## Installation

```bash
# Clone repository
git clone <repository-url>
cd Routes

# Install PHP dependencies
composer install

# Install JS dependencies
npm install

# Copy environment file
cp .env.example .env

# Configure .env with your PostgreSQL credentials
# Required: DB_CONNECTION=pgsql, DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME, DB_PASSWORD

# Generate app key
php artisan key:generate

# Ensure PostGIS exists (superuser), then run migrations
#   sudo -u postgres psql -d routes -c "CREATE EXTENSION IF NOT EXISTS postgis;"
php artisan migrate

# Build assets
npm run build

# Expose public-disk uploads (group logos) via public/storage
php artisan storage:link

# Start development server
php artisan serve
```

## Database Setup

Laravel migrations require the **PostGIS extension to already exist** in the
target database: the `routes` migration creates a `geometry` column and a GiST
index, and PostGIS functions/triggers are created later. Create the extension as
a superuser first, then migrate.

### Option 1: Laravel Migrations (Recommended)

```bash
# As a superuser (once per database)
sudo -u postgres psql -d routes -c "CREATE EXTENSION IF NOT EXISTS postgis;"
sudo -u postgres psql -d routes -c 'CREATE EXTENSION IF NOT EXISTS "uuid-ossp";'
sudo -u postgres psql -d routes -c "CREATE EXTENSION IF NOT EXISTS pg_trgm;"

# As the application user
php artisan migrate
```

The migrations create the `route_avg_ratings` materialized view, `updated_at`
triggers, and the functions `clear_attendees_on_version_change`,
`refresh_route_avg_rating`, `get_nearby_routes`, and `get_user_route_stats`.

### Option 2: Create the Database & User Manually

Use this when you want to provision the database and role yourself, then let
Laravel run the migrations.

#### 1. Create Database User & Grant Permissions

Connect to PostgreSQL as superuser (postgres):

```bash
sudo -u postgres psql
```

Then run:

```sql
-- Create database
CREATE DATABASE routes;

-- Create user with password
CREATE USER routes_app WITH ENCRYPTED PASSWORD 'your_secure_password';

-- Grant privileges on database
GRANT ALL PRIVILEGES ON DATABASE routes TO routes_app;

-- Connect to the routes database
\c routes

-- Enable PostGIS extension (requires superuser)
CREATE EXTENSION IF NOT EXISTS postgis;
CREATE EXTENSION IF NOT EXISTS "uuid-ossp";
CREATE EXTENSION IF NOT EXISTS pg_trgm;

-- Grant schema privileges
GRANT ALL ON SCHEMA public TO routes_app;
GRANT ALL PRIVILEGES ON ALL TABLES IN SCHEMA public TO routes_app;
GRANT ALL PRIVILEGES ON ALL SEQUENCES IN SCHEMA public TO routes_app;
GRANT EXECUTE ON ALL FUNCTIONS IN SCHEMA public TO routes_app;

-- Set default privileges for future objects
ALTER DEFAULT PRIVILEGES IN SCHEMA public GRANT ALL ON TABLES TO routes_app;
ALTER DEFAULT PRIVILEGES IN SCHEMA public GRANT ALL ON SEQUENCES TO routes_app;
ALTER DEFAULT PRIVILEGES IN SCHEMA public GRANT EXECUTE ON FUNCTIONS TO routes_app;

-- Exit psql
\q
```

#### 2. Run Migrations

```bash
php artisan migrate
```

> `database/schema.sql` is a legacy raw-SQL snapshot and may lag behind the
> migrations. Prefer migrations; if you use the dump, verify it matches
> `php artisan migrate` output (in particular the `route_avg_ratings` trigger,
> which must not use `REFRESH MATERIALIZED VIEW CONCURRENTLY`).

#### 3. Verify Installation

```bash
psql -h localhost -U routes_app -d routes -c "\dt"
psql -h localhost -U routes_app -d routes -c "SELECT PostGIS_Version();"
```

### Configure Laravel .env

```env
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=routes
DB_USERNAME=routes_app
DB_PASSWORD=your_secure_password
```

## Development

```bash
# Start services
php artisan serve          # Laravel dev server
npm run dev                # Vite HMR

# Run tests
php artisan test

# Code formatting
./vendor/bin/pint
```

`php artisan test` needs a PostGIS-capable database connection (the migrations
require PostGIS). Build a real connection or install the required extensions
first — do **not** point `RefreshDatabase` at a database whose tables you want
to keep.

## Background Jobs

Two commands are scheduled (`routes/console.php`):

- `rides:send-reminders` — hourly; reminds confirmed attendees about rides starting soon.
- `rides:mark-past-completed` — hourly; marks planned/confirmed rides as completed once the ride's start time plus its estimated duration (`routes.estimated_time_min`, null or zero → start time; multi-route rides use the most-voted route with the primary as fallback) has passed. Cancelled rides are left untouched.

`routes:analyze-surface` is **not** scheduled; run it manually (e.g. `php artisan
routes:analyze-surface --missing`) or wire it into your own schedule. It calls the
external Valhalla API.

Run the scheduler with cron:

```
* * * * * cd /path/to/Routes && php artisan schedule:run >> /dev/null 2>&1
```

## PWA

Route Connect ships as a Progressive Web App (installable on supported browsers/devices).

- Web app manifest: `public/manifest.webmanifest` (not the Vite build manifest at `public/build/manifest.json`).
- Service worker: `public/sw.js` (static, versioned). It precaches core PWA assets, uses network-first for navigations with an offline fallback (`public/offline.html`), and cache-first for hashed Vite build assets.
- Icons: `public/icons/` (generated map-pin icons) and `public/favicon.ico`.

Local testing:

```bash
npm run build
php artisan serve
```

The service worker is registered only for production builds (`import.meta.env.PROD`) to avoid stale assets during `npm run dev`. Use HTTPS for installability outside `localhost` (localhost is treated as a secure context).

## Project Structure

```
app/
├── Console/Commands/       # SendRideReminders, MarkPastRidesCompleted, AnalyzeRouteSurfaces
├── Http/Controllers/       # Route, Ride, Attendee, Vote, Rating, Comment, Feature, Gpx,
│                           # Notification, RoutePreference, AdminUser, Profile, Auth
├── Models/                 # Eloquent models with relationships
├── Policies/               # Route, Ride, Comment, User authorization policies
├── Services/               # GpxParser, GpxGenerator, WeatherService, AirQualityService,
│                           # SurfaceAnalyzer
└── Notifications/          # RideReminder, RideChanged, RideCancelled, RideJoined,
                            # NewComment, CommentReply, NewRideComment, RideCommentReply

resources/
├── views/
│   ├── routes/             # index, map, create, show, edit
│   ├── rides/              # index, show, create, edit, partials (cards, weather)
│   ├── components/         # map-sidebar + Breeze UI components
│   └── layouts/            # app, map
├── js/                     # Alpine components, Leaflet init
└── css/                    # Tailwind + custom styles

database/
├── migrations/             # Laravel migrations (source of truth)
└── schema.sql              # Legacy raw SQL dump (may lag)

routes/
├── web.php                 # Web routes
└── console.php             # Scheduled commands
```

## Key Concepts

### Route Features
Predefined types: `gravel`, `steep`, `technical`, `scenic`, `road`, `bikepath`,
`water`, `cafe`, `shop`, `mtb`, `custom`. Stored as `route_features` rows and
filterable in the route list.

### Landing Page & Navigation
`/` and `/dashboard` both redirect to the Group Rides list (`/rides`). The app logo also links there.

### Route Filters & View Mode
The routes index filters via query params (`search`, `difficulty`, distance/elevation
ranges, `features`, `sort`). The chosen filters and card/list view mode are persisted
to the signed-in user (`users.route_filters`, `users.route_view_mode`) through
`RoutePreferenceController`, and shared across routes pages.

### Group Ride Filtering
`/rides` filters via query params: `status` (`upcoming` default, `past`, `all`), plus optional `from` / `to` date bounds. Results are paginated and the query string is preserved.

### Groups, Roles & Visibility
- App roles: `app_admin`, `user` (`user_roles`).
- Group roles: `member`, `admin` (`group_members.role_id`).
- Users can belong to multiple groups and administer multiple groups.
- Group admins manage members/invitations and configure group permissions.
- Group permissions: `allow_route_comments`, `allow_ride_comments`, `allow_route_ratings`, `allow_group_ride_creation`, `allow_group_route_creation`.
- `role_permissions` grants capabilities; `group_permissions.allowed` gates group features.
- Members can leave groups; the last group admin cannot leave, be removed, or be demoted.
- Group join policy: `open` (immediate), `request` (admin approval), or `invite` (invitation only). If **Show group name to non-members** is unticked, the group is effectively invite-only.
- Join requests are reviewed by group admins; request/approval/decline notifications are in-app per user only.
- Non-members cannot open group details or group-owned routes/rides. App admins retain administrative access.
- Group-owned routes/rides are member-restricted for normal users even when their stored visibility is `public`/`open`.
- Route visibility in the UI: `public` or `group`. `private` remains a backend/legacy value.
- Ride visibility: `open`, `group`, `invite_only`.
- Invite-only rides accept explicit invitations; group members still need an invitation.
- Non-members may create invite-only rides only when `ALLOW_NONMEMBER_INVITE_ONLY_RIDES=true`.
- `show_group_name_to_nonmembers` controls whether the group name appears in the All groups list.
- Groups can configure `matrix_room_id` and `matrix_notifications_mode` (`group` / `group_and_open`). Group Matrix posting requires `MATRIX_HOMESERVER_URL`, `MATRIX_USERNAME`, and `MATRIX_PASSWORD`.
- Groups can configure `discord_webhook_url` and `discord_notifications_mode` when `GROUP_DISCORD_NOTIFICATIONS_ENABLED=true`. The webhook is encrypted at rest and visible only to group admins.
- When `GROUP_SYSTEM_NOTIFICATIONS_ENABLED=true` and site-wide Discord/Matrix is configured, group admins can forward eligible group notifications to the site-wide channels.
- Group notification toggles cover ride creation, ride joins, ride changes, ride cancellation, reminders, route comments, and ride comments. When a channel is `group_and_open`, an additional **Open rides** toggle controls whether open ride events are also sent to the group channel.
- Notification toggles are shared across configured group channels: one enabled event sends to every configured group Discord/Matrix channel.

### Email Notifications
- Requires `EMAIL_NOTIFICATIONS_ENABLED=true` and usable mail configuration.
- Profile email preferences are hidden when either condition is false.
- Users choose categories and a digest frequency (`none`, `daily`, `weekly`).
- Category selections control **instant** email only.
- If a digest is enabled, all unread, un-emailed notifications are included in the digest regardless of instant category selections.
- Defaults: only **ride invitations** are enabled; digest is off.
- Instant email and digests can both be enabled.
- Digests exclude read notifications and notifications already emailed instantly.
- Daily digest: 04:00. Weekly digest: Friday 04:00. Configure with `EMAIL_DIGEST_*`.
- `notifications:send-email-digests` runs hourly and sends at most one digest per period.
- Telegram delivery is not implemented.

### Browser Push Notifications
- Requires `PUSH_NOTIFICATIONS_ENABLED=true`. The push options on the profile page are hidden unless this env flag is enabled.
- Generate VAPID keys with `php artisan webpush:vapid` and set `VAPID_SUBJECT`, `VAPID_PUBLIC_KEY`, and `VAPID_PRIVATE_KEY`.
- Users can enable push per category on their profile and subscribe/unsubscribe the current browser/device.
- Push delivery uses the Web Push channel and the `push_subscriptions` table; it follows the same notification categories as email.
- Actual push sending requires valid VAPID configuration; the profile/device subscription endpoint reports when push is not configured.

### Group Ride Versioning & Voting
When the organizer changes **route** or **date**:
1. `group_rides.version` increments
2. Attendees/votes with `ride_version < new_version` are cleared (trigger `clear_attendees_on_version_change`)
3. Notifications are sent to removed attendees to re-confirm

A ride may offer multiple routes (`group_ride_route_options`); attendees vote
(`ride_route_votes`) and the leading route is surfaced.

### GPX Processing
`GpxParser` parses GPX synchronously on upload → extracts track points → computes
distance/elevation → stores PostGIS `LINESTRING` + JSONB. Downloads are regenerated
by `GpxGenerator` as a clean `<rte>` with `<ele>` where known.

### Surface Analysis
`SurfaceAnalyzer` queries Valhalla/OSM for the route geometry and stores a
`surface_breakdown` JSON, `gravel_pct`, `surface_source`, and `surface_analyzed_at`.

### Weather & Air Quality
`WeatherService` / `AirQualityService` (Open-Meteo) produce forecasts for upcoming
rides. They are transient attributes attached to `GroupRide` models in the
controller — **not** database columns.

## Environment Variables

| Variable | Description | Default |
|----------|-------------|---------|
| `APP_ENV` | Environment | `local` |
| `APP_URL` | Base URL (include sub-path if hosted under one) | `http://localhost:8000` |
| `APP_TIMEZONE` | DB clock / application timezone (UTC) | `.env.example`: `UTC` |
| `APP_DEFAULT_TIMEZONE` | Fallback ride timezone (legacy rides, unresolved coords) | `Australia/Melbourne` |
| `MAP_PAGE_ENABLED` | Show `/routes/map` and Map navigation links | `true` |
| `ASSET_URL` / `APP_FORCE_ROOT_URL` | Sub-path hosting for `asset()`/`@vite` | empty / `false` |
| `ADMIN_EMAILS` | Comma-separated admin emails | empty |
| `GROUPS_ENABLED` | Enable user groups | `true` |
| `ANYONE_CAN_CREATE_GROUPS` | Allow authenticated users to create groups; when false only site admins can and must assign first group admin | `true` |
| `GROUP_MATRIX_NOTIFICATIONS_ENABLED` | Show/use per-group Matrix room and notification settings when Matrix is configured | `true` |
| `GROUP_DISCORD_NOTIFICATIONS_ENABLED` | Show/use per-group Discord webhook and notification settings | `false` |
| `GROUP_SYSTEM_NOTIFICATIONS_ENABLED` | Allow groups to forward notifications to site-wide Discord/Matrix | `false` |
| `ALLOW_NONMEMBER_INVITE_ONLY_RIDES` | Allow non-members to create ungrouped invite-only rides | `false` |
| `DB_CONNECTION` | Database driver | `pgsql` |
| `DB_HOST` | Database host | `127.0.0.1` |
| `DB_PORT` | Database port | `5432` |
| `DB_DATABASE` | Database name | `routes` |
| `QUEUE_CONNECTION` | Queue driver | `database` |
| `CACHE_STORE` | Cache driver | `database` |
| `MAIL_*` | Mailer settings (needed only if email delivery is enabled) | `log` |
| `OPEN_METEO_BASE_URL` | Weather API base | Open-Meteo forecast URL |
| `WEATHER_CACHE_TTL` / `WEATHER_FORECAST_DAYS` | Weather caching/forecast window | `1800` / `16` |
| `OPEN_METEO_AIR_QUALITY_URL` | Air quality API base | Open-Meteo air-quality URL |
| `AIR_QUALITY_CACHE_TTL` / `AIR_QUALITY_FORECAST_DAYS` | Air quality caching/window | `1800` / `5` |
| `VALHALLA_BASE_URL` / `VALHALLA_TIMEOUT` | Surface analysis API | `https://valhalla1.openstreetmap.de` / `30` |
| `DISCORD_WEBHOOK_URL` | Global Discord notifications | empty |
| `MATRIX_HOMESERVER_URL` / `MATRIX_USERNAME` / `MATRIX_PASSWORD` | Matrix connection for global and group rooms | empty |
| `MATRIX_ROOM_IDS` | Comma-separated global Matrix room IDs | empty |
| `NOTIFY_OPEN_RIDE_CREATED` / `NOTIFY_OPEN_RIDE_JOINED` / `NOTIFY_OPEN_RIDE_LEFT` | Site-wide open ride notifications | `true` |
| `NOTIFY_OPEN_RIDE_CHANGED` / `NOTIFY_OPEN_RIDE_CANCELLED` / `NOTIFY_OPEN_RIDE_REMINDER` | Site-wide open ride notifications | `true` |
| `NOTIFY_OPEN_ROUTE_COMMENTS` / `NOTIFY_OPEN_RIDE_COMMENTS` | Site-wide open route/ride comment notifications; legacy `NOTIFY_OPEN_COMMENTS` remains a route-comment fallback | `true` |
| `EMAIL_NOTIFICATIONS_ENABLED` | Enable email preference UI and delivery when mail is configured | `false` |
| `EMAIL_DIGEST_DAILY_HOUR` / `EMAIL_DIGEST_WEEKLY_DAY` / `EMAIL_DIGEST_WEEKLY_HOUR` | Digest schedule; default daily 04:00 and Friday 04:00 | `4` / `friday` / `4` |
| `EMAIL_DIGEST_TIMEZONE` | Timezone for digest scheduling | `APP_DEFAULT_TIMEZONE` |
| `PUSH_NOTIFICATIONS_ENABLED` | Show push notification options on profiles and allow push delivery when VAPID is configured | `false` |
| `VAPID_SUBJECT` / `VAPID_PUBLIC_KEY` / `VAPID_PRIVATE_KEY` | Web Push VAPID credentials (`php artisan webpush:vapid`) | empty |

## License

GPL-3.0 License
