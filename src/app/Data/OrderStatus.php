<?php

namespace Siberfx\LaravelTryoto\app\Data;

/**
 * Response of POST /rest/v2/orderStatus:
 *
 * $status = $oto->callDto(OrderStatus::class, 'POST', '/rest/v2/orderStatus', ['orderId' => 'A-1']);
 * $status->status();           // "shipmentInProgress"
 * $status->trackingNumber();   // "ASD00123"
 */
class OrderStatus extends Data
{
    /** Statuses after which OTO no longer moves the order. */
    public const array FINAL_STATUSES = ['delivered', 'returned', 'canceled', 'cancelled'];

    public function orderId(): ?string
    {
        return $this->string('orderId');
    }

    public function status(): ?string
    {
        return $this->string('status');
    }

    public function trackingNumber(): ?string
    {
        return $this->string('trackingNumber');
    }

    public function deliveryCompany(): ?string
    {
        return $this->string('deliveryCompany') ?? $this->string('deliveryCompanyName');
    }

    public function trackingUrl(): ?string
    {
        return $this->string('brandedTrackingURL') ?? $this->string('trackingURL');
    }

    public function printAwbUrl(): ?string
    {
        return $this->string('printAWBURL');
    }

    public function isDelivered(): bool
    {
        return $this->status() === 'delivered';
    }

    public function isFinal(): bool
    {
        return in_array($this->status(), self::FINAL_STATUSES, true);
    }
}
