<?php

declare(strict_types=1);

namespace App\Importer;

interface ProductFeedReader
{
    /**
     * @return array<int, array{sku:mixed,name:mixed,price:mixed,stock:mixed}>
     */
    public function read(string $filePath): array;
}
