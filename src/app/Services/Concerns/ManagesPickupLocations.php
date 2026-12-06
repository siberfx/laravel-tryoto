<?php

namespace Siberfx\LaravelTryoto\app\Services\Concerns;

/**
 * "Pickup Locations" section of the OTO API.
 */
trait ManagesPickupLocations
{
    /**
     * POST /rest/v2/createPickupLocation
     *
     * @param  array<string, mixed>  $location  code is required; type (warehouse|branch), name, mobile, address, contactName,
     *                                          contactEmail, lat, lon, city, country, street, district, postcode,
     *                                          servingRadius, brandName, ...
     * @return array<string, mixed>|null
     */
    public function createPickupLocation(array $location): ?array
    {
        self::requireKeys($location, ['code'], __FUNCTION__);

        return $this->call('POST', '/rest/v2/createPickupLocation', $location);
    }


    /**
     * POST /rest/v2/updatePickupLocation — identified by "code".
     *
     * @param  array<string, mixed>  $location
     * @return array<string, mixed>|null
     */
    public function updatePickupLocation(array $location): ?array
    {
        self::requireKeys($location, ['code'], __FUNCTION__);

        return $this->call('POST', '/rest/v2/updatePickupLocation', $location);
    }


    /**
     * GET /rest/v2/getPickupLocationList
     *
     * @param  array{minDate?: string, maxDate?: string, status?: string}  $filters  dates as yyyy-mm-dd
     * @return array<string, mixed>|null
     */
    public function getPickupLocationList(array $filters = []): ?array
    {
        return $this->call('GET', '/rest/v2/getPickupLocationList', query: $filters);
    }


    /**
     * POST /rest/v2/pickupLocationWorkingHours — add or update working hours.
     *
     * @param  list<array<string, mixed>>  $pickupLocations  list of locations with their working hours, as documented
     * @return array<string, mixed>|null
     */
    public function pickupLocationWorkingHours(array $pickupLocations): ?array
    {
        self::requireFilled($pickupLocations, 'pickupLocations', __FUNCTION__);

        return $this->call('POST', '/rest/v2/pickupLocationWorkingHours', ['pickupLocations' => $pickupLocations]);
    }
}
