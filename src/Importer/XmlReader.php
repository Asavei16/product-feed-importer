<?php

declare(strict_types=1);

namespace App\Importer;

use RuntimeException;

final class XmlReader implements ProductFeedReader
{
    public function read(string $filePath): array
    {
        if (!is_file($filePath) || !is_readable($filePath)) {
            throw new RuntimeException('XML file does not exist or cannot be read.');
        }

        $previous = libxml_use_internal_errors(true);

        try {
            $xml = simplexml_load_file(
                $filePath,
                'SimpleXMLElement',
                LIBXML_NONET | LIBXML_NOBLANKS
            );

            if ($xml === false) {
                throw new RuntimeException('Invalid XML file.');
            }

            if (isset($xml->product)) {
                $nodes = $xml->product;
            } elseif ($xml->getName() === 'product') {
                $nodes = [$xml];
            } else {
                throw new RuntimeException('XML must contain product elements.');
            }

            $products = [];

            foreach ($nodes as $item) {
                $products[] = [
                    'sku' => (string) ($item->sku ?? ''),
                    'name' => (string) ($item->name ?? ''),
                    'price' => (string) ($item->price ?? ''),
                    'stock' => (string) ($item->stock ?? ''),
                ];
            }

            return $products;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }
}
