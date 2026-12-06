<?php

namespace Siberfx\LaravelTryoto\app\Services\Concerns;

/**
 * "Orders" and "Customer Notifications" sections of the OTO API.
 */
trait ManagesOrders
{
    /**
     * GET /rest/v2/orders
     *
     * @param  array{status?: string, minDate?: string, maxDate?: string, perPage?: int}  $filters  dates as yyyy-mm-dd, perPage max 100
     * @return object|array<mixed>|null decoded as objects (stdClass)
     */
    public function listOrders(int $page = 1, array $filters = []): object|array|null
    {
        $query = array_merge(['perPage' => 100, 'page' => $page], $filters);

        return $this->callObject('GET', '/rest/v2/orders', query: $query);
    }


    /**
     * GET /rest/v2/orderDetails
     *
     * @return object|array<mixed>|null decoded as objects (stdClass)
     */
    public function orderDetail(string|int $orderId): object|array|null
    {
        self::requireValue($orderId, 'orderId', __FUNCTION__);

        return $this->callObject('GET', '/rest/v2/orderDetails', query: ['orderId' => $orderId]);
    }


    /**
     * POST /rest/v2/createOrder
     *
     * @param  array<string, mixed>  $body  orderId, customer and items are required; see the OTO docs for every field
     * @return array<string, mixed>|null
     */
    public function createOrder(array $body): ?array
    {
        self::requireKeys($body, ['orderId', 'customer', 'items'], __FUNCTION__);

        return $this->call('POST', '/rest/v2/createOrder', $body);
    }


    /**
     * POST /rest/v2/updateOrder
     *
     * @param  array<string, mixed>  $body  orderId plus the fields to change
     * @return array<string, mixed>|null
     */
    public function updateOrder(array $body): ?array
    {
        self::requireKeys($body, ['orderId'], __FUNCTION__);

        return $this->call('POST', '/rest/v2/updateOrder', $body);
    }


    /**
     * POST /rest/v2/cancelOrder
     *
     * @return array<string, mixed>|null
     */
    public function cancelOrder(string|int $orderId): ?array
    {
        self::requireValue($orderId, 'orderId', __FUNCTION__);

        return $this->call('POST', '/rest/v2/cancelOrder', ['orderId' => $orderId]);
    }


    /**
     * POST /rest/v2/holdOrder
     *
     * @return array<string, mixed>|null
     */
    public function holdOrder(string|int $orderId, string $reason = '', string $reasonLang = 'en'): ?array
    {
        self::requireValue($orderId, 'orderId', __FUNCTION__);

        return $this->call('POST', '/rest/v2/holdOrder', [
            'orderId' => $orderId,
            'onHoldReason' => $reason,
            'onHoldReasonLang' => $reasonLang,
        ]);
    }


    /**
     * POST /rest/v2/unHoldOrder
     *
     * @return array<string, mixed>|null
     */
    public function unHoldOrder(string|int $orderId): ?array
    {
        self::requireValue($orderId, 'orderId', __FUNCTION__);

        return $this->call('POST', '/rest/v2/unHoldOrder', ['orderId' => $orderId]);
    }


    /**
     * POST /rest/v2/updateOrderStatus
     *
     * @param  string|list<string|int>  $orderIds  comma separated string or array of order ids
     * @return array<string, mixed>|null
     */
    public function updateOrderStatus(string|array $orderIds, string $status, string $description = '', ?string $date = null): ?array
    {
        self::requireList($orderIds, 'orderIds', __FUNCTION__);
        self::requireValue($status, 'status', __FUNCTION__);

        return $this->call('POST', '/rest/v2/updateOrderStatus', self::withoutEmpty([
            'orderIds' => $orderIds,
            'status' => $status,
            'description' => $description,
            'date' => $date,
        ]));
    }


    /**
     * POST /rest/v2/checkOrderAvailability
     *
     * @param  list<int|string>  $ruleIds
     * @return array<string, mixed>|null
     */
    public function checkOrderAvailability(string|int $orderId, array $ruleIds = []): ?array
    {
        self::requireValue($orderId, 'orderId', __FUNCTION__);

        return $this->call('POST', '/rest/v2/checkOrderAvailability', self::withoutEmpty([
            'orderId' => $orderId,
            'ruleIds' => $ruleIds ?: null,
        ]));
    }


    /**
     * GET /rest/v2/orders/{orderId}/customer-notifications
     *
     * @return array<string, mixed>|null
     */
    public function customerNotifications(string|int $orderId): ?array
    {
        self::requireValue($orderId, 'orderId', __FUNCTION__);

        return $this->call('GET', '/rest/v2/orders/' . rawurlencode((string) $orderId) . '/customer-notifications');
    }
}
