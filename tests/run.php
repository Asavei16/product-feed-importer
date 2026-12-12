<?php declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use App\Validator\ProductValidator;

$validator = new ProductValidator();

$tests = [
    [
        'name' => 'Valid product',
        'product' => [
            'sku' => 'ANV001',
            'name' => 'Michelin Primacy 4',
            'price' => '350.00',
            'stock' => '25'
        ],
        'expected' => true
    ],
    [
        'name' => 'Missing SKU',
        'product' => [
            'sku' => '',
            'name' => 'Test product',
            'price' => '100',
            'stock' => '10'
        ],
        'expected' => false
    ],
    [
        'name' => 'Negative price',
        'product' => [
            'sku' => 'ANV002',
            'name' => 'Test product',
            'price' => '-10',
            'stock' => '10'
        ],
        'expected' => false
    ],
    [
        'name' => 'Invalid stock',
        'product' => [
            'sku' => 'ANV003',
            'name' => 'Test product',
            'price' => '100',
            'stock' => '-5'
        ],
        'expected' => false
    ],
    [
        'name' => 'Zero stock is valid',
        'product' => [
            'sku' => 'ANV004',
            'name' => 'Test product',
            'price' => '100',
            'stock' => '0'
        ],
        'expected' => true
    ]
];

$passed = 0;
$failed = 0;

echo PHP_EOL . "Running ProductValidator tests..." . PHP_EOL;

foreach ($tests as $test) {
    $result = $validator->isValid($test['product']);

    if ($result === $test['expected']) {
        echo "[PASS] " . $test['name'] . PHP_EOL;
        $passed++;
    } else {
        echo "[FAIL] " . $test['name'] . PHP_EOL;
        $failed++;
    }
}

echo PHP_EOL;
echo "Tests passed: {$passed}" . PHP_EOL;
echo "Tests failed: {$failed}" . PHP_EOL;

if ($failed > 0) {
    exit(1);
}
