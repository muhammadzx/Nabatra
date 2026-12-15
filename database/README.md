# Revised ERD and MySQL

The revised ERD is implemented by the five domain migrations in this directory and by the 20 Eloquent models in `app/Models`. The database uses snake_case table names. The 20 domain tables have 54 foreign keys. Supporting tables store Laravel sessions and cache, and `uploaded_files` stores attachment contents.

## Local database

The application uses the Laravel `mysql` driver and a new database named `jordan_tourism_v84`. The local setup was verified against the XAMPP MariaDB 10.4.32 server on port 3306. For another MySQL installation, create the schema and set the connection credentials in the project's `.env`.

```sql
CREATE DATABASE jordan_tourism_v84 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

```text
php artisan config:clear
php artisan migrate
php artisan migrate:status
```

Run `php artisan db:seed --class=CatalogSeeder` to load the project's example catalog into MySQL. The identity migration upgrades the existing Laravel users table in place. The storage migrations copy unexpired file sessions and existing uploads from the configured Laravel disks. Set `SESSION_DRIVER=database` and `CACHE_STORE=database` when upgrading an existing `.env`.

## Storage model

- `bookings` contains orders and booking records. `record_type` distinguishes them, `parent_id` groups booking records under an order, and `replacement_for_id` permits one replacement per booking.
- `transactions` contains payments, refunds, earnings, fees, compensation, objections and adjustments. Its `parent_id` records links to earlier transactions and its `booking_id` can point to an order or an individual booking.
- Foreign-key nullability follows the ERD's optional relationship cardinalities. The FK columns in the ERD are backed by database constraints. Deletes are restricted to preserve references. The ERD's `is_deleted` fields are boolean flags with a false default, not Laravel's timestamp-based soft delete column.
- ERD enums that list values use those exact values. For unnamed enum values, the migrations use the project's current vocabulary as a starting point. Status values and interest names are stored as lowercase strings. JOD amounts use three decimal places and coordinates use seven.
- Blade forms now use Laravel controllers to read and write these tables. Payment scenarios are tested locally and their results are written to the transaction ledger.

## Verification

### 30-day local demo

Run `php artisan db:seed --class=ResetDemoDatabaseSeeder` to replace the data in the local `jordan_tourism_v84` database. The reset includes sessions, uploads and queue fixtures, and preserves the migration history. The fixtures cover the 30 calendar days starting on the day the seeder runs in Jordan. A small amount of booking history demonstrates completed bookings, objections and settled payouts. User identities, reservations, payments and application documents are synthetic. Image sources are listed on the site's Credits page.

To load the same dataset into an already migrated, empty database, run `php artisan db:seed --class=DemoMonthSeeder`. Three fixed local accounts are declared in `DemoMonthSeeder::ACCOUNTS`. Other users have randomized credentials. The example queue uses `demo-fixtures` and the authentication fixtures are expired.

The coverage fixtures link ten destinations to ten bookable shuttles. Each shuttle has ten dated availability records and ten confirmed bookings linked to trips, travelers, vehicles and payment records. Run `php artisan db:seed --class=DemoCoverageSeeder` to add these fixtures to an existing monthly demo. Repeating this command preserves the records already added.

The monthly demo also gives every coverage destination a bookable guide and restaurant. Run `php artisan db:seed --class=RegionalServiceSeeder` to fill any of these catalog gaps in an existing coverage dataset.

The national heritage expansion covers all 12 governorates. Run `php artisan db:seed --class=NationalHeritageSeeder` against an existing local demo to add the published archaeological sites and six types of bookable sample offerings without deleting existing records. Site references are stored with each destination. The service operators, prices and availability are demo fixtures.

Run `php artisan test --filter=DemoMonthSeederTest` to verify the dataset in an isolated in-memory database.

Run `php artisan db:seed --class=LinkedExampleSeeder` to load ten linked demo scenarios across the domain tables. Rerunning the seeder preserves existing records and reuses its demo records.

Run `php artisan test --filter=CommerceSchemaTest` for the in-memory test. To run the same test against the configured, migrated MySQL database in PowerShell:

```powershell
$env:JORDAN_TEST_MYSQL = '1'
php artisan test --filter=CommerceSchemaTest
Remove-Item Env:JORDAN_TEST_MYSQL
```

The integration test uses rolled-back inserts. It verifies schema coverage, provider and destination links, order and booking hierarchy, replacement uniqueness, and transaction parentage.
