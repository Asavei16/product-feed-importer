
# Product Feed Importer

A PHP application designed to import, validate and process product data from supplier feeds.

## Project Overview

Product Feed Importer is a backend application built with PHP 8.4.
It reads product information from CSV files, validates the data
and prepares it for database processing.

The project is designed to demonstrate backend development,
data validation, database integration and automation.

## Features

- CSV file reading
- Product data validation
- Required field validation
- Price and stock validation
- Error handling
- Composer autoloading
- Automated validation tests

## Technologies

- PHP 8.4
- Composer
- MySQL (planned)
- PDO
- Git
- GitHub

## Project Structure

    bin/
        import.php
    config/
    data/
        products.csv
    logs/
    src/
        Database/
        Importer/
            CsvReader.php
        Logger/
        Validator/
            ProductValidator.php
    tests/
        run.php

## Requirements

- PHP 8.4 or newer
- Composer
- Git

## Installation

Clone the repository:

    git clone https://github.com/Asavei16/product-feed-importer.git

Navigate to the project:

    cd product-feed-importer

Install dependencies:

    composer install

## Usage

Run the CSV importer:

    php bin/import.php

Run tests:

    php tests/run.php

## Example CSV

    sku,name,price,stock
    ANV001,Michelin Primacy 4 205/55 R16,350.00,25
    ANV002,Continental PremiumContact 7 225/45 R17,420.00,12

## Development Roadmap

- [x] CSV Reader
- [x] Product Validator
- [x] Basic automated tests
- [ ] MySQL database integration
- [ ] Product repository
- [ ] Import logging
- [ ] Dry-run mode
- [ ] XML feed support
- [ ] Automated imports
- [ ] Extended test coverage

## License

MIT