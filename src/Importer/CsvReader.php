<?php

declare(strict_types=1);

namespace App\Importer;

use RuntimeException;

class CsvReader
{
    public function read(string $filePath): array
    {
        if (!is_file($filePath) || !is_readable($filePath)) {
            throw new RuntimeException(
                'CSV file does not exist or cannot be read.'
            );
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
                static fn ($header) => strtolower(trim((string) $header)),
                $headers
            );

            // Remove UTF-8 BOM from the first header, if present.
            $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', $headers[0]);

            $requiredHeaders = ['sku', 'name', 'price', 'stock'];

            foreach ($requiredHeaders as $requiredHeader) {
                if (!in_array($requiredHeader, $headers, true)) {
                    throw new RuntimeException(
                        "Missing required CSV column: {$requiredHeader}"
                    );
                }
            }

            $products = [];

            while (($row = fgetcsv($handle, null, ',', '"', '')) !== false) {
                if ($row === [null] || $row === []) {
                    continue;
                }

                if (count($row) !== count($headers)) {
                    throw new RuntimeException(
                        'CSV row has a different number of columns than the header.'
                    );
                }

                $product = array_combine($headers, $row);

                if ($product === false) {
                    throw new RuntimeException('Unable to parse CSV row.');
                }

                $products[] = $product;
            }

            return $products;

        } finally {
            fclose($handle);
        }
    }
}
