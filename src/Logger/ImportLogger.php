<?php

declare(strict_types=1);

namespace App\Logger;

use PDO;

class ImportLogger
{
    public function __construct(
        private readonly PDO $connection
    ) {
    }

    public function log(
        string $filename,
        int $totalRows,
        int $importedRows,
        int $failedRows,
        string $status
    ): void {
        $statement = $this->connection->prepare(
            'INSERT INTO import_logs
                (filename, total_rows, imported_rows, failed_rows, status)
             VALUES
                (:filename, :total_rows, :imported_rows, :failed_rows, :status)'
        );

        $statement->execute([
            'filename' => basename($filename),
            'total_rows' => $totalRows,
            'imported_rows' => $importedRows,
            'failed_rows' => $failedRows,
            'status' => $status,
        ]);
    }

    public function getRecent(int $limit = 10): array
    {
        $limit = max(1, min($limit, 100));

        $statement = $this->connection->query(
            "SELECT * FROM import_logs
             ORDER BY id DESC
             LIMIT {$limit}"
        );

        return $statement->fetchAll();
    }
}