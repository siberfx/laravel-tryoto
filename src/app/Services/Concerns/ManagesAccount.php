<?php

namespace Siberfx\LaravelTryoto\app\Services\Concerns;

/**
 * "Authorization", "Account" and "Transactions" sections of the OTO API.
 */
trait ManagesAccount
{
    /**
     * GET /rest/v2/healthCheck
     *
     * @return array<string, mixed>|null
     */
    public function healthCheck(): ?array
    {
        return $this->call('GET', '/rest/v2/healthCheck');
    }


    /**
     * GET /rest/v2/accountInfo
     *
     * @return array<string, mixed>|null
     */
    public function accountInfo(): ?array
    {
        return $this->call('GET', '/rest/v2/accountInfo');
    }


    /**
     * POST /rest/v2/buyCredit — returns a payment link for the requested amount.
     *
     * @return array<string, mixed>|null
     */
    public function buyCredit(int|float $amount): ?array
    {
        self::requirePositive($amount, 'amount', __FUNCTION__);

        return $this->call('POST', '/rest/v2/buyCredit', ['amount' => $amount]);
    }


    /**
     * POST /rest/v2/requestMobileVerification
     *
     * @return array<string, mixed>|null
     */
    public function requestMobileVerification(string $phone): ?array
    {
        self::requireValue($phone, 'phone', __FUNCTION__);

        return $this->call('POST', '/rest/v2/requestMobileVerification', ['phone' => $phone]);
    }


    /**
     * POST /rest/v2/verifyMobileNumber
     *
     * @param  string  $token  token returned by requestMobileVerification()
     * @return array<string, mixed>|null
     */
    public function verifyMobileNumber(string $phone, string $code, string $token): ?array
    {
        self::requireValue($phone, 'phone', __FUNCTION__);
        self::requireValue($code, 'code', __FUNCTION__);
        self::requireValue($token, 'token', __FUNCTION__);

        return $this->call('POST', '/rest/v2/verifyMobileNumber', [
            'phone' => $phone,
            'code' => $code,
            'token' => $token,
        ]);
    }


    /**
     * POST /rest/v2/getShippingPriceTransactionsList
     *
     * @param  array{shipmentId?: string|int, orderId?: string|int}  $parameters  at least one of the two
     * @return array<string, mixed>|null
     */
    public function shippingPriceTransactions(array $parameters): ?array
    {
        self::requireAnyKey($parameters, ['orderId', 'shipmentId'], __FUNCTION__);

        return $this->call('POST', '/rest/v2/getShippingPriceTransactionsList', $parameters);
    }


    /**
     * GET /rest/v2/creditTransactions
     *
     * @param  array{perPage?: int, page?: int, minDate?: string, maxDate?: string, orderId?: string}  $filters  dates as yyyy-mm-dd, perPage max 100
     * @return array<string, mixed>|null
     */
    public function creditTransactions(array $filters = []): ?array
    {
        return $this->call('GET', '/rest/v2/creditTransactions', query: $filters);
    }


    /**
     * GET /rest/v2/shipmentTransactions
     *
     * @param  array{perPage?: int, page?: int, minDate?: string, maxDate?: string}  $filters  dates as yyyy-mm-dd
     * @return array<string, mixed>|null
     */
    public function shipmentTransactions(array $filters = []): ?array
    {
        return $this->call('GET', '/rest/v2/shipmentTransactions', query: $filters);
    }


    /**
     * GET /rest/v2/codTransactions — COD wallet balance and movements.
     *
     * @param  array{perPage?: int, page?: int, minDate?: string, maxDate?: string}  $filters  dates as yyyy-mm-dd, perPage max 100
     * @return array<string, mixed>|null
     */
    public function codTransactions(array $filters = []): ?array
    {
        return $this->call('GET', '/rest/v2/codTransactions', query: $filters);
    }
}
