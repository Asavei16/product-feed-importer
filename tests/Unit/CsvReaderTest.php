<?php

declare(strict_types=1);

use App\Importer\CsvReader;
use PHPUnit\Framework\TestCase;
// use RuntimeException;

final class CsvReaderTest extends TestCase
{
    private CsvReader $reader;

    /** @var string[] */
    private array $temporaryFiles = [];

    protected function setUp(): void
    {
        $this->reader = new CsvReader();
    }

    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    private function createCsvFile(string $content): string
    {
        $file = tempnam(sys_get_temp_dir(), 'feed_test_');

        if ($file === false) {
            throw new RuntimeException('Could not create temporary test file.');
        }

        file_put_contents($file, $content);
        $this->temporaryFiles[] = $file;

        return $file;
    }

    public function testReadsValidCsvFile(): void
    {
        $file = $this->createCsvFile(
            "sku,name,price,stock\nSKU-001,Wireless Mouse,99.99,25\n"
        );

        $products = $this->reader->read($file);

        $this->assertCount(1, $products);
        $this->assertSame([
            'sku' => 'SKU-001',
            'name' => 'Wireless Mouse',
            'price' => '99.99',
            'stock' => '25',
        ], $products[0]);
    }

    public function testReadsMultipleProducts(): void
    {
        $file = $this->createCsvFile(
            "sku,name,price,stock\n"
            . "SKU-001,Mouse,99.99,25\n"
            . "SKU-002,Keyboard,149.50,10\n"
        );

        $products = $this->reader->read($file);

        $this->assertCount(2, $products);
        $this->assertSame('SKU-001', $products[0]['sku']);
        $this->assertSame('SKU-002', $products[1]['sku']);
    }

    public function testMapsColumnsRegardlessOfTheirOrder(): void
    {
        $file = $this->createCsvFile(
            "name,stock,sku,price\n"
            . "Monitor,15,SKU-003,799.99\n"
        );

        $products = $this->reader->read($file);

        $this->assertSame([
            'sku' => 'SKU-003',
            'name' => 'Monitor',
            'price' => '799.99',
            'stock' => '15',
        ], $products[0]);
    }

    public function testReadsCsvWithUtf8Bom(): void
    {
        $file = $this->createCsvFile(
            "\xEF\xBB\xBFsku,name,price,stock\n"
            . "SKU-004,USB Cable,19.99,100\n"
        );

        $products = $this->reader->read($file);

        $this->assertCount(1, $products);
        $this->assertSame('SKU-004', $products[0]['sku']);
    }

    public function testThrowsExceptionForEmptyCsv(): void
    {
        $file = $this->createCsvFile('');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('CSV file is empty.');

        $this->reader->read($file);
    }

    public function testThrowsExceptionWhenRequiredColumnIsMissing(): void
    {
        $file = $this->createCsvFile(
            "sku,name,price\nSKU-001,Mouse,99.99\n"
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Missing required CSV column: stock');

        $this->reader->read($file);
    }

    public function testThrowsExceptionForDuplicateHeaders(): void
    {
        $file = $this->createCsvFile(
            "sku,name,price,stock,sku\n"
            . "SKU-001,Mouse,99.99,25,SKU-001\n"
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('CSV contains duplicate column names.');

        $this->reader->read($file);
    }

    public function testThrowsExceptionForIncorrectNumberOfColumns(): void
    {
        $file = $this->createCsvFile(
            "sku,name,price,stock\n"
            . "SKU-001,Mouse,99.99\n"
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'CSV line 2 has an unexpected number of columns.'
        );

        $this->reader->read($file);
    }

    public function testThrowsExceptionForNonexistentFile(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'CSV file does not exist or cannot be read.'
        );

        $this->reader->read(
            sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'nonexistent_feed.csv'
        );
    }
}