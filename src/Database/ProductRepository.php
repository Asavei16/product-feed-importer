<?php

declare(strict_types=1);

namespace App\Database;

use PDO;

class ProductRepository
{
    public function __construct(
        private readonly PDO $connection
    ) {
    }

    public function existsBySku(string $sku): bool
    {
        $statement = $this->connection->prepare(
            'SELECT 1 FROM products WHERE sku = :sku LIMIT 1'
        );

        $statement->execute(['sku' => $sku]);

        return $statement->fetchColumn() !== false;
    }

    public function upsert(array $product): string
    {
        $exists = $this->existsBySku($product['sku']);

        $sql = '
            INSERT INTO products (sku, name, price, stock)
            VALUES (:sku, :name, :price, :stock) AS incoming
            ON DUPLICATE KEY UPDATE
                name = incoming.name,
                price = incoming.price,
                stock = incoming.stock
        ';

        $statement = $this->connection->prepare($sql);

        $statement->execute([
            'sku' => trim($product['sku']),
            'name' => trim($product['name']),
            'price' => (float) $product['price'],
            'stock' => (int) $product['stock'],
        ]);

        return $exists ? 'updated' : 'inserted';
    }

    public function findAll(): array
    {
        $statement = $this->connection->query(
            'SELECT * FROM products ORDER BY id ASC'
        );

        return $statement->fetchAll();
    }

    public function count(): int
    {
        return (int) $this->connection
            ->query('SELECT COUNT(*) FROM products')
            ->fetchColumn();
    }
}
