# Architecture Document

## Overview
Cycling Routes Web Application - A Laravel 13 application for submitting, discovering, and organizing group rides on cycling routes via GPX upload.

## Tech Stack

| Layer | Technology | Version | Purpose |
|-------|-----------|---------|---------|
| Framework | Laravel | 13.x | Core framework, routing, ORM, auth |
| Database | PostgreSQL | 16+ | Primary data store with PostGIS |
| Extension | PostGIS | 3.4+ | Geospatial queries, geometry storage |
| Frontend | Blade + Alpine.js | 3.x | Server-rendered with reactive components |
| Build | Vite / Tailwind CSS | 5.x / 3.x | Asset bundling and styling |
| Maps | Leaflet.js | 1.9+ | Interactive maps with OSM tiles |
| Auth | Laravel Breeze | 2.x | Authentication scaffolding (blade stack) |
| Queue | Database driver | - | Background notifications, reminders |
| Charts | Chart.js | 4.x | Elevation profiles |
| GPX Parsing | Native SimpleXML | - | Custom parser service |

## System Architecture

```
┌─────────────────────────────────────────────────────────────┐
│                        Browser                              │
│  ┌─────────────┐  ┌─────────────┐  ┌─────────────────────┐  │
│  │  Blade Tpl  │  │  Alpine.js  │  │   Leaflet Map       │  │
│  └──────┬──────┘  └──────┬──────┘  └──────────┬──────────┘  │
└─────────┼────────────────┼─────────────────────┼─────────────┘
          │                │                     │
          ▼                ▼                     ▼
┌─────────────────────────────────────────────────────────────┐
│                      Laravel Application                    │
│  ┌────────────┐ ┌────────────┐ ┌────────────┐ ┌──────────┐  │
│  │ Controllers│ │  Services  │ │  Models    │ │ Policies │  │
│  └────────────┘ └────────────┘ └────────────┘ └──────────┘  │
└─────────────────────────────────────────────────────────────┘
          │                │                     │
          ▼                ▼                     ▼
┌─────────────────────────────────────────────────────────────┐
│                      PostgreSQL + PostGIS                   │
│  ┌────────────┐ ┌────────────┐ ┌────────────┐ ┌──────────┐  │
│  │  Routes    │ │  Features  │ │  Rides     │ │  Users   │  │
│  │  (geometry)│ │            │ │  (version) │ │          │  │
│  └────────────┘ └────────────┘ └────────────┘ └──────────┘  │
└─────────────────────────────────────────────────────────────┘
          │
          ▼
┌─────────────────────────────────────────────────────────────┐
│                      Database Queue                         │
│  ┌────────────────────┐ ┌────────────────────┐              │
│  │ Notifications      │ │  Ride Reminders    │              │
│  └────────────────────┘ └────────────────────┘              │
└─────────────────────────────────────────────────────────────┘
```

## Database Schema

### Core Tables

**users** - Authentication and profiles
- id, name, email, password, timestamps

**routes** - Core route entity with geospatial data
- id, user_id, name, description, gpx_data (JSONB), geometry (LINESTRING, SRID 4326)
- distance_km, elevation_gain_m, estimated_time_min, difficulty, is_public
- gpx_file_path, timestamps

**route_features** - Checkbox-style features (gravel, steep, scenic, etc.)
- id, route_id, feature_type, feature_subtype, description, timestamps

**route_ratings** - 1-5 star ratings (one per user per route)
- id, route_id, user_id, rating (1-5), timestamps

**route_comments** - Threaded comments on routes
- id, route_id, user_id, parent_id (for replies), content, timestamps

**group_rides** - Group ride coordination
- id, route_id, organizer_id, title, description, ride_date
- meeting_point_lat/lng/name, max_participants, status, version
- timestamps
- group_id nullable, visibility `open`/`group`/`invite_only`

**ride_attendees** - Users attending rides (cleared on version change)
- id, group_ride_id, user_id, ride_version, status, note, joined_at

**ride_invitations** - Invite-only ride invitations
- id, group_ride_id, user_id, invited_by, token, accepted_at, declined_at, timestamps

**groups** - User groups/clubs
- id, name, slug, description, created_by, matrix_room_id, matrix_notifications_mode, discord_webhook_url (encrypted), discord_notifications_mode, show_group_name_to_nonmembers, join_policy, include_in_system_notifications, timestamps

**group_members** - Membership + role
- id, group_id, user_id, role_id (not null), joined_at, timestamps; unique(group_id,user_id); multiple groups per user

**group_invitations** - Existing-user group invitations
- id, group_id, user_id, role_id (not null), invited_by, token, expires_at, accepted_at, declined_at, timestamps

