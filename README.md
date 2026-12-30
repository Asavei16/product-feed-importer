# Product Feed Importer 2.0 – PHP Backend & Full-Stack Dashboard

A PHP 8.4 application for importing and synchronizing supplier product feeds (CSV/XML) into MySQL. Features include a REST API, authentication, product validation, SKU-based upsert, dry-run imports, a web dashboard, Docker, PHPUnit tests and GitHub Actions CI.

## Features

- Import product feeds from CSV and XML.
- Validate product data before writing to the database.
- Insert new products and update existing products by SKU (upsert).
- Run a dry-run to preview an import without changing product records.
- Browse products with pagination and search.
- View dashboard statistics and import history.
- Upload CSV/XML files through the dashboard.
- Persist uploaded feed files in `storage/uploads`.
- REST API protected by Bearer-token authentication for import operations.
- Dashboard authentication using a password stored in the environment.
- Session-based dashboard access and CSRF protection.
- Docker Compose environment with PHP and MySQL.
- PHPUnit test suite and GitHub Actions CI.

## Tech stack

- PHP 8.4
- MySQL 8.4
- Composer
- PHPUnit 12
- Docker / Docker Compose
- Vanilla HTML, CSS and JavaScript (Fetch API)

## Screenshots

### Dashboard
![Dashboard](docs/screenshots/01-dashboard.png)

### Products
![Products](docs/screenshots/02-products.png)

### Feed Import
![Import](docs/screenshots/03-import.png)

### Import History
![Import History](docs/screenshots/04-import-history.png)

### Login
![Login](docs/screenshots/05-login.png)

## Requirements

For the Docker setup:
- Docker Desktop with Docker Compose.

For running PHP commands locally:
- PHP 8.4 with the required extensions.
- Composer 2.x.

## Configuration

1. Clone the repository and open its directory.
2. Create your local environment file:

   ```powershell
   Copy-Item .env.example .env
   ```

3. Edit `.env` and set strong, unique values for the database credentials, dashboard password, and API token. Do not commit `.env` or share its contents.

The environment configuration includes the following variables (the exact defaults are defined in `.env.example`):

- `DB_HOST` — database hostname used by the PHP application. In Docker Compose this is normally the database service name.
- `DB_PORT` — database port inside the Docker network (normally `3306`).
- `DB_DATABASE` — application database name.
- `DB_USERNAME` / `DB_PASSWORD` — application database credentials.
- `DB_ROOT_PASSWORD` — MySQL root password used for database administration.
- `DASHBOARD_PASSWORD` — password used to sign in to the web dashboard.
- `IMPORT_API_TOKEN` — Bearer token required by the protected import API endpoint.

Never paste the output of `docker compose config` into public issues or chats: it may expand and display environment secrets.

## Start the application with Docker

From the project root:

```powershell
docker compose up -d --build
```

Check container status:

```powershell
docker compose ps
```

The application is exposed at:

- Dashboard: <http://localhost:8000/>
- API health check: <http://localhost:8000/api/health>

Stop the containers:

```powershell
docker compose down
```

The database and uploaded files are stored using Docker volumes. `docker compose down` does not remove named volumes. Do not use `docker compose down -v` unless you intentionally want to delete persistent data.

## Dashboard

1. Open <http://localhost:8000/>.
2. Sign in using the dashboard password configured as `DASHBOARD_PASSWORD` in `.env`.
3. Review the dashboard statistics and product/import sections.
4. Select a CSV or XML feed and upload it.
5. Run **Dry Run** first. Review the result and validation errors.
6. If the preview is correct, run the real import.
7. Check the products table, search/pagination, and import history.

Uploaded files are stored under `storage/uploads` and are intended to persist across application container recreation through the configured Docker volume.

## CSV feed format

The CSV file must contain these column headers:

```csv
sku,name,price,stock
```

Header matching is case-insensitive and ignores surrounding whitespace. The columns may be reordered. Each product row should contain:

- `sku` — non-empty product identifier.
- `name` — non-empty product name.
- `price` — numeric value greater than or equal to zero.
- `stock` — integer value greater than or equal to zero.

