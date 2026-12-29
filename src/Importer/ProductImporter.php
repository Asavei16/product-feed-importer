<?php

declare(strict_types=1);

namespace App\Importer;

use App\Database\ProductRepository;
use App\Logger\ImportLogger;
use App\Validator\ProductValidator;
use PDO;
use Throwable;

final class ProductImporter
{
    public function __construct(
        private readonly PDO $connection,
        private readonly ProductFeedReader $reader,
        private readonly ProductValidator $validator,
        private readonly ProductRepository $repository,
        private readonly ImportLogger $logger
    ) {
    }

    public function import(string $filePath, bool $dryRun = false): array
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
            if (!$dryRun) {
                $this->connection->beginTransaction();
            }

            foreach ($validProducts as $product) {
                if ($dryRun) {
                    if ($this->repository->existsBySku(trim((string) $product['sku']))) {
                        $updated++;
                    } else {
                        $inserted++;
                    }
                    continue;
                }

                $result = $this->repository->upsert($product);
                $result === 'inserted' ? $inserted++ : $updated++;
            }

            if (!$dryRun) {
                $this->connection->commit();
            }
        } catch (Throwable $exception) {
            if (!$dryRun && $this->connection->inTransaction()) {
                $this->connection->rollBack();
            }

            if (!$dryRun) {
                try {
                    $this->logger->log(
                        $filePath,
                        count($products),
                        0,
                        count($products),
                        'failed'
                    );
                } catch (Throwable) {
                    // Preserve the original import exception.
                }
            }

            throw $exception;
        }

        $failed = count($invalidProducts);
        $status = $dryRun
            ? 'dry_run'
            : ($failed > 0 ? 'completed_with_errors' : 'completed');

        $this->logger->log(
            $filePath,
            count($products),
            $dryRun ? 0 : $inserted + $updated,
            $failed,
            $status
        );

        return [
            'total' => count($products),
            'inserted' => $dryRun ? 0 : $inserted,
            'updated' => $dryRun ? 0 : $updated,
            'would_insert' => $dryRun ? $inserted : 0,
            'would_update' => $dryRun ? $updated : 0,
            'failed' => $failed,
            'invalid_products' => $invalidProducts,
            'status' => $status,
            'dry_run' => $dryRun,
        ];
    }
}