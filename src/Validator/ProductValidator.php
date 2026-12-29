<?php

declare(strict_types=1);

namespace App\Validator;

final class ProductValidator
{
    /**
     * @return string[]
     */
    public function validate(array $product): array
    {
        $errors = [];

        $sku = trim((string) ($product['sku'] ?? ''));
        $name = trim((string) ($product['name'] ?? ''));
        $price = trim((string) ($product['price'] ?? ''));
        $stock = trim((string) ($product['stock'] ?? ''));

        if ($sku === '') {
            $errors[] = 'SKU is required.';
        } elseif (strlen($sku) > 100) {
            $errors[] = 'SKU must not exceed 100 characters.';
        }

        if ($name === '') {
            $errors[] = 'Product name is required.';
        } elseif (mb_strlen($name) > 255) {
            $errors[] = 'Product name must not exceed 255 characters.';
        }

        if ($price === '' || !is_numeric($price) || (float) $price < 0) {
            $errors[] = 'Price must be a valid non-negative number.';
        } elseif (strlen((string) (int) floor((float) $price)) > 10) {
            $errors[] = 'Price is too large.';
        }

        if (
            $stock === ''
            || filter_var($stock, FILTER_VALIDATE_INT) === false
            || (int) $stock < 0
        ) {
            $errors[] = 'Stock must be a non-negative integer.';
        }

        return $errors;
    }

    public function isValid(array $product): bool
    {
        return $this->validate($product) === [];
    }
}
