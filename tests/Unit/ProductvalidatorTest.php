<?php

declare(strict_types=1);

use App\Validator\ProductValidator;
use PHPUnit\Framework\TestCase;

final class ProductValidatorTest extends TestCase
{
    private ProductValidator $validator;

    protected function setUp(): void
    {
        $this->validator = new ProductValidator();
    }

    public function testValidProductReturnsNoErrors(): void
    {
        $product = [
            'sku' => 'SKU-001',
            'name' => 'Wireless Mouse',
            'price' => '99.99',
            'stock' => '25',
        ];

        $this->assertSame([], $this->validator->validate($product));
    }

    public function testInvalidProductReturnsAllErrors(): void
    {
        $product = [
            'sku' => '',
            'name' => '',
            'price' => '-10',
            'stock' => '-5',
        ];

        $errors = $this->validator->validate($product);

        $this->assertCount(4, $errors);
        $this->assertContains('SKU is required.', $errors);
        $this->assertContains('Product name is required.', $errors);
        $this->assertContains(
            'Price must be a valid non-negative number.',
            $errors
        );
        $this->assertContains(
            'Stock must be a non-negative integer.',
            $errors
        );
    }

    public function testProductWithInvalidPriceIsRejected(): void
    {
        $product = [
            'sku' => 'SKU-002',
            'name' => 'Keyboard',
            'price' => 'abc',
            'stock' => '10',
        ];

        $this->assertContains(
            'Price must be a valid non-negative number.',
            $this->validator->validate($product)
        );
    }

    public function testProductWithDecimalStockIsRejected(): void
    {
        $product = [
            'sku' => 'SKU-003',
            'name' => 'Monitor',
            'price' => '500',
            'stock' => '10.5',
        ];

        $this->assertContains(
            'Stock must be a non-negative integer.',
            $this->validator->validate($product)
        );
    }

    public function testIsValidReturnsTrueForValidProduct(): void
    {
        $product = [
            'sku' => 'SKU-004',
            'name' => 'USB Cable',
            'price' => '19.99',
            'stock' => '100',
        ];

        $this->assertTrue($this->validator->isValid($product));
    }

    public function testIsValidReturnsFalseForInvalidProduct(): void
    {
        $product = [
            'sku' => '',
            'name' => 'USB Cable',
            'price' => '19.99',
            'stock' => '100',
        ];

        $this->assertFalse($this->validator->isValid($product));
    }
}