<?php

declare(strict_types=1);

namespace App\Importer;

use App\Database\ProductRepository;
use App\Logger\ImportLogger;
use App\Validator\ProductValidator;
use PDO;
use Throwable;

class ProductImporter
{
    public function __construct(
        private readonly PDO $connection,
        private readonly CsvReader $reader,
        private readonly ProductValidator $validator,
        private readonly ProductRepository $repository,
        private readonly ImportLogger $logger
    ) {
    }

    public function import(string $filePath): array
    {
        $products = $this->reader->read($filePath);

        $validProducts = [];
        $invalidProducts = [];

        foreach ($products as $index => $product) {
            $errors = $this->validator->validate($product);

            if ($errors === []) {
                $validProducts[] = $product;
            } else {
                $invalidProducts[] = [
                    'line' => $index + 2,
                    'product' => $product,
                    'errors' => $errors,
                ];
            }
        }

        $inserted = 0;
        $updated = 0;

        try {
            $this->connection->beginTransaction();

            foreach ($validProducts as $product) {
                $result = $this->repository->upsert($product);

                if ($result === 'inserted') {
                    $inserted++;
                } else {
                    $updated++;
                }
            }

            $this->connection->commit();

        } catch (Throwable $exception) {
            if ($this->connection->inTransaction()) {
                $this->connection->rollBack();
            }

            $this->logger->log(
                $filePath,
                count($products),
                0,
                count($products),
                'failed'
            );

            throw $exception;
        }

        $failed = count($invalidProducts);

        $status = $failed > 0
            ? 'completed_with_errors'
            : 'completed';

        $this->logger->log(
            $filePath,
            count($products),
            $inserted + $updated,
            $failed,
            $status
        );

        return [
            'total' => count($products),
            'inserted' => $inserted,
            'updated' => $updated,
            'failed' => $failed,
            'invalid_products' => $invalidProducts,
            'status' => $status,
        ];
    }
}