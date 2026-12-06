<?php

namespace Siberfx\LaravelTryoto\app\Services\Concerns;

/**
 * "Return Shipments" section of the OTO API.
 */
trait ManagesReturns
{
    /**
     * POST /rest/v2/createReturnShipment
     *
     * @param  array{orderId: string|int, deliveryOptionId?: int|string, pickupLocationCode?: string, items?: list<array<string, mixed>>}  $parameters
     * @return array<string, mixed>|null
     */
    public function createReturnShipment(array $parameters): ?array
    {
        self::requireKeys($parameters, ['orderId'], __FUNCTION__);

        return $this->call('POST', '/rest/v2/createReturnShipment', $parameters);
    }


    /**
     * POST /rest/v2/getReturnLink
     *
     * @return array<string, mixed>|null
     */
    public function getReturnLink(string|int $orderId): ?array
    {
        self::requireValue($orderId, 'orderId', __FUNCTION__);

        return $this->call('POST', '/rest/v2/getReturnLink', ['orderId' => $orderId]);
    }


    /**
     * POST /rest/v2/getReturnDetails
     *
     * @return array<string, mixed>|null
     */
    public function getReturnDetails(string|int $orderId): ?array
    {
        self::requireValue($orderId, 'orderId', __FUNCTION__);

        return $this->call('POST', '/rest/v2/getReturnDetails', ['orderId' => $orderId]);
    }


    /**
     * POST /rest/v2/triggerReturnSms
     *
     * @return array<string, mixed>|null
     */
    public function triggerReturnSms(string|int $orderId): ?array
    {
        self::requireValue($orderId, 'orderId', __FUNCTION__);

        return $this->call('POST', '/rest/v2/triggerReturnSms', ['orderId' => $orderId]);
    }
}