**group_join_requests** - Requests to join groups
- id, group_id, user_id, status pending/approved/declined, message, reviewed_by, reviewed_at, timestamps

**group_notification_settings** - Per-group event toggles
- id, group_id, event, enabled, timestamps; unique(group_id,event)
- events: ride_created, ride_joined, ride_changed, ride_cancelled, ride_reminder, route_comments, ride_comments, open_rides

**user_email_notification_preferences** - Per-user email categories
- id, user_id, category, enabled, timestamps; unique(user_id,category)

**email_digest_logs** - Sent digest periods
- id, user_id, period_start, period_end, notification_count, sent_at, timestamps; unique(user_id,period_start,period_end)

Email-related columns:
- `users.email_digest_frequency`: none/daily/weekly
- `users.email_digest_last_sent_at`
- `notifications.emailed_at`: set after instant email delivery; digest excludes it

**user_push_notification_preferences** - Per-user browser push categories
- id, user_id, category, enabled, timestamps; unique(user_id,category)

**push_subscriptions** - Browser/device Web Push subscriptions (webpush package)
- id, subscribable morph, endpoint, public_key, auth_token, contentEncoding, timestamps

Push-related columns:
- `users.push_notifications`: master browser-push opt-in (profile option shown only when `PUSH_NOTIFICATIONS_ENABLED=true`)

**roles** / **permissions** / **role_permissions** / **user_roles** / **group_permissions** - RBAC
- app roles `app_admin`, `user`; group roles `member`, `admin`
- group permissions `allow_route_comments`, `allow_ride_comments`, `allow_route_ratings`, `allow_group_ride_creation`, `allow_group_route_creation`
- `group_permissions` references `permission_id` + `allowed`

Route visibility:
- `routes.visibility` `public`/`private`/`group`; `is_public` kept synchronized; `routes.group_id` nullable
- UI supports `public` and `group`; `private` is legacy/backend
- Group-owned routes are member-restricted for normal users

Ride visibility:
- `group_rides.visibility` `open`/`group`/`invite_only`; `group_rides.group_id` nullable
- Group-owned rides are member-restricted for normal users
- Invite-only rides require `ride_invitations`

### Indexes
- GIST index on routes.geometry for spatial queries
- B-tree indexes on foreign keys and frequently queried columns
- Unique constraints on (route_id, user_id) for ratings and attendees

## Key Design Patterns

### 1. GPX Processing Pipeline
```
Upload → Validation → Parse (GpxParser service) → Compute Stats → Store Geometry + JSONB
```
- Parsed synchronously in the request by `App\Services\GpxParser`
- Parser extracts: track points, elevation, waypoints, bounds
- Computes: distance (Haversine), elevation gain (positive deltas)
- Stores: PostGIS LINESTRING for spatial queries, JSONB for full fidelity

### 2. Group Ride Versioning
```
Ride Created (v1) → Users Join (stored with v1)
     │
     ├─ Route/Date Changed → version++ (v2) → DELETE attendees WHERE ride_version < v2 → Notify
     │
     └─ No Changes → Attendees persist
```
- Atomic version increment on critical field changes
- Cascade delete old attendees via DB trigger or application logic
- Notification dispatched to removed attendees

### 3. Feature Marking (Checkbox Approach)
- Predefined feature types: gravel, steep, technical, scenic, road, water, cafe, shop, custom
- Stored as route_features rows linked to route
- Displayed as badges on cards and detail pages
- Filterable in route list

### 4. Authorization Policies
- `AppPermissions` defines permission slugs.
- `GroupPermissionService` resolves:
  - app admin
  - `user_roles` + `role_permissions`
  - `group_members.role_id` + `role_permissions`
  - `group_permissions.allowed`
  - `GROUPS_ENABLED`
  - structural membership/visibility checks
- RoutePolicy: owner/group admin edit/delete; group routes require `route.view`; comments/ratings require group toggles and permissions; ungrouped open routes keep baseline access
- RidePolicy: organizer/group admin edit/delete; grouped rides require `group_ride.view`; joining uses `group_ride.join`; comments use `RideCommentPolicy`; app admin can manage
- CommentPolicy / RideCommentPolicy: author/app admin/group admin; visibility checked before edit/delete; group toggles and permissions gate creation
- GroupPolicy: `group.view/update/delete`, `group.members.manage`, `group.roles.manage`, `group.invitations.manage`, `group.settings.update`, `group.matrix.update`
- GroupMemberPolicy / GroupInvitationPolicy / RideInvitationPolicy; join policy `open`/`request`/`invite`, with hidden group names forcing invite-only
- `GROUPS_ENABLED`, `ANYONE_CAN_CREATE_GROUPS`, `ALLOW_NONMEMBER_INVITE_ONLY_RIDES`
- `matrix_notifications_mode` `group` / `group_and_open`
- `discord_notifications_mode` `group` / `group_and_open`; `GROUP_DISCORD_NOTIFICATIONS_ENABLED`
- `include_in_system_notifications`; `GROUP_SYSTEM_NOTIFICATIONS_ENABLED`
- Group page access is member/admin only; pending invitations are admin-only, with a separate My invitations page for invitees

