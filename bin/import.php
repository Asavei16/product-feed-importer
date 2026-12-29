<?php declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use App\Database\Connection;
use App\Database\ProductRepository;
use App\Importer\CsvReader;
use App\Importer\ProductImporter;
use App\Logger\ImportLogger;
use App\Validator\ProductValidator;

try {
    $filePath = $argv[1] ?? __DIR__ . '/../data/products.csv';

    $config = require __DIR__ . '/../config/database.php';

    $connection = Connection::create($config);

    $repository = new ProductRepository($connection);
    $logger = new ImportLogger($connection);

    $importer = new ProductImporter(
        $connection,
        new CsvReader(),
        new ProductValidator(),
        $repository,
        $logger
    );

    echo PHP_EOL;
    echo "Starting product import..." . PHP_EOL;
    echo "Source: " . basename($filePath) . PHP_EOL;

    $result = $importer->import($filePath);

    echo PHP_EOL;
    echo "========== IMPORT REPORT ==========" . PHP_EOL;
    echo "Status: " . $result['status'] . PHP_EOL;
    echo "Total products: " . $result['total'] . PHP_EOL;
    echo "Inserted: " . $result['inserted'] . PHP_EOL;
    echo "Updated: " . $result['updated'] . PHP_EOL;
    echo "Failed: " . $result['failed'] . PHP_EOL;

    if ($result['invalid_products'] !== []) {
        echo PHP_EOL . "INVALID PRODUCTS:" . PHP_EOL;

        foreach ($result['invalid_products'] as $item) {
            echo "Line: " . $item['line'] . PHP_EOL;
            echo "SKU: " . ($item['product']['sku'] ?? '(missing)') . PHP_EOL;

            foreach ($item['errors'] as $error) {
                echo " - " . $error . PHP_EOL;
            }

            echo PHP_EOL;
        }
    }

    echo "===================================" . PHP_EOL;

} catch (Throwable $exception) {
    fwrite(
        STDERR,
        'Import failed: ' . $exception->getMessage() . PHP_EOL
    );

    exit(1);
}
