<?php

namespace Siberfx\LaravelTryoto\app\Data;

/**
 * Response of getDeliveryFee(), checkDeliveryFee() and checkOTODeliveryFee(): the delivery
 * options OTO offers, under "deliveryCompany".
 *
 * $fees = $oto->callDto(DeliveryFee::class, 'POST', '/rest/v2/getDeliveryFee', ['orderId' => 'A-1']);
 * $option = $fees->cheapest();
 * $oto->createShipment('A-1', $option['deliveryOptionId']);
 */
class DeliveryFee extends Data
{
    /**
     * Every delivery option, as returned by OTO (deliveryOptionId, deliveryOptionName,
     * deliveryCompanyName, price, avgDeliveryTime, ...).
     *
     * @return list<array<string, mixed>>
     */
    public function options(): array
    {
        $options = $this->get('deliveryCompany', $this->get('deliveryCompanies', []));

        return is_array($options) ? array_values(array_filter($options, 'is_array')) : [];
    }

    public function isEmpty(): bool
    {
        return $this->options() === [];
    }

    /**
     * The option with the lowest price, or null when OTO offered none.
     *
     * @return array<string, mixed>|null
     */
    public function cheapest(): ?array
    {
        $options = array_filter($this->options(), static fn (array $option) => is_numeric($option['price'] ?? null));

        if ($options === []) {
            return null;
        }

        usort($options, static fn (array $a, array $b) => (float) $a['price'] <=> (float) $b['price']);

        return $options[0];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function option(int|string $deliveryOptionId): ?array
    {
        foreach ($this->options() as $option) {
            if ((string) ($option['deliveryOptionId'] ?? '') === (string) $deliveryOptionId) {
                return $option;
            }
        }

        return null;
    }
}