### 5. Card Map Thumbnails in Hidden Containers
- The routes index renders a Leaflet map per route card; both the card grid and list are `x-cloak`/`x-show` toggled on the shared `viewMode` store
- Maps created while their container is hidden get a zero-size pane: `fitBounds` locks a max-extreme zoom and tiles only fill a corner
- `singleRouteMap.refreshMap()` re-measures (`invalidateSize()`) and re-fits the route bounds once the container has real dimensions (polled via `offsetWidth`/`offsetHeight`), then again on every layout toggle
- Alpine roots: views that rely on `x-show`/`x-cloak` must sit under an `x-data` element — plain containers are skipped by Alpine's tree walk, leaving `x-cloak` applied

### 6. Weather Forecasts
- Upcoming group rides show a forecast for their **start time and location**
- `App\Services\WeatherService` resolves the location from the meeting point, falling back to the route start (`ST_StartPoint(geometry)`)
- All rides on a page are batched into a single Open-Meteo request; results are cached per location + hour (`WEATHER_CACHE_TTL`, default 30 min)
- Forecast horizon is `WEATHER_FORECAST_DAYS` (default 16); past rides and rides beyond the horizon show no weather
- UV index is included from the same Open-Meteo forecast API (`uv_index`, labelled Low→Extreme)
- Air quality (US AQI, European AQI fallback, PM2.5/PM10) comes from the **separate** Open-Meteo Air Quality API (`OPEN_METEO_AIR_QUALITY_URL`) via `App\Services\AirQualityService`; the CAMS data behind it only spans ~5 days (`AIR_QUALITY_FORECAST_DAYS`, default 5; request clamped to ≤7), so rides further out show no AQI
- Rendered as a compact badge on ride cards and a panel on the ride detail page (condition, temperature, rain chance, wind, UV index, air quality); API failures degrade silently

## API Routes Structure

| Method | URI | Controller | Name |
|--------|-----|------------|------|
| GET | / | redirect → rides.index | - |
| GET | /dashboard | redirect → rides.index | dashboard |
| GET | /routes | RouteController@index | routes.index |
| GET | /routes/map | RouteController@map | routes.map |
| GET | /routes/create | RouteController@create | routes.create |
| POST | /routes | RouteController@store | routes.store |
| GET | /routes/{route} | RouteController@show | routes.show |
| GET | /routes/{route}/download | RouteController@download | routes.download |
| GET | /routes/{route}/edit | RouteController@edit | routes.edit |
| PUT | /routes/{route} | RouteController@update | routes.update |
| DELETE | /routes/{route} | RouteController@destroy | routes.destroy |
| POST | /routes/{route}/rate | RatingController@store | routes.rate |
| POST | /routes/{route}/comments | CommentController@store | routes.comments.store |
| PUT | /comments/{comment} | CommentController@update | comments.update |
| DELETE | /comments/{comment} | CommentController@destroy | comments.destroy |
| POST | /routes/{route}/features | FeatureController@store | routes.features.store |
| DELETE | /features/{feature} | FeatureController@destroy | features.destroy |
| GET | /rides | RideController@index | rides.index |
| GET | /rides/create | RideController@create | rides.create |
| POST | /rides | RideController@store | rides.store |
| GET | /rides/{ride} | RideController@show | rides.show |
| GET | /rides/{ride}/edit | RideController@edit | rides.edit |
| PUT | /rides/{ride} | RideController@update | rides.update |
| DELETE | /rides/{ride} | RideController@destroy | rides.destroy |
| POST | /rides/{ride}/join | RideAttendeeController@join | rides.join |
| DELETE | /rides/{ride}/leave | RideAttendeeController@leave | rides.leave |
| GET | /rides/{ride}/attendee-status | RideAttendeeController@status | rides.attendee.status |
| GET | /notifications | NotificationController@index | notifications.index |
| POST | /notifications/{notification}/read | NotificationController@markAsRead | notifications.read |
| POST | /notifications/read-all | NotificationController@markAllAsRead | notifications.read-all |
| GET | /push/vapid-public-key | PushSubscriptionController@vapidPublicKey | push.vapid-public-key |
| POST | /push-subscriptions | PushSubscriptionController@store | push-subscriptions.store |
| DELETE | /push-subscriptions | PushSubscriptionController@destroy | push-subscriptions.destroy |
| POST | /api/routes/parse-gpx | GpxController@parse | api.routes.parse-gpx |

