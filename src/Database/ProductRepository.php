<?php

declare(strict_types=1);

namespace App\Database;

use PDO;

final class ProductRepository
{
    public function __construct(private readonly PDO $connection)
    {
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
        $wasExisting = $this->existsBySku($product['sku']);

        $sql = <<<'SQL'
            INSERT INTO products (sku, name, price, stock)
            VALUES (:sku, :name, :price, :stock)
            ON DUPLICATE KEY UPDATE
                name = VALUES(name),
                price = VALUES(price),
                stock = VALUES(stock)
            SQL;

        $statement = $this->connection->prepare($sql);
        $statement->execute([
            'sku' => trim((string) $product['sku']),
            'name' => trim((string) $product['name']),
            'price' => number_format((float) $product['price'], 2, '.', ''),
            'stock' => (int) $product['stock'],
        ]);

        return $wasExisting ? 'updated' : 'inserted';
    }

    public function findBySku(string $sku): ?array
    {
        $statement = $this->connection->prepare(
            'SELECT * FROM products WHERE sku = :sku LIMIT 1'
        );

        $statement->execute(['sku' => $sku]);

        $product = $statement->fetch();

        return $product === false ? null : $product;
    }

    public function findAll(): array
    {
        return $this->connection
            ->query('SELECT * FROM products ORDER BY id')
            ->fetchAll();
    }

    public function count(): int
    {
        return (int) $this->connection
            ->query('SELECT COUNT(*) FROM products')
            ->fetchColumn();
    }
}
