<?php

namespace Siberfx\LaravelTryoto\app\Services\Concerns;

/**
 * "Stock Management" section of the OTO API.
 */
trait ManagesStock
{
    /**
     * POST /rest/v2/updateStockQuantity
     *
     * @param  array{actionType?: string, locationCode?: string, sku: string, qty: int}  $parameters
     * @return array<string, mixed>|null
     */
    public function updateStockQuantity(array $parameters): ?array
    {
        self::requireKeys($parameters, ['sku', 'qty'], __FUNCTION__);

        return $this->call('POST', '/rest/v2/updateStockQuantity', $parameters);
    }


    /**
     * GET /rest/v2/checkInventoryStock — stock per location.
     *
     * @param  string|list<string>  $skus  a sku, a comma separated list or an array
     * @return array<string, mixed>|null
     */
    public function checkInventoryStock(string|array $skus): ?array
    {
        self::requireList($skus, 'skus', __FUNCTION__);

        return $this->call('GET', '/rest/v2/checkInventoryStock', query: ['sku' => implode(',', (array) $skus)]);
    }


    /**
     * GET /rest/v2/checkGlobalStock — total stock across all locations.
     *
     * @param  string|list<string>  $skus  a sku, a comma separated list or an array
     * @return array<string, mixed>|null
     */
    public function checkGlobalStock(string|array $skus): ?array
    {
        self::requireList($skus, 'skus', __FUNCTION__);

        return $this->call('GET', '/rest/v2/checkGlobalStock', query: ['sku' => implode(',', (array) $skus)]);
    }


    /**
     * POST /rest/v2/createInventoryOrder — inbound/outbound inventory movement.
     *
     * @param  array<string, mixed>  $parameters  action, locationCode and items are required; binLocationName, orderDate,
     *                                            deliveryDate, waybillNumber, description
     * @return array<string, mixed>|null
     */
    public function createInventoryOrder(array $parameters): ?array
    {
        self::requireKeys($parameters, ['action', 'locationCode', 'items'], __FUNCTION__);

        return $this->call('POST', '/rest/v2/createInventoryOrder', $parameters);
    }


    /**
     * POST /rest/v2/updatePackingStatus
     *
     * @return array<string, mixed>|null
     */
    public function updatePackingStatus(string|int $orderId, string $packingStatus): ?array
    {
        self::requireValue($orderId, 'orderId', __FUNCTION__);
        self::requireValue($packingStatus, 'packingStatus', __FUNCTION__);

        return $this->call('POST', '/rest/v2/updatePackingStatus', [
            'orderId' => $orderId,
            'packingStatus' => $packingStatus,
        ]);
    }


    /**
     * POST /rest/v2/getPackingOrders — orders ready for packing in a warehouse.
     *
     * @return array<string, mixed>|null
     */
    public function getPackingOrders(string $warehouseCode): ?array
    {
        self::requireValue($warehouseCode, 'warehouseCode', __FUNCTION__);

        return $this->call('POST', '/rest/v2/getPackingOrders', ['warehouseCode' => $warehouseCode]);
    }


    /**
     * POST /rest/v2/availableStoresForPickup
     *
     * @param  list<array<string, mixed>>  $items
     * @return array<string, mixed>|null
     */
    public function availableStoresForPickup(array $items, ?string $selectedCity = null): ?array
    {
        self::requireFilled($items, 'items', __FUNCTION__);

        return $this->call('POST', '/rest/v2/availableStoresForPickup', self::withoutEmpty([
            'items' => $items,
            'selectedCity' => $selectedCity,
        ]));
    }


    /**
     * POST /rest/v2/availableCitiesForPickup
     *
     * @param  array<string, mixed>  $parameters
     * @return array<string, mixed>|null
     */
    public function availableCitiesForPickup(array $parameters = []): ?array
    {
        return $this->call('POST', '/rest/v2/availableCitiesForPickup', $parameters);
    }
}
