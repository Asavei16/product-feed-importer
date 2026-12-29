<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/vendor/autoload.php';

use App\Database\Connection;
use App\Database\ProductRepository;
use App\Importer\CsvReader;
use App\Importer\ProductImporter;
use App\Importer\XmlReader;
use App\Logger\ImportLogger;
use App\Validator\ProductValidator;

try {
    $arguments = array_slice($argv, 1);
    $dryRun = in_array('--dry-run', $arguments, true);
    $fileArguments = array_values(array_filter(
        $arguments,
        static fn (string $argument): bool => $argument !== '--dry-run'
    ));

    if (count($fileArguments) > 1) {
        throw new RuntimeException('Usage: php bin/import.php [file.csv|file.xml] [--dry-run]');
    }

    $filePath = $fileArguments[0] ?? dirname(__DIR__) . '/data/products.csv';
    $extension = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));

    $reader = match ($extension) {
        'csv' => new CsvReader(),
        'xml' => new XmlReader(),
        default => throw new RuntimeException('Unsupported file format. Use CSV or XML.'),
    };

    $config = require dirname(__DIR__) . '/config/database.php';
    $connection = Connection::create($config);

    $importer = new ProductImporter(
        $connection,
        $reader,
        new ProductValidator(),
        new ProductRepository($connection),
        new ImportLogger($connection)
    );

    echo PHP_EOL . "Starting product import..." . PHP_EOL;
    echo 'Source: ' . basename($filePath) . PHP_EOL;
    echo 'Mode: ' . ($dryRun ? 'DRY RUN' : 'LIVE') . PHP_EOL;

    $result = $importer->import($filePath, $dryRun);

    echo PHP_EOL . "========== IMPORT REPORT ==========" . PHP_EOL;
    echo 'Status: ' . $result['status'] . PHP_EOL;
    echo 'Total rows: ' . $result['total'] . PHP_EOL;

    if ($dryRun) {
        echo 'Would insert: ' . $result['would_insert'] . PHP_EOL;
        echo 'Would update: ' . $result['would_update'] . PHP_EOL;
    } else {
        echo 'Inserted: ' . $result['inserted'] . PHP_EOL;
        echo 'Updated: ' . $result['updated'] . PHP_EOL;
    }

    echo 'Failed: ' . $result['failed'] . PHP_EOL;

    foreach ($result['invalid_products'] as $item) {
        echo PHP_EOL . 'Line ' . $item['line'] . ' errors:' . PHP_EOL;
        foreach ($item['errors'] as $error) {
            echo ' - ' . $error . PHP_EOL;
        }
    }

    echo "===================================" . PHP_EOL;
} catch (Throwable $exception) {
    fwrite(STDERR, 'Import failed: ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}
