<?php

namespace Siberfx\LaravelTryoto\app\Services\Concerns;

/**
 * Coverage, cities and delivery-estimation endpoints ("Carrier Integrations" and
 * "National Address" sections of the OTO API).
 */
trait ManagesLocations
{
    /**
     * POST /rest/v2/checkCoverage
     *
     * @param  array<string, mixed>  $parameters
     * @return array<string, mixed>|null
     */
    public function checkCoverage(array $parameters): ?array
    {
        self::requireFilled($parameters, 'parameters', __FUNCTION__);

        return $this->call('POST', '/rest/v2/checkCoverage', $parameters);
    }


    /**
     * POST /rest/v2/availableCities
     *
     * @return array<string, mixed>|null
     */
    public function availableCities(?int $limit = null): ?array
    {
        return $this->call('POST', '/rest/v2/availableCities', self::withoutEmpty(['limit' => $limit]));
    }


    /**
     * POST /rest/v2/availableTimeslots
     *
     * @param  array{serviceType?: string, packageSize?: string, lat?: float|string, lon?: float|string}  $parameters
     * @return array<string, mixed>|null
     */
    public function availableTimeslots(array $parameters): ?array
    {
        self::requireFilled($parameters, 'parameters', __FUNCTION__);

        return $this->call('POST', '/rest/v2/availableTimeslots', $parameters);
    }


    /**
     * POST /rest/v2/getCities
     *
     * @param  string  $country  ISO country code, e.g. "SA"
     * @return array<string, mixed>|null
     */
    public function getCities(string $country, int $page = 1, int $perPage = 100): ?array
    {
        self::requireValue($country, 'country', __FUNCTION__);

        return $this->call('POST', '/rest/v2/getCities', [
            'country' => $country,
            'perPage' => $perPage,
            'page' => $page,
        ]);
    }


    /**
     * POST /rest/v2/getDeliveryEstimation
     *
     * @param  array{calculationData?: array<string, mixed>, deliveryCompanySettingsId?: int|string, slaMethodType?: string}  $parameters
     * @return array<string, mixed>|null
     */
    public function getDeliveryEstimation(array $parameters): ?array
    {
        self::requireFilled($parameters, 'parameters', __FUNCTION__);

        return $this->call('POST', '/rest/v2/getDeliveryEstimation', $parameters);
    }


    /**
     * POST /rest/v2/aiEstimatedDeliveryDates
     *
     * @param  array{weight?: int|float, originCity?: string, destinationCity?: string, height?: int|float, width?: int|float, length?: int|float, includeEstimatedDates?: bool}  $parameters
     * @return array<string, mixed>|null
     */
    public function aiEstimatedDeliveryDates(array $parameters): ?array
    {
        self::requireFilled($parameters, 'parameters', __FUNCTION__);

        return $this->call('POST', '/rest/v2/aiEstimatedDeliveryDates', $parameters);
    }


    /**
     * POST /rest/v2/getNationalAddressFromShortCode — Saudi national address lookup.
     *
     * @return array<string, mixed>|null
     */
    public function nationalAddressFromShortCode(string $shortAddressCode): ?array
    {
        self::requireValue($shortAddressCode, 'shortAddressCode', __FUNCTION__);

        return $this->call('POST', '/rest/v2/getNationalAddressFromShortCode', ['shortAddressCode' => $shortAddressCode]);
    }
}