## Frontend Components

### Blade Layouts
- `layouts.app` - Main layout with navigation, flash messages
- `layouts.map` - Full-screen map layout for /routes/map

### Alpine.js Components
- `route-filters` - Route filter sidebar (distance, elevation, difficulty, features); all features selected by default
- `route-map` - Leaflet map with route layers, feature markers
- `route-map` (single) / `routeMap` - Ride detail map rendering route geometry and meeting-point marker; also renders card thumbnails on the routes index
- `viewMode` (store) - Shared card/list layout preference, persisted in the `routes_view_mode` cookie and read at Alpine startup
- `elevation-chart` - Chart.js elevation profile
- `meeting-point-picker` - Click-to-set meeting point with Nominatim reverse geocoding (name lookup only fills an empty field)
- `route-select` - Create-ride route dropdown that seeds the meeting point from the route start
- `ride-join` - Join/leave button with version awareness
- `notification-bell` - In-app notification dropdown

### Leaflet Map Layers
- Base: OpenStreetMap tiles
- Overlay: Route lines (color by difficulty)
- Markers: Feature points (icons by type), meeting points
- Popup: Route summary on click

## Notifications & Scheduling

| Notification | Trigger | Purpose |
|--------------|---------|---------|
| RideJoined | Attendee joins | Notify the ride organizer |
| RideChanged | Ride updated | Notify attendees when route/date version increments |
| RideCancelled | Ride deleted ("Cancel Ride") | Notify confirmed current-version attendees (excluding organizer) before the ride is removed |
| NewComment / CommentReply | Route comment posted | Notify route owner / parent commenter |
| NewRideComment / RideCommentReply | Ride comment posted | Notify ride organizer / parent commenter |
| RideReminder | Scheduled (hourly) | Notify attendees within `RIDE_REMINDER_HOURS` before a ride |
| GroupInvitationSent | Group admin invites existing user | Notify invited user |
| RideInvited | Organizer/group admin invites user | Notify invited user |
| GroupJoinRequested | User requests to join group | Notify group admins in-app |
| GroupJoinRequestApproved / Declined | Admin reviews request | Notify requester in-app |

Global Discord/Matrix broadcasts are sent only for open/public events. In-app targeted notifications remain. Groups can configure `matrix_room_id` + `matrix_notifications_mode=group|group_and_open` and/or `discord_webhook_url` + `discord_notifications_mode=group|group_and_open`. `group_notification_settings` toggles individual events; `open_rides` applies only when a channel mode is `group_and_open`. `GROUP_DISCORD_NOTIFICATIONS_ENABLED` gates group Discord settings; `GROUP_SYSTEM_NOTIFICATIONS_ENABLED` gates forwarding group events to site-wide channels.

Notifications are delivered in-app and processed through the database queue (`QUEUE_CONNECTION=database`). Optional browser push uses `PushNotificationService` (gated by `PUSH_NOTIFICATIONS_ENABLED` + VAPID keys, per-user/category preferences) via the Web Push channel. Optional email uses `EmailNotificationService` (global gate + mail configuration + per-user category preferences) with instant delivery and daily/weekly digests (`notifications:send-email-digests`). GPX parsing is performed synchronously by the `GpxParser` service.

Past `planned`/`confirmed` group rides are auto-marked `completed` by the scheduled `rides:mark-past-completed` command (`routes/console.php`, hourly); cancelled rides are left untouched.

## Security Considerations

- CSRF protection on all forms (Laravel default)
- SQL injection prevention via Eloquent parameter binding
- XSS prevention via Blade {{ }} escaping
- File upload validation: MIME type, size limit (10MB), GPX extension
- Rate limiting on auth routes
- Policy-based authorization on all mutating actions

## Performance Optimizations

- Eager loading relationships (with() on queries)
- Database indexes on all foreign keys and filter columns
- PostGIS spatial index for "nearby routes" queries
- Database cache for route list with filters
- Per-location/hour cache for Open-Meteo weather forecasts (batched per page)
- Pagination (15 per page) on all list views
- Queue notifications so requests stay responsive

## Deployment Requirements

- PHP 8.3+
- PostgreSQL 16+ with PostGIS 3.4+
- Composer 2+
- Node.js 18 (for Vite 5 asset compilation)
- Web server: Nginx + PHP-FPM or Apache + mod_php
- SSL certificate (Let's Encrypt recommended)

## Future Extensibility (v2+)

- Recurring rides (RRULE support)
- Route collections/folders
- GPX export with features embedded
- Strava/Komoot import
- Club/team functionality
- Ride photo uploads
- Mobile app (React Native / Flutter) sharing API