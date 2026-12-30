# Product Feed Importer

A PHP backend application for importing, validating and synchronizing product data from CSV and XML supplier feeds into a MySQL database.

The project demonstrates backend development practices including data validation, database operations, REST API design, authentication, automated testing, containerization and continuous integration.

## Features

- **CSV and XML imports** – Read and process product feeds from different suppliers.
- **Data validation** – Validate product fields, SKU, price and stock values.
- **Database synchronization** – Insert new products and update existing products using SKU.
- **Dry-run mode** – Validate and preview imports without modifying product records.
- **Import logging** – Track import history, processed rows, failures and execution status.
- **REST API** – Retrieve products, search by SKU or product name, and trigger imports.
- **API authentication** – Protect import operations using Bearer Token authentication.
- **Pagination** – Retrieve products in configurable pages.
- **Automated testing** – Unit, integration and HTTP tests using PHPUnit.
- **Docker support** – Run the application and MySQL database in containers.
- **Continuous Integration** – Run automated checks and tests using GitHub Actions.

## Tech Stack

- PHP 8.4
- MySQL 8.4
- PDO
- REST API
- PHPUnit 12
- Docker and Docker Compose
- GitHub Actions
- Composer

## Project Structure

```text
.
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
│   ├── Importer/
│   ├── Logger/
│   └── Validator/
├── tests/
│   ├── Http/
│   ├── Integration/
│   └── Unit/
├── .github/
│   └── workflows/
│       └── tests.yml
├── .env.example
├── composer.json
├── Dockerfile
└── docker-compose.yml
```

## Requirements

- Docker Desktop
- Docker Compose

## Installation

Clone the repository:

```bash
git clone https://github.com/Asavei16/product-feed-importer
cd "Product feed importer"
```

Create the environment file:

```bash
cp .env.example .env
```

Configure the database credentials and API token in `.env`.

Start the application:

```bash
docker compose up -d --build
```

The API will be available at:

```text
http://localhost:8000
```

## API Endpoints

| Method | Endpoint | Description |
|---|---|---|
| GET | `/api/health` | Application and database health |
| GET | `/api/products` | List products |
| GET | `/api/products?page=1&limit=10` | Paginated product list |
| GET | `/api/products?search=Michelin` | Search products |
| GET | `/api/products/{sku}` | Retrieve a product by SKU |
| GET | `/api/imports` | Retrieve import history |
| POST | `/api/import` | Trigger a CSV/XML import |

### Import example

Import requests require a Bearer Token.

```http
POST /api/import
Authorization: Bearer YOUR_IMPORT_API_TOKEN
Content-Type: application/json
```

Request body:

```json
{
    "filename": "products.csv",
    "dry_run": false
}
```

To validate an import without changing product records:

```json
{
    "filename": "products.xml",
    "dry_run": true
}
```

## Running Tests

Run the complete test suite:

```bash
composer test
```

Run individual test suites:

```bash
composer test:unit
composer test:integration
composer test:http
```

The test suite covers validation, CSV/XML processing, database synchronization, pagination, API authentication, request validation and import operations.

**Latest local test result:** 45 tests, 166 assertions, all passing.

## Docker

Start containers:

```bash
docker compose up -d
```

Check container status:

```bash
docker compose ps
```

View application logs:

```bash
docker compose logs app
```

Stop containers:

```bash
docker compose down
```

## Continuous Integration

GitHub Actions automatically validates the Composer configuration, installs dependencies and runs the PHPUnit test suite on PHP 8.4 with MySQL 8.4.

The workflow runs on pushes and pull requests.

## Security

- Import endpoints require Bearer Token authentication.
- API tokens are compared securely.
- Environment variables are used for sensitive configuration.
- `.env` is excluded from version control.
- Import file paths are restricted to the application data directory.
- Unsupported file formats and invalid requests are rejected.

## License

Developed as a backend engineering portfolio project.