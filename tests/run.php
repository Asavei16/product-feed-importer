<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/vendor/autoload.php';

use App\Importer\CsvReader;
use App\Importer\XmlReader;
use App\Validator\ProductValidator;

$passed = 0;
$failed = 0;

$assert = static function (bool $condition, string $name) use (&$passed, &$failed): void {
    if ($condition) {
        echo "[PASS] {$name}" . PHP_EOL;
        $passed++;
    } else {
        echo "[FAIL] {$name}" . PHP_EOL;
        $failed++;
    }
};

echo PHP_EOL . "Running Product Feed Importer tests..." . PHP_EOL;

$validator = new ProductValidator();

$assert($validator->isValid([
    'sku' => 'ANV001',
    'name' => 'Michelin Primacy 4',
    'price' => '350.00',
    'stock' => '25',
]), 'Accepts a valid product');

$assert(!$validator->isValid([
    'sku' => '',
    'name' => 'Test product',
    'price' => '100',
    'stock' => '10',
]), 'Rejects a missing SKU');

$assert(!$validator->isValid([
    'sku' => 'ANV002',
    'name' => 'Test product',
    'price' => '-10',
    'stock' => '10',
]), 'Rejects a negative price');

$assert(!$validator->isValid([
    'sku' => 'ANV003',
    'name' => 'Test product',
    'price' => '100',
    'stock' => '-1',
]), 'Rejects negative stock');

$assert($validator->isValid([
    'sku' => 'ANV004',
    'name' => 'Test product',
    'price' => '100',
    'stock' => '0',
]), 'Accepts zero stock');

$csvProducts = (new CsvReader())->read(dirname(__DIR__) . '/data/products.csv');
$assert(count($csvProducts) === 5, 'Reads five CSV products');
$assert(($csvProducts[0]['sku'] ?? null) === 'ANV001', 'Reads CSV SKU correctly');

$xmlProducts = (new XmlReader())->read(dirname(__DIR__) . '/data/products.xml');
$assert(count($xmlProducts) === 3, 'Reads three XML products');
$assert(($xmlProducts[1]['sku'] ?? null) === 'ANV006', 'Reads XML SKU correctly');

echo PHP_EOL . "Tests passed: {$passed}" . PHP_EOL;
echo "Tests failed: {$failed}" . PHP_EOL;

exit($failed > 0 ? 1 : 0);
