<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Database\ProductRepository;
use App\Importer\CsvReader;
use App\Importer\ProductImporter;
use App\Logger\ImportLogger;
use App\Validator\ProductValidator;
use RuntimeException;

final class ProductImporterTest extends DatabaseTestCase
{
    private ProductRepository $repository;
    private ProductImporter $importer;
    private array $temporaryFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = new ProductRepository($this->connection);

        $this->importer = new ProductImporter(
            $this->connection,
            new CsvReader(),
            new ProductValidator(),
            $this->repository,
            new ImportLogger($this->connection)
        );
    }

    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }

        parent::tearDown();
    }

    private function createCsvFile(string $content): string
    {
        $file = tempnam(sys_get_temp_dir(), 'import_test_');

        if ($file === false) {
            throw new RuntimeException('Could not create temporary CSV file.');
        }

        file_put_contents($file, $content);
        $this->temporaryFiles[] = $file;

        return $file;
    }

    public function testImportsValidProducts(): void
    {
        $file = $this->createCsvFile(
            "sku,name,price,stock\n"
            . "SKU-101,Mouse,99.99,20\n"
            . "SKU-102,Keyboard,149.99,15\n"
        );

        $result = $this->importer->import($file);

        $this->assertSame('completed', $result['status']);
        $this->assertSame(2, $result['total']);
        $this->assertSame(2, $result['inserted']);
        $this->assertSame(0, $result['updated']);
        $this->assertSame(0, $result['failed']);
        $this->assertSame(2, $this->repository->count());

        $logs = (new ImportLogger($this->connection))->getRecent();

        $this->assertCount(1, $logs);
        $this->assertSame('completed', $logs[0]['status']);
        $this->assertSame(basename($file), $logs[0]['filename']);
    }

    public function testUpdatesExistingProductDuringImport(): void
    {
        $this->repository->upsert([
            'sku' => 'SKU-103',
            'name' => 'Old Product',
            'price' => '10.00',
            'stock' => '5',
        ]);

        $file = $this->createCsvFile(
            "sku,name,price,stock\n"
            . "SKU-103,Updated Product,25.50,30\n"
        );

        $result = $this->importer->import($file);

        $this->assertSame(0, $result['inserted']);
        $this->assertSame(1, $result['updated']);
        $this->assertSame(1, $this->repository->count());

        $products = $this->repository->findAll();

        $this->assertSame('Updated Product', $products[0]['name']);
        $this->assertSame('25.50', $products[0]['price']);
        $this->assertSame(30, (int) $products[0]['stock']);
    }

    public function testInvalidProductsAreSkipped(): void
    {
        $file = $this->createCsvFile(
            "sku,name,price,stock\n"
            . "SKU-104,Valid Product,50.00,10\n"
            . "SKU-105,Invalid Product,-10,5\n"
        );

        $result = $this->importer->import($file);

        $this->assertSame('completed_with_errors', $result['status']);
        $this->assertSame(2, $result['total']);
        $this->assertSame(1, $result['inserted']);
        $this->assertSame(1, $result['failed']);
        $this->assertCount(1, $result['invalid_products']);
        $this->assertSame(1, $this->repository->count());
    }

    public function testDryRunDoesNotModifyDatabase(): void
    {
        $file = $this->createCsvFile(
            "sku,name,price,stock\n"
            . "SKU-106,Test Product,100.00,20\n"
        );

        $result = $this->importer->import($file, true);

        $this->assertSame('dry_run', $result['status']);
        $this->assertSame(0, $result['inserted']);
        $this->assertSame(1, $result['would_insert']);
        $this->assertSame(0, $this->repository->count());

        $logs = (new ImportLogger($this->connection))->getRecent();

        $this->assertCount(1, $logs);
        $this->assertSame('dry_run', $logs[0]['status']);
        $this->assertSame(0, (int) $logs[0]['imported_rows']);
    }

    public function testDryRunRecognizesExistingProducts(): void
    {
        $this->repository->upsert([
            'sku' => 'SKU-107',
            'name' => 'Existing Product',
            'price' => '100.00',
            'stock' => '10',
        ]);

        $file = $this->createCsvFile(
            "sku,name,price,stock\n"
            . "SKU-107,Updated Product,150.00,20\n"
        );

        $result = $this->importer->import($file, true);

        $this->assertSame(0, $result['would_insert']);
        $this->assertSame(1, $result['would_update']);
        $this->assertSame(1, $this->repository->count());

        $products = $this->repository->findAll();

        $this->assertSame('Existing Product', $products[0]['name']);
    }
}