# Product Feed Importer

A PHP 8.4 backend application that imports and synchronizes supplier product feeds into MySQL.

## Features

- CSV and XML feed readers
- Product validation (SKU, name, price and stock)
- MySQL integration through PDO
- Insert and update products by unique SKU
- Database transactions for live imports
- Import execution history
- Dry-run mode (checks changes without changing product records)
- Automated tests for validators and feed readers
- Environment-based database configuration

## Requirements

- PHP 8.4+
- MySQL 8.x
- Composer
- PHP extensions: `pdo_mysql`, `simplexml`, `mbstring`

## Installation

Clone the repository and enter the project directory:

```bash
git clone https://github.com/Asavei16/product-feed-importer.git
cd product-feed-importer
```

Install Composer autoload files:

```bash
composer install
```

Create a local environment file:

```powershell
Copy-Item .env.example .env
```

Edit `.env` and set your local MySQL credentials. Never commit `.env`.

Create the database and tables:

```bash
mysql -u root -p < database/schema.sql
```

## Usage

Import the sample CSV:

```bash
php bin/import.php
```

Import an XML feed:

```bash
php bin/import.php data/products.xml
```

Preview an import without changing product records:

```bash
php bin/import.php data/products.csv --dry-run
```

Run tests:

```bash
composer test
```

## Database tables

- `products`: product catalog, unique by SKU.
- `import_logs`: one record per import execution.

## Project structure

```text
bin/        CLI entry point
config/     Environment and database configuration
database/   SQL schema
data/       Sample CSV and XML feeds
src/        Application source code
tests/      Automated tests
```

## Security notes

The `.env` file contains local credentials and is excluded from Git. Use a dedicated MySQL user with only the permissions required by the application outside local development.

## License

MIT