Example:

```csv
sku,name,price,stock
TEST-DASH-001,Wireless Mouse,99.99,25
TEST-DASH-002,Mechanical Keyboard,249.50,12
```

A ready-to-use sample feed is provided as `sample-data/dashboard-test-products.csv` (also available separately as a download alongside this README).

## XML feed format

XML feeds use the same product fields. Products can be represented as `<product>` elements inside a `<products>` root:

```xml
<?xml version="1.0" encoding="UTF-8"?>
<products>
    <product>
        <sku>TEST-DASH-001</sku>
        <name>Wireless Mouse</name>
        <price>99.99</price>
        <stock>25</stock>
    </product>
</products>
```

## REST API

Base URL: `http://localhost:8000`

| Method | Endpoint | Description | Authentication |
|---|---|---|---|
| `GET` | `/api/health` | Health check | No |
| `GET` | `/api/products` | List products (supports pagination and search) | No |
| `GET` | `/api/products/{sku}` | Get a product by SKU | No |
| `GET` | `/api/imports` | List import history | No |
| `POST` | `/api/import` | Import a feed | Bearer token |

### List products

```powershell
Invoke-RestMethod "http://localhost:8000/api/products?page=1&limit=10"
```

Search products:

```powershell
Invoke-RestMethod "http://localhost:8000/api/products?search=mouse&page=1&limit=10"
```

Get one product:

```powershell
Invoke-RestMethod "http://localhost:8000/api/products/TEST-DASH-001"
```

### Import through the API

The import endpoint requires:

```http
Authorization: Bearer YOUR_IMPORT_API_TOKEN
Content-Type: application/json
```

The JSON request accepts a feed filename and a `dry_run` boolean. The feed must be available to the application in an allowed feed directory.

Example PowerShell request:

```powershell
$token = "YOUR_IMPORT_API_TOKEN"

$body = @{
    file = "products.csv"
    dry_run = $true
} | ConvertTo-Json

Invoke-RestMethod `
    -Uri "http://localhost:8000/api/import" `
    -Method Post `
    -Headers @{ Authorization = "Bearer $token" } `
    -ContentType "application/json" `
    -Body $body
```

Replace the example token and filename with your own values. Do not commit real credentials.

## CLI import

The command-line importer accepts a CSV/XML path and an optional dry-run flag:

```powershell
docker compose exec app php bin/import.php data/products.csv --dry-run
docker compose exec app php bin/import.php data/products.csv
```

## Tests

Run the complete PHPUnit suite inside the application container:

```powershell
docker compose exec app composer test
```

Validate Composer configuration:

```powershell
docker compose exec app composer validate
```

Check PHP syntax for the public entry point:

```powershell
docker compose exec app php -l public/index.php
```

## Development workflow

After changing application code, rebuild/recreate the app container when the source is copied into the image:

```powershell
docker compose up -d --build --force-recreate app
```

Then run:

```powershell
docker compose exec app composer test
```

Check the working tree before committing:

```powershell
git status --short
git diff --check
```

## Security notes

- Keep `.env` out of version control. Verify with `git check-ignore .env`.
- Use strong, unique secrets for the dashboard password, API token, and database accounts.
- Do not expose the development dashboard or API directly to the public internet without production-grade HTTPS, deployment hardening, and access controls.
- Rotate any credentials that have been pasted into logs, screenshots, chats, or other shared locations.
- Do not remove Docker volumes unless you intend to delete the persistent database or uploaded files.

## Project structure

```text
.
├── bin/                 # CLI entry point
├── config/              # Application configuration
├── data/                # Example/local feed data
├── database/            # Database schema
├── public/              # HTTP entry point and dashboard assets
├── src/                 # Importer, database, logger and validation classes
├── storage/uploads/     # Uploaded feed files
├── tests/               # PHPUnit tests
├── .env.example         # Environment variable template
├── composer.json
├── Dockerfile
└── docker-compose.yml
```

## Current verification

The project test suite was verified in Docker with **47 tests and 186 assertions passing**.
