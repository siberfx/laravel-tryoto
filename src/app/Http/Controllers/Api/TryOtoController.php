<?php

namespace Siberfx\LaravelTryoto\app\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Siberfx\LaravelTryoto\app\Events\TryotoWebhookReceived;
use Siberfx\LaravelTryoto\app\Services\TryotoService;

/**
 * The package's two HTTP endpoints. Everything else (creating orders, shipments, ...) belongs in
 * your own controllers: inject TryotoService there, see "Quick start" in the README.
 */
class TryOtoController
{
    /**
     * GET /tryoto/set-webhook — register the webhook from the "webhook" config section.
     *
     * Protected by tryoto.routes.set_webhook.middleware (auth + the manage-tryoto-webhooks gate
     * by default).
     */
    public function setWebhook(TryotoService $service): JsonResponse
    {
        return response()->json($service->setWebhook());
    }


    /**
     * Receives OTO webhook calls (orderStatus, shipmentError, newOrders, walletTransaction).
     *
     * When an authorization key is configured the Authorization header must match it, and when
     * signature verification is enabled the HmacSHA256 signature must match the secret key.
     * Accepted payloads are dispatched as a TryotoWebhookReceived event — listen to it in your app.
     */
    public function listenWebhook(Request $request): JsonResponse
    {
        $config = config('laravel-tryoto.tryoto.webhook', []);
        $payload = $request->all();

        $authorizationKey = (string) ($config['authorization_key'] ?? '');
        if ($authorizationKey !== '') {
            $header = (string) $request->header('Authorization', '');

            if (!hash_equals($authorizationKey, $header) && !hash_equals('Bearer ' . $authorizationKey, $header)) {
                return response()->json(['success' => false, 'message' => 'Unauthorized'], 401);
            }
        }

        if (!empty($config['verify_signature'])
            && !TryotoService::verifyWebhookSignature($payload, (string) ($config['secret_key'] ?? ''))) {
            return response()->json(['success' => false, 'message' => 'Invalid signature'], 401);
        }

        if (empty($payload)) {
            return response()->json(['success' => false, 'message' => 'Empty payload'], 422);
        }

        // orderId, status, trackingNumber, brandedTrackingURL, driverName, printAWBURL, timestamp, ...
        TryotoWebhookReceived::dispatch($payload);

        return response()->json(['success' => true]);
    }
}
