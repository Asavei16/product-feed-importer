<?php declare(strict_types=1);

namespace App\Validator;

class ProductValidator
{
    public function validate(array $product): array
    {
        $errors = [];

        // Validate SKU
        if (empty(trim($product['sku'] ?? ''))) {
            $errors[] = 'SKU is required.';
        }

        // Validate product name
        if (empty(trim($product['name'] ?? ''))) {
            $errors[] = 'Product name is required.';
        }

        // Validate price
        $price = $product['price'] ?? null;

        if ($price === null || $price === '' || !is_numeric($price)) {
            $errors[] = 'Price must be a valid number.';
        } elseif ((float) $price < 0) {
            $errors[] = 'Price cannot be negative.';
        }

        // Validate stock
        $stock = $product['stock'] ?? null;

        if (
            $stock === null ||
            $stock === '' ||
            filter_var($stock, FILTER_VALIDATE_INT) === false
        ) {
            $errors[] = 'Stock must be a valid integer.';
        } elseif ((int) $stock < 0) {
            $errors[] = 'Stock cannot be negative.';
        }

        return $errors;
    }

    public function isValid(array $product): bool
    {
        return $this->validate($product) === [];
    }
}
