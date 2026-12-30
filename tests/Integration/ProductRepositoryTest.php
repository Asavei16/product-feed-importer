<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Database\ProductRepository;

final class ProductRepositoryTest extends DatabaseTestCase
{
    private ProductRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = new ProductRepository($this->connection);
    }

    public function testInsertsNewProduct(): void
    {
        $result = $this->repository->upsert([
            'sku' => 'SKU-001',
            'name' => 'Wireless Mouse',
            'price' => '99.99',
            'stock' => '25',
        ]);

        $this->assertSame('inserted', $result);
        $this->assertSame(1, $this->repository->count());

        $products = $this->repository->findAll();

        $this->assertSame('SKU-001', $products[0]['sku']);
        $this->assertSame('Wireless Mouse', $products[0]['name']);
        $this->assertSame('99.99', $products[0]['price']);
        $this->assertSame(25, (int) $products[0]['stock']);
    }

    public function testUpdatesExistingProduct(): void
    {
        $product = [
            'sku' => 'SKU-002',
            'name' => 'Old Mouse',
            'price' => '50.00',
            'stock' => '10',
        ];

        $this->repository->upsert($product);

        $updatedProduct = [
            'sku' => 'SKU-002',
            'name' => 'New Mouse',
            'price' => '75.50',
            'stock' => '30',
        ];

        $result = $this->repository->upsert($updatedProduct);

        $this->assertSame('updated', $result);
        $this->assertSame(1, $this->repository->count());

        $products = $this->repository->findAll();

        $this->assertSame('New Mouse', $products[0]['name']);
        $this->assertSame('75.50', $products[0]['price']);
        $this->assertSame(30, (int) $products[0]['stock']);
    }

    public function testExistsBySkuReturnsTrueForExistingProduct(): void
    {
        $this->repository->upsert([
            'sku' => 'SKU-003',
            'name' => 'Keyboard',
            'price' => '149.99',
            'stock' => '15',
        ]);

        $this->assertTrue(
            $this->repository->existsBySku('SKU-003')
        );
    }

    public function testExistsBySkuReturnsFalseForUnknownProduct(): void
    {
        $this->assertFalse(
            $this->repository->existsBySku('UNKNOWN-SKU')
        );
    }

    public function testCountReturnsNumberOfProducts(): void
    {
        $this->repository->upsert([
            'sku' => 'SKU-004',
            'name' => 'Monitor',
            'price' => '799.99',
            'stock' => '5',
        ]);

        $this->repository->upsert([
            'sku' => 'SKU-005',
            'name' => 'Laptop',
            'price' => '3500.00',
            'stock' => '3',
        ]);

        $this->assertSame(2, $this->repository->count());
    }

    public function testFindBySkuReturnsProduct(): void
    {
        $this->repository->upsert([
            'sku' => 'SKU-008',
            'name' => 'Gaming Headset',
            'price' => '299.99',
            'stock' => '12',
        ]);

        $product = $this->repository->findBySku('SKU-008');

        $this->assertNotNull($product);
        $this->assertSame('SKU-008', $product['sku']);
        $this->assertSame('Gaming Headset', $product['name']);
    }

    public function testFindBySkuReturnsNullForUnknownSku(): void
    {
        $this->assertNull(
            $this->repository->findBySku('DOES-NOT-EXIST')
        );
    }

    public function testFindPaginatedReturnsOnlyRequestedPage(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->repository->upsert([
                'sku' => sprintf('PAGE-%03d', $i),
                'name' => sprintf('Product %d', $i),
                'price' => '10.00',
                'stock' => '5',
            ]);
        }

        $products = $this->repository->findPaginated(2, 2);

        $this->assertCount(2, $products);
        $this->assertSame('PAGE-003', $products[0]['sku']);
        $this->assertSame('PAGE-004', $products[1]['sku']);
    }

    public function testFindPaginatedFiltersByName(): void
    {
        $this->repository->upsert([
            'sku' => 'SKU-101',
            'name' => 'Michelin Pilot Sport',
            'price' => '100.00',
            'stock' => '10',
        ]);

        $this->repository->upsert([
            'sku' => 'SKU-102',
            'name' => 'Continental PremiumContact',
            'price' => '120.00',
            'stock' => '8',
        ]);

        $products = $this->repository->findPaginated(10, 0, 'Michelin');

        $this->assertCount(1, $products);
        $this->assertSame('SKU-101', $products[0]['sku']);
    }

    public function testFindPaginatedFiltersBySku(): void
    {
        $this->repository->upsert([
            'sku' => 'MICHELIN-001',
            'name' => 'Pilot Sport',
            'price' => '100.00',
            'stock' => '10',
        ]);

        $this->repository->upsert([
            'sku' => 'CONTINENTAL-001',
            'name' => 'PremiumContact',
            'price' => '120.00',
            'stock' => '8',
        ]);

        $products = $this->repository->findPaginated(10, 0, 'MICHELIN');

        $this->assertCount(1, $products);
        $this->assertSame('MICHELIN-001', $products[0]['sku']);
    }

    public function testCountFilteredReturnsMatchingProducts(): void
    {
        $this->repository->upsert([
            'sku' => 'SKU-201',
            'name' => 'Michelin Primacy',
            'price' => '100.00',
            'stock' => '10',
        ]);

        $this->repository->upsert([
            'sku' => 'SKU-202',
            'name' => 'Michelin CrossClimate',
            'price' => '120.00',
            'stock' => '8',
        ]);

        $this->repository->upsert([
            'sku' => 'SKU-203',
            'name' => 'Continental Sport',
            'price' => '130.00',
            'stock' => '6',
        ]);

        $this->assertSame(2, $this->repository->countFiltered('Michelin'));
        $this->assertSame(3, $this->repository->countFiltered());
    }

    public function testFindPaginatedReturnsEmptyArrayForOutOfRangePage(): void
    {
        $this->repository->upsert([
            'sku' => 'SKU-301',
            'name' => 'Test Product',
            'price' => '50.00',
            'stock' => '5',
        ]);

        $products = $this->repository->findPaginated(10, 100);

        $this->assertSame([], $products);
    }

    public function testFindPaginatedRejectsInvalidLimit(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->repository->findPaginated(0, 0);
    }

    public function testFindPaginatedRejectsNegativeOffset(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->repository->findPaginated(10, -1);
    }

}