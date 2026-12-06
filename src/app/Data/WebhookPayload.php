<?php

namespace Siberfx\LaravelTryoto\app\Data;

use Siberfx\LaravelTryoto\app\Events\TryotoWebhookReceived;
use Siberfx\LaravelTryoto\app\Services\TryotoService;

/**
 * An incoming OTO webhook, available as $event->data() in TryotoWebhookReceived listeners.
 *
 * Accessors read the right field for each webhook type: newOrders payloads nest the order
 * under "order", walletTransaction payloads use transactionStatus instead of status.
 */
class WebhookPayload extends Data
{
    /**
     * orderStatus, shipmentError, newOrders or walletTransaction.
     */
    public function type(): string
    {
        return TryotoWebhookReceived::detectType($this->attributes);
    }

    public function orderId(): ?string
    {
        return $this->string('orderId') ?? $this->string('order.incrementId');
    }

    public function status(): ?string
    {
        return $this->string('status') ?? $this->string('transactionStatus') ?? $this->string('order.status');
    }

    public function trackingNumber(): ?string
    {
        return $this->string('trackingNumber');
    }

    public function trackingUrl(): ?string
    {
        return $this->string('brandedTrackingURL');
    }

    public function timestamp(): ?string
    {
        return $this->string('timestamp');
    }

    public function errorMessage(): ?string
    {
        return $this->string('errorMessage');
    }

    public function verifySignature(string $secretKey): bool
    {
        return TryotoService::verifyWebhookSignature($this->attributes, $secretKey);
    }
}
