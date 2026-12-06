<?php

namespace Siberfx\LaravelTryoto\app\Services\Concerns;

/**
 * "Products" section of the OTO API (products and boxes).
 */
trait ManagesProducts
{
    /**
     * POST /rest/v2/createProduct
     *
     * @param  array<string, mixed>  $product  productName and sku are required; price, taxAmount, barcode, secondBarcode,
     *                                         description, brandId, category, productImage, packagingMaterial,
     *                                         customAttributes
     * @return array<string, mixed>|null
     */
    public function createProduct(array $product): ?array
    {
        self::requireKeys($product, ['productName', 'sku'], __FUNCTION__);

        return $this->call('POST', '/rest/v2/createProduct', $product);
    }


    /**
     * POST /rest/v2/productList
     *
     * @return array<string, mixed>|null
     */
    public function productList(int $currentPage = 1, int $pageSize = 50): ?array
    {
        return $this->call('POST', '/rest/v2/productList', [
            'pageSize' => $pageSize,
            'currentPage' => $currentPage,
        ]);
    }


    /**
     * POST /rest/v2/addBox — dimensions in cm.
     *
     * @return array<string, mixed>|null
     */
    public function addBox(string $name, int|float $length, int|float $width, int|float $height): ?array
    {
        self::validateBox($name, $length, $width, $height, __FUNCTION__);

        return $this->call('POST', '/rest/v2/addBox', compact('name', 'length', 'width', 'height'));
    }


    /**
     * POST /rest/v2/updateBox — the box is identified by name.
     *
     * @return array<string, mixed>|null
     */
    public function updateBox(string $name, int|float $length, int|float $width, int|float $height): ?array
    {
        self::validateBox($name, $length, $width, $height, __FUNCTION__);

        return $this->call('POST', '/rest/v2/updateBox', compact('name', 'length', 'width', 'height'));
    }


    /**
     * GET /rest/v2/getBox — all boxes, or a single one by name.
     *
     * @return array<string, mixed>|null
     */
    public function getBox(?string $name = null): ?array
    {
        return $this->call('GET', '/rest/v2/getBox', query: ['name' => $name]);
    }


    private static function validateBox(string $name, int|float $length, int|float $width, int|float $height, string $method): void
    {
        self::requireValue($name, 'name', $method);
        self::requirePositive($length, 'length', $method);
        self::requirePositive($width, 'width', $method);
        self::requirePositive($height, 'height', $method);
    }
}
