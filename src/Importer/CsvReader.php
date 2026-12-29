<?php

declare(strict_types=1);

namespace App\Importer;

use RuntimeException;

final class CsvReader implements ProductFeedReader
{
    private const REQUIRED_HEADERS = ['sku', 'name', 'price', 'stock'];

    public function read(string $filePath): array
    {
        if (!is_file($filePath) || !is_readable($filePath)) {
            throw new RuntimeException('CSV file does not exist or cannot be read.');
        }

        $handle = fopen($filePath, 'rb');

        if ($handle === false) {
            throw new RuntimeException('Unable to open CSV file.');
        }

        try {
            $headers = fgetcsv($handle, null, ',', '"', '');

            if ($headers === false) {
                throw new RuntimeException('CSV file is empty.');
            }

            $headers = array_map(
                static fn ($header): string => strtolower(trim((string) $header)),
                $headers
            );

            if (isset($headers[0])) {
                $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', $headers[0]) ?? $headers[0];
            }

            if (count($headers) !== count(array_unique($headers))) {
                throw new RuntimeException('CSV contains duplicate column names.');
            }

            foreach (self::REQUIRED_HEADERS as $required) {
                if (!in_array($required, $headers, true)) {
                    throw new RuntimeException("Missing required CSV column: {$required}");
                }
            }

            $products = [];
            $line = 1;

            while (($row = fgetcsv($handle, null, ',', '"', '')) !== false) {
                $line++;

                if ($row === [null] || $row === []) {
                    continue;
                }

                if (count($row) !== count($headers)) {
                    throw new RuntimeException(
                        "CSV line {$line} has an unexpected number of columns."
                    );
                }

                $mapped = array_combine($headers, $row);
                if ($mapped === false) {
                    throw new RuntimeException("Unable to parse CSV line {$line}.");
                }

                $products[] = [
                    'sku' => $mapped['sku'],
                    'name' => $mapped['name'],
                    'price' => $mapped['price'],
                    'stock' => $mapped['stock'],
                ];
            }

            return $products;

        } finally {
            fclose($handle);
        }
    }
}
