<?php declare(strict_types=1);

namespace App\Importer;

use RuntimeException;

class CsvReader
{
    public function read(string $filePath): array
    {
        if (!is_file($filePath)) {
            throw new RuntimeException(
                "CSV file does not exist: {$filePath}"
            );
        }

        $handle = fopen($filePath, 'r');

        if ($handle === false) {
            throw new RuntimeException(
                "Unable to open CSV file: {$filePath}"
            );
        }

        try {
            $headers = fgetcsv($handle, null, ',', '"', '');

            if ($headers === false) {
                throw new RuntimeException('CSV file is empty.');
            }

            // Remove UTF-8 BOM from the first header, if present.
            $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', $headers[0]);

            $headers = array_map(
                static fn(string $header): string =>
                    strtolower(trim($header)),
                $headers
            );

            $requiredHeaders = ['sku', 'name', 'price', 'stock'];

            if ($headers !== $requiredHeaders) {
                throw new RuntimeException(
                    'Invalid CSV headers. Expected: ' .
                    implode(', ', $requiredHeaders)
                );
            }

            $products = [];
            $lineNumber = 1;

            while (($row = fgetcsv($handle, null, ',', '"', '')) !== false) {
                $lineNumber++;

                if ($row === [null] || $row === []) {
                    continue;
                }

                if (count($row) !== count($headers)) {
                    throw new RuntimeException(
                        "Invalid number of columns on line {$lineNumber}."
                    );
                }

                $product = array_combine($headers, $row);

                $products[] = array_map(
                    static fn(?string $value): string =>
                        trim($value ?? ''),
                    $product
                );
            }

            return $products;
        } finally {
            fclose($handle);
        }
    }
}
