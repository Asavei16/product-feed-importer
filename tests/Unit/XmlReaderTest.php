<?php

declare(strict_types=1);

use App\Importer\XmlReader;
use PHPUnit\Framework\TestCase;
// use RuntimeException;

final class XmlReaderTest extends TestCase
{
    private XmlReader $reader;

    /** @var string[] */
    private array $temporaryFiles = [];

    protected function setUp(): void
    {
        $this->reader = new XmlReader();
    }

    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    private function createXmlFile(string $content): string
    {
        $file = tempnam(sys_get_temp_dir(), 'xml_test_');

        if ($file === false) {
            throw new RuntimeException('Could not create temporary test file.');
        }

        file_put_contents($file, $content);
        $this->temporaryFiles[] = $file;

        return $file;
    }

    public function testReadsMultipleProducts(): void
    {
        $file = $this->createXmlFile(
            '<?xml version="1.0" encoding="UTF-8"?>'
            . '<products>'
            . '<product><sku>SKU-001</sku><name>Mouse</name>'
            . '<price>99.99</price><stock>25</stock></product>'
            . '<product><sku>SKU-002</sku><name>Keyboard</name>'
            . '<price>149.50</price><stock>10</stock></product>'
            . '</products>'
        );

        $products = $this->reader->read($file);

        $this->assertCount(2, $products);

        $this->assertSame([
            'sku' => 'SKU-001',
            'name' => 'Mouse',
            'price' => '99.99',
            'stock' => '25',
        ], $products[0]);

        $this->assertSame('SKU-002', $products[1]['sku']);
    }

    public function testReadsSingleProductAsRootElement(): void
    {
        $file = $this->createXmlFile(
            '<product>'
            . '<sku>SKU-003</sku>'
            . '<name>Monitor</name>'
            . '<price>799.99</price>'
            . '<stock>15</stock>'
            . '</product>'
        );

        $products = $this->reader->read($file);

        $this->assertCount(1, $products);
        $this->assertSame('SKU-003', $products[0]['sku']);
        $this->assertSame('Monitor', $products[0]['name']);
    }

    public function testMissingProductFieldsReturnEmptyStrings(): void
    {
        $file = $this->createXmlFile(
            '<products>'
            . '<product><sku>SKU-004</sku></product>'
            . '</products>'
        );

        $products = $this->reader->read($file);

        $this->assertSame([
            'sku' => 'SKU-004',
            'name' => '',
            'price' => '',
            'stock' => '',
        ], $products[0]);
    }

    public function testThrowsExceptionForInvalidXml(): void
    {
        $file = $this->createXmlFile(
            '<products><product><sku>SKU-001</products>'
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Invalid XML file.');

        $this->reader->read($file);
    }

    public function testThrowsExceptionWhenXmlHasNoProducts(): void
    {
        $file = $this->createXmlFile('<catalog><item>Product</item></catalog>');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'XML must contain product elements.'
        );

        $this->reader->read($file);
    }

    public function testThrowsExceptionForNonexistentFile(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'XML file does not exist or cannot be read.'
        );

        $this->reader->read(
            sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'nonexistent_feed.xml'
        );
    }
}