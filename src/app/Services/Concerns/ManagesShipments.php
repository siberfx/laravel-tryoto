<?php

namespace Siberfx\LaravelTryoto\app\Services\Concerns;

/**
 * "Shipping Prices", "Shipments", "Print" and "Tracking" sections of the OTO API.
 */
trait ManagesShipments
{
    /**
     * POST /rest/v2/checkOTODeliveryFee — prices using OTO's own carrier contracts.
     *
     * @param  array<string, mixed>  $parameters  weight, originCity, destinationCity, height, width, length, checkShippingRule, ...
     * @return array<string, mixed>|null
     */
    public function checkOTODeliveryFee(array $parameters): ?array
    {
        self::requireFilled($parameters, 'parameters', __FUNCTION__);

        return $this->call('POST', '/rest/v2/checkOTODeliveryFee', $parameters);
    }


    /**
     * POST /rest/v2/checkDeliveryFee — prices using the delivery companies activated on your account.
     *
     * @param  array<string, mixed>  $parameters  weight, totalDue, originCity, destinationCity, height, width, length, ...
     * @return array<string, mixed>|null
     */
    public function checkDeliveryFee(array $parameters): ?array
    {
        self::requireFilled($parameters, 'parameters', __FUNCTION__);

        return $this->call('POST', '/rest/v2/checkDeliveryFee', $parameters);
    }


    /**
     * POST /rest/v2/getDeliveryFee — delivery options and prices for an existing order.
     *
     * @return array<string, mixed>|null
     */
    public function getDeliveryFee(string|int $orderId): ?array
    {
        self::requireValue($orderId, 'orderId', __FUNCTION__);

        return $this->call('POST', '/rest/v2/getDeliveryFee', ['orderId' => $orderId]);
    }


    /**
     * GET /rest/v2/getDeliveryOptions
     *
     * @param  array{id?: int|string, city?: string}  $filters
     * @return array<string, mixed>|null
     */
    public function getDeliveryOptions(array $filters = []): ?array
    {
        return $this->call('GET', '/rest/v2/getDeliveryOptions', query: $filters);
    }


    /**
     * POST /rest/v2/createShipment
     *
     * @param  array<string, mixed>  $extra  any additional documented fields (e.g. serviceType)
     * @return array<string, mixed>|null
     */
    public function createShipment(string|int $orderId, string|int $deliveryOptionId, array $extra = []): ?array
    {
        self::requireValue($orderId, 'orderId', __FUNCTION__);
        self::requireValue($deliveryOptionId, 'deliveryOptionId', __FUNCTION__);

        return $this->call('POST', '/rest/v2/createShipment', array_merge([
            'orderId' => $orderId,
            'deliveryOptionId' => $deliveryOptionId,
        ], $extra));
    }


    /**
     * POST /rest/v2/cancelShipment
     *
     * @return array<string, mixed>|null
     */
    public function cancelShipment(string|int $orderId, string|int|null $shipmentId = null): ?array
    {
        self::requireValue($orderId, 'orderId', __FUNCTION__);

        return $this->call('POST', '/rest/v2/cancelShipment', self::withoutEmpty([
            'orderId' => $orderId,
            'shipmentId' => $shipmentId,
        ]));
    }


    /**
     * GET /rest/v2/print/{orderId} — returns printAWBURL for the generated AWB.
     *
     * @param  array<string, bool|string>  $options  internationalProforma, printReverseShipment (booleans are sent as "true"/"false")
     * @return array<string, mixed>|null
     */
    public function printAwb(string|int $orderId, array $options = []): ?array
    {
        self::requireValue($orderId, 'orderId', __FUNCTION__);

        $query = array_map(static fn ($value) => is_bool($value) ? ($value ? 'true' : 'false') : $value, $options);

        return $this->call('GET', '/rest/v2/print/' . rawurlencode((string) $orderId), query: $query);
    }


    /**
     * POST /rest/v2/printLabel
     *
     * @param  string  $type  proforma, awb, orderDetailsTemplate or return-order
     * @param  bool  $returnUrl  true returns a URL instead of the raw document content
     * @return array<string, mixed>|null
     */
    public function printLabel(string|int $orderId, string $type = 'awb', bool $returnUrl = true): ?array
    {
        self::requireValue($orderId, 'orderId', __FUNCTION__);

        return $this->call('POST', '/rest/v2/printLabel', [
            'orderId' => $orderId,
            'type' => $type,
            'returnURL' => $returnUrl,
        ]);
    }


    /**
     * POST /rest/v2/orderStatus — current status / tracking of an order.
     *
     * @param  array<string, mixed>  $extra  e.g. ['labelType' => 'ZPL']
     * @return array<string, mixed>|null
     */
    public function orderStatus(string|int $orderId, array $extra = []): ?array
    {
        self::requireValue($orderId, 'orderId', __FUNCTION__);

        return $this->call('POST', '/rest/v2/orderStatus', array_merge(['orderId' => $orderId], $extra));
    }


    /**
     * POST /rest/v2/orderHistory
     *
     * @param  array<array-key, string|int>  $orderIds
     * @return array<string, mixed>|null
     */
    public function orderHistory(array $orderIds): ?array
    {
        self::requireList($orderIds, 'orderIds', __FUNCTION__);

        return $this->call('POST', '/rest/v2/orderHistory', ['orderIds' => array_values($orderIds)]);
    }


    /**
     * POST /rest/v2/trackShipment
     *
     * @param  array{trackingNumber: string, deliveryCompanyName?: string, statusHistory?: bool, brandName?: string}  $parameters
     * @return array<string, mixed>|null
     */
    public function trackShipment(array $parameters): ?array
    {
        self::requireKeys($parameters, ['trackingNumber'], __FUNCTION__);

        return $this->call('POST', '/rest/v2/trackShipment', $parameters);
    }
}
