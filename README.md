# SlotBook

A booking API for appointment-based businesses that can never double-book a slot.

[![CI](https://github.com/hamzashafqat123/slotbook/actions/workflows/ci.yml/badge.svg)](https://github.com/hamzashafqat123/slotbook/actions/workflows/ci.yml) [![License: MIT](https://img.shields.io/badge/License-MIT-0e4f4a.svg)](LICENSE)

![SlotBook demo page](docs/screenshot.png)

## What it does

- Computes free appointment slots for a date range in the business's own timezone. It respects opening hours per weekday, slot length, buffers between appointments, the booking window, closed days and times already in the past.
- Takes public bookings (no account needed) and guarantees that concurrent requests for the same slot produce exactly one booking. The rest get `409 Conflict`.
- Makes retries safe with an `Idempotency-Key` header: a repeated request replays the first response instead of booking again.
- Queues a confirmation email, sends a reminder 24 hours before the appointment from a scheduled command, and lets customers cancel through an unguessable link with no login.
- Gives business admins a token-authenticated API (Laravel Sanctum) to manage services, opening hours and settings, and to see and confirm bookings.

## Why it's interesting

- **Double booking is prevented in three layers, not one.** Inside a transaction the calendar owner's row is locked (`SELECT ... FOR UPDATE` on PostgreSQL; on SQLite, a no-op `UPDATE` that takes the write lock first). Overlapping bookings plus buffers are then re-read and re-validated. As a last line of defence, a partial unique index on `(business, staff lane, start_at) WHERE status <> 'cancelled'` rejects anything that slips through, and that violation is mapped to 409.
- **The concurrency test is real.** `ConcurrentBookingTest` starts six separate PHP processes. Each boots the app, waits at a shared time barrier, then POSTs the same slot to the same SQLite file. The test asserts exactly one `201` and five `409`s, or two `201`s when two staff members can take the slot.
- **Availability is a pure function.** `AvailabilityService` has no database, no framework and no clock: "now" is passed in. That makes DST and timezone edge cases easy to unit test with fixed times: spring-forward, fall-back, a DST jump inside opening hours, and Auckland dates that fall on the previous UTC day.
- **Times are stored in UTC and computed locally.** Opening hours are wall-clock times in the business timezone. Each day's open and close times are converted to UTC separately, and slots step in absolute time, so a DST change never creates a duplicate or non-existent slot.
- **Errors are consistent.** Every API error, including validation, 401, 404, 409 and 429, is RFC 7807 `application/problem+json` with `type`, `title`, `status`, `detail` and `instance`.

## Architecture

```mermaid
flowchart LR
    Client[Demo page / API client] -->|HTTP JSON| MW[Middleware<br/>throttle · Sanctum · Idempotency-Key]
    MW --> C[Controllers<br/>Form Requests · API Resources]
    C --> BS[BookingService<br/>transaction + lock + re-check]
    C --> AF[AvailabilityFinder<br/>loads hours + busy intervals]
    BS --> AS[AvailabilityService<br/>pure PHP, no I/O]
    AF --> AS
    BS --> DB[(SQLite locally<br/>PostgreSQL in Docker)]
    AF --> DB
    BS -->|after commit| Q[[Queue: database]]
    Sched[Scheduler<br/>bookings:send-reminders] --> Q
    Q --> Mail[Mail: log driver]
```

- **HTTP layer** (`app/Http`): thin controllers, Form Request validation, API Resources for output, a problem+json renderer, and the idempotency middleware.
- **Application services** (`app/Services`): `BookingService` is the only code that writes bookings. `AvailabilityFinder` turns Eloquent data into plain domain inputs.
- **Domain** (`app/Domain/Availability`): `AvailabilityService`, `Schedule`, `Interval` and `Slot` are immutable value objects with no framework dependencies.
- **Data**: Eloquent models, migrations including the partial unique index, and a seeder for the demo salon.
- A "lane" is one independent calendar: one per staff member who performs a service, or lane 0 (a shared calendar) for services with no staff, such as one nail station.

## Tech stack

PHP 8.3 · Laravel 13 · Laravel Sanctum (API tokens) · dedoc/scramble (OpenAPI 3.1 and docs UI) · SQLite (local and tests) / PostgreSQL 16 (Docker) · database queue and scheduler · PHPUnit 12 · Laravel Pint · Docker and GitHub Actions.

## API overview

All endpoints are under `/api/v1`. Interactive docs: **`/docs/api`** (OpenAPI JSON at `/docs/api.json`).

| Method | Path | Purpose |
|---|---|---|
| GET | `/businesses/{slug}` | Public business profile: settings, hours, active services, staff |
| GET | `/businesses/{slug}/availability?service_id&from&to&staff_member_id` | Free slots between two local dates (up to 31 days) |
| POST | `/bookings` | Book a slot (`Idempotency-Key` supported). 201, 409 if taken, 422 if not a bookable time |
| GET | `/bookings/manage/{token}` | View a booking by its cancellation token |
| POST | `/bookings/manage/{token}/cancel` | Cancel by token. Frees the slot immediately |
| POST | `/auth/tokens` | Exchange admin email and password for a Sanctum bearer token |
| DELETE | `/auth/tokens/current` | Revoke the current token |
| GET / PATCH | `/admin/business` | View or update settings (timezone, slot length, buffer, window, auto-confirm) |
| PUT | `/admin/business/opening-hours` | Replace the weekly opening hours |
| GET / POST | `/admin/services` | List or create services (with assigned staff) |
| PATCH / DELETE | `/admin/services/{id}` | Update or deactivate a service |
| GET | `/admin/bookings?date&status` | Bookings on a local date |
| PATCH | `/admin/bookings/{id}` | Confirm a pending booking or cancel one |

Rate limits: public reads 120/min per IP, public writes (booking, cancel) 10/min per IP, login 5/min per email and IP. All are configurable in `.env`.

## Run locally

Requires PHP 8.3+ with `pdo_sqlite`, `mbstring`, `intl` and `fileinfo`, plus Composer. Run these in PowerShell from the project folder:

```powershell
composer install
Copy-Item .env.example .env
php artisan key:generate
New-Item -ItemType File database\database.sqlite -Force | Out-Null
php artisan migrate:fresh --seed
php artisan serve --port=8301
```

- Demo page: http://127.0.0.1:8301/
- API docs: http://127.0.0.1:8301/docs/api
- Demo admin (seeded, demo mode only): `admin@glow-studio.test` / `password`

Optional, in a second terminal each:

```powershell
php artisan queue:work       # sends queued emails (they are written to storage\logs\laravel.log)
php artisan schedule:work    # runs bookings:send-reminders every 15 minutes
```

## Run tests

```powershell
php artisan test             # 74 tests: unit + feature, fully offline
vendor\bin\pint --test       # code style
```

Coverage by area: availability edge cases (timezones, DST, buffers, closed days, past slots, booking window, multiple staff), booking rules, multi-process double-booking prevention, idempotency, Sanctum auth and tenant isolation, cancellation tokens, the reminder command and its schedule, problem+json errors, rate limiting, the demo page and the OpenAPI document.

## Run with Docker

```powershell
$env:APP_KEY = php artisan key:generate --show
docker compose up --build
```

This starts the web app on http://localhost:8301 (Apache + PHP 8.3, migrates and seeds on first start), a queue worker, the scheduler and PostgreSQL 16. Locally, the same code runs on SQLite. The switch is `DB_CONNECTION=pgsql` in `docker-compose.yml`.

## Project structure

```
app/
  Domain/Availability/      AvailabilityService (pure), Schedule, Interval, Slot
  Services/                 BookingService (race-safe writes), AvailabilityFinder, NewBooking
  Http/
    Controllers/Api/        public + Admin controllers
    Requests/               Form Request validation
    Resources/              API Resources (JSON shape)
    Middleware/             EnsureIdempotency
    Problem.php             RFC 7807 error rendering
  Exceptions/               domain errors mapped to 409 / 422 / 400
  Models/                   Business, OpeningHour, Service, StaffMember, Booking, IdempotencyKey, User
  Notifications/            BookingConfirmation, BookingReminder (queued mail)
  Console/Commands/         SendBookingReminders
database/                   migrations (incl. partial unique index), factories, seeder
resources/views/demo.blade.php   single-page demo (plain JS, no build step)
routes/                     api.php, web.php, console.php (schedule)
tests/Unit/                 AvailabilityService tests (fixed clock, no DB)
tests/Feature/              HTTP, concurrency, idempotency, auth, reminders
tests/Support/              child process used by the concurrency test
docker/, Dockerfile, docker-compose.yml, .github/workflows/ci.yml
```

## What I'd add next

- Staff-level working hours and time off (today hours are per business; staff only add parallel lanes).
- Store a hash of the cancellation token instead of the raw value, and send the link as a signed, expiring URL.
- A cancellation notification to the customer and a daily digest for the business.
- Webhooks for booking events, and iCal feeds per staff member.
- Run the concurrency test against PostgreSQL in CI (a service container) as well as SQLite.

---

Hamza Shafqat · https://hamza-shafqat.pages.dev
