<?php declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use App\Importer\CsvReader;
use App\Validator\ProductValidator;

try {
    $filePath = __DIR__ . '/../data/products.csv';

    $reader = new CsvReader();
    $validator = new ProductValidator();

    $products = $reader->read($filePath);

    $validProducts = [];
    $invalidProducts = [];

    foreach ($products as $index => $product) {
        $errors = $validator->validate($product);

        if ($errors === []) {
            $validProducts[] = $product;
        } else {
            $invalidProducts[] = [
                'line' => $index + 2,
                'product' => $product,
                'errors' => $errors
            ];
        }
    }

    echo PHP_EOL;
    echo "========== IMPORT VALIDATION ==========" . PHP_EOL;

    echo "Total products: " . count($products) . PHP_EOL;
    echo "Valid products: " . count($validProducts) . PHP_EOL;
    echo "Invalid products: " . count($invalidProducts) . PHP_EOL;

    if ($invalidProducts !== []) {
        echo PHP_EOL . "INVALID PRODUCTS:" . PHP_EOL;

        foreach ($invalidProducts as $item) {
            echo "Line " . $item['line'] . PHP_EOL;
            echo "SKU: " . $item['product']['sku'] . PHP_EOL;

            foreach ($item['errors'] as $error) {
                echo " - " . $error . PHP_EOL;
            }

            echo PHP_EOL;
        }
    }

    echo "=======================================" . PHP_EOL;

} catch (Throwable $exception) {
    echo "Import failed: " . $exception->getMessage() . PHP_EOL;
    exit(1);
}
