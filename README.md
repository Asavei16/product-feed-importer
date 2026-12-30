
# Product Feed Importer

A PHP backend application for importing and synchronizing supplier product feeds into a MySQL database.

The application supports CSV and XML feeds, product validation, database synchronization, import logging, dry-run execution and a REST API protected by Bearer token authentication.

## Features

- CSV and XML product feed parsing.
- Product data validation.
- MySQL persistence using PDO.
- Product synchronization using SKU as a unique identifier.
- Insert and update detection.
- Dry-run mode without modifying database records.
- Import history and error tracking.
- REST API with Bearer token authentication.
- PHPUnit unit and integration tests.
- Docker and Docker Compose environment.
- GitHub Actions CI workflow.

## Tech Stack

- PHP 8.4
- MySQL 8.4
- PDO
- Composer
- PHPUnit 12
- Docker
- Docker Compose
- GitHub Actions

## Project Structure

```text
product-feed-importer/
├── .github/
│   └── workflows/
│       └── tests.yml
├── bin/
│   └── import.php
├── config/
│   ├── database.php
│   └── load-env.php
├── data/
│   ├── products.csv
│   └── products.xml
├── database/
│   └── schema.sql
├── public/
│   └── index.php
├── src/
│   ├── Database/
│   │   ├── Connection.php
│   │   └── ProductRepository.php
│   ├── Importer/
│   │   ├── CsvReader.php
│   │   ├── ProductFeedReader.php
│   │   ├── ProductImporter.php
│   │   └── XmlReader.php
│   ├── Logger/
│   │   └── ImportLogger.php
│   └── Validator/
│       └── ProductValidator.php
├── tests/
│   ├── Integration/
│   └── Unit/
├── .dockerignore
├── .env.example
├── .gitignore
├── composer.json
├── composer.lock
├── Dockerfile
├── docker-compose.yml
└── phpunit.xml
```

## Requirements

For local development without Docker:

- PHP 8.4+
- Composer 2+
- MySQL 8.4+

For the Docker setup:

- Docker Desktop
- Docker Compose

## Installation

### 1. Clone the repository

```bash
git clone https://github.com/Asavei16/product-feed-importer.git
cd product-feed-importer
```

### 2. Configure environment variables

Copy the example environment file:

```powershell
Copy-Item .env.example .env
```

Generate secure credentials:

```powershell
$dbPassword = php -r "echo bin2hex(random_bytes(24));"
$dbRootPassword = php -r "echo bin2hex(random_bytes(24));"
$apiToken = php -r "echo bin2hex(random_bytes(32));"

@"
APP_PORT=8000
DB_HOST=db
DB_PORT=3306
DB_DATABASE=product_feed_importer
DB_USERNAME=product_importer
DB_PASSWORD=$dbPassword
DB_ROOT_PASSWORD=$dbRootPassword
MYSQL_PORT=3307
IMPORT_API_TOKEN=$apiToken
"@ | Set-Content -Path .env -Encoding ascii
```

Never commit your `.env` file or expose your credentials.

### 3. Start the application

```bash
docker compose build
docker compose up -d
```

Check the containers:

```bash
docker compose ps
```

The API should be available at:

```text
http://localhost:8000
```

### 4. Verify the application

```bash
curl http://localhost:8000/api/health
```

## API Endpoints

All API endpoints return JSON responses.

| Method | Endpoint | Description |
|---|---|---|
| GET | `/api/health` | Application and database health |
| GET | `/api/products` | List imported products |
| GET | `/api/products/{sku}` | Retrieve a product by SKU |
| GET | `/api/imports?limit=5` | Retrieve recent import history |
| POST | `/api/import` | Import a CSV or XML feed |

### Authentication

The import endpoint requires a Bearer token.

```http
Authorization: Bearer YOUR_IMPORT_API_TOKEN
Content-Type: application/json
```

### Import a product feed

Example request:

```http
POST /api/import
```

```json
{
  "file": "products.csv",
  "dry_run": true
}
```

Set `dry_run` to `false` to perform the actual import.

Example PowerShell request:

```powershell
$tokenLine = Get-Content .env | Where-Object { $_ -match '^IMPORT_API_TOKEN=' } | Select-Object -First 1
$token = ($tokenLine -split '=', 2)[1]

$body = @{
    file = "products.csv"
    dry_run = $true
} | ConvertTo-Json

Invoke-RestMethod -Uri "http://localhost:8000/api/import" `
    -Method Post `
    -Headers @{ Authorization = "Bearer $token" } `
    -ContentType "application/json" `
    -Body $body
```

Supported feed formats:

- CSV
- XML

Feed files must be available in the application's `data/` directory.

## Database

The application uses MySQL with two main tables:

- `products` – stores product information, including SKU, name, price and stock.
- `import_logs` – stores import history, processed rows, failures and status.

Products are synchronized using their unique SKU.

## Running Tests

Install dependencies:

```bash
composer install
```

Run the test suite:

```bash
composer test
```

The test suite includes unit and database integration tests.

For the Docker environment, integration tests require a MySQL user with permission to create the dedicated test database. Use the root account for test execution only, not for the application runtime.

## Continuous Integration

GitHub Actions automatically runs the PHPUnit test suite on:

- Push events.
- Pull requests.

The workflow uses PHP 8.4 and MySQL 8.4.

## Docker Commands

Start containers:

```bash
docker compose up -d
```

Stop containers:

```bash
docker compose down
```

View application logs:

```bash
docker compose logs -f app
```

View database logs:

```bash
docker compose logs -f db
```

## Future Improvements

- Pagination and filtering for product listings.
- Scheduled feed imports.
- Import performance optimization for large feeds.
- More detailed import error reporting.
- API rate limiting.
- Automated API documentation.

## Author

Developed as a backend engineering portfolio project.
