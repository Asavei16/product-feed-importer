<?php

declare(strict_types=1);

namespace App\Database;

use InvalidArgumentException;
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

    public function findPaginated(
        int $limit,
        int $offset,
        ?string $search = null
    ): array {
        if ($limit < 1 || $offset < 0) {
            throw new InvalidArgumentException(
                'Limit must be positive and offset cannot be negative.'
            );
        }

        if ($search === null || $search === '') {
            $statement = $this->connection->prepare(
                'SELECT * FROM products ORDER BY id LIMIT :limit OFFSET :offset'
            );
        } else {
            $statement = $this->connection->prepare(
                'SELECT * FROM products
                 WHERE sku LIKE :sku_search OR name LIKE :name_search
                 ORDER BY id
                 LIMIT :limit OFFSET :offset'
            );

            $searchTerm = '%' . $search . '%';
            $statement->bindValue(':sku_search', $searchTerm, PDO::PARAM_STR);
            $statement->bindValue(':name_search', $searchTerm, PDO::PARAM_STR);
        }

        $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
        $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
        $statement->execute();

        return $statement->fetchAll();
    }

    public function countFiltered(?string $search = null): int
    {
        if ($search === null || $search === '') {
            return $this->count();
        }

        $statement = $this->connection->prepare(
            'SELECT COUNT(*) FROM products
             WHERE sku LIKE :sku_search OR name LIKE :name_search'
        );

        $searchTerm = '%' . $search . '%';
        $statement->execute([
            'sku_search' => $searchTerm,
            'name_search' => $searchTerm,
        ]);

        return (int) $statement->fetchColumn();
    }

    public function count(): int
    {
        return (int) $this->connection
            ->query('SELECT COUNT(*) FROM products')
            ->fetchColumn();
    }
}
