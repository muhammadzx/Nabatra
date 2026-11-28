# Jordan Smart Tourism Platform

Laravel 12 and Blade serve the Jordan Landing V4 design and the application workspaces. MySQL stores the catalog, accounts, trips, availability, bookings, financial records and community activity. The backend uses the 20 tables in the revised ERD.

## Run locally

Requirements are PHP 8.2+, Composer, PDO MySQL and a MySQL-compatible server. The workspace uses XAMPP on port 3306 with the database `jordan_tourism_v84`. See [database setup and ERD](database/README.md) for a new installation.

```powershell
composer install
if (!(Test-Path .env)) {
    Copy-Item .env.example .env
    php artisan key:generate
}
php artisan migrate
php artisan db:seed --class=CatalogSeeder
php artisan serve --host=127.0.0.1 --port=8765
```

Use `php artisan key:generate` when setting up a new application key. Keep the current key for an existing installation. Open [http://127.0.0.1:8765](http://127.0.0.1:8765). The catalog seeder adds the example destinations, services, resources, schedules and community posts. It can be rerun without overwriting their edited fields.

Register a traveler account at `/account/register`. To create an administrator securely, run `php artisan jordan:admin your-email@example.com` and set the password at the private prompt. A traveler can apply at `/provider/apply`. An administrator reviews that application before the provider workspace becomes available.

## Workflows and routes

| Area | Routes and behavior |
| --- | --- |
| Home and catalog | `/`, `/destinations`, `/destinations/{id}`, `/marketplace`, `/marketplace/{id}`, `/credits`. The catalog, recommendations and public reviews read from MySQL. |
| Accounts | `/account/login`, `/account/register`, `/account/forgot` and signed reset links. Laravel authenticates against hashed passwords and enforces account status and role. |
| Planning | `/planner`, `/planner/{id}`. Add, edit, replace, reorder or remove items. Guest trips are stored in the database and attach to the traveler at sign-in. The guided planner generates a suggested itinerary from the catalog. |
| Checkout | `/checkout/service`, `/checkout/trip/{id}`, `/checkout/{booking}`, `/checkout/{booking}?view=invoice`. Transactions confirm the entire checkout together, retry safely with an idempotency key, and recheck availability under a provider lock. |
| Traveler account | `/account/{tab}` for bookings, trips, invoices, payments, refunds, objections, favorites, posts, notifications and settings. |
| Community | `/community`, `/community/{id}` for conversations, nested replies, image attachments and reactions. Promotions require an approved provider and administrator moderation. |
| Provider | `/provider/apply`, `/provider/{tab}` for applications, services, resources, coverage, recurring or specific-date availability, bookings, reviews, wallet and notifications. |
| Admin | `/admin/{tab}` for account status, provider applications, categories, commission, destinations, services, orders, payments, refunds, settlements, compensation, objections and moderation. |

## Operations

- Set `GEMINI_API_KEY` in the server's `.env` to enable Gemini for guided itineraries, and run `php artisan config:clear` after changing it locally. The optional `GEMINI_MODEL` defaults to `gemini-3.8-flash`. Guided planning sends trip preferences and catalog options to Gemini. Laravel checks the suggested services against local availability and pricing, and uses local rules when Gemini is unavailable.

- Local password recovery uses Laravel's `log` mailer. Configure a delivery mailer and the correct `APP_URL` before using recovery outside local development. Signed reset links expire after 30 minutes and become invalid after the password changes.
- Uploaded destination and community images, application licenses and objection evidence are stored in MySQL. Private attachments are downloaded through authorized routes.
- Laravel stores sign-in sessions, guest trip access and cache entries in MySQL.
- Payment approval and decline are test scenarios. Orders and financial ledger entries persist in MySQL. No banking or card details are required.
- Configure Laravel's scheduler to run every minute. `jordan:settle` runs every five minutes under the scheduler and can be run directly with `php artisan jordan:settle`. It completes ended bookings, settles eligible earnings, and recovers provider compensation liabilities from later earnings. Submitted objections freeze the corresponding settlement.
- Older browser demo data is outside this database. The browser now submits forms to Laravel and uses JavaScript for presentation only.

## Tests

```powershell
php artisan test
$env:JORDAN_TEST_MYSQL = '1'
php artisan test --filter='PlatformRoutesTest|CommerceSchemaTest'
Remove-Item Env:JORDAN_TEST_MYSQL
```

The first command uses isolated in-memory SQLite. The second runs the same integration flows against the configured MySQL connection using rolled-back inserts. The suite covers guest transfer, real login, atomic checkout, decline and retry, authorization, rescheduling, the cancellation boundary, compensation recovery, objections, provider approval and dashboards. The browser tests use a seeded local server and Playwright. Run `node tests/browser-smoke.cjs` with Playwright available. `JORDAN_PLAYWRIGHT` and `JORDAN_CHROMIUM` can point to the bundled desktop runtime.

Photos and software licenses are listed at `/credits`. The interface is in English. Core Web Vitals and full WCAG conformance were outside this verification.
