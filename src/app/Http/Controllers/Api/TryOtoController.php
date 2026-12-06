<?php

namespace Siberfx\LaravelTryoto\app\Http\Controllers\Api;

use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Siberfx\LaravelTryoto\app\Events\TryotoWebhookReceived;
use Siberfx\LaravelTryoto\app\Services\TryotoService;
use Siberfx\LaravelTryoto\app\Support\RequestLogger;
use Throwable;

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
     * A payload that was already processed within webhook.idempotency_ttl minutes is acknowledged
     * with 200 but not dispatched again.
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

        if (empty($config['verify_signature'])) {
            self::warnAboutUnverifiedWebhooks();
        } elseif (!TryotoService::verifyWebhookSignature($payload, (string) ($config['secret_key'] ?? ''))) {
            return response()->json(['success' => false, 'message' => 'Invalid signature'], 401);
        }

        if (empty($payload)) {
            return response()->json(['success' => false, 'message' => 'Empty payload'], 422);
        }

        // OTO retries deliveries it considers failed: process each distinct payload only once
        $ttl = (int) ($config['idempotency_ttl'] ?? 1440);
        $key = $ttl > 0 ? 'tryoto_webhook_' . hash('sha256', self::fingerprint($payload)) : null;

        if ($key !== null && !Cache::add($key, Carbon::now()->getTimestamp(), Carbon::now()->addMinutes($ttl))) {
            return response()->json(['success' => true, 'duplicate' => true]);
        }

        try {
            // orderId, status, trackingNumber, brandedTrackingURL, driverName, printAWBURL, timestamp, ...
            TryotoWebhookReceived::dispatch($payload);
        } catch (Throwable $exception) {
            // let OTO's retry be processed instead of being dropped as a duplicate
            if ($key !== null) {
                Cache::forget($key);
            }

            throw $exception;
        }

        return response()->json(['success' => true]);
    }

    /**
     * In production, log (at most once a day) that webhook signatures are not being checked:
     * anyone who knows the callback URL could then fake order updates.
     */
    protected static function warnAboutUnverifiedWebhooks(): void
    {
        if (!app()->isProduction() || !Cache::add('tryoto_webhook_unverified_warning', true, Carbon::now()->addDay())) {
            return;
        }

        RequestLogger::fromConfig()->warning(
            'webhook signature verification is off in production: set TRYOTO_WEBHOOK_SECRET and TRYOTO_WEBHOOK_VERIFY_SIGNATURE=true',
            ['authorization_key_set' => trim((string) config('laravel-tryoto.tryoto.webhook.authorization_key', '')) !== ''],
        );
    }

    /**
     * The payload with its keys sorted at every level, so the same webhook always produces the
     * same idempotency key whatever the key order.
     *
     * @param  array<array-key, mixed>  $payload
     */
    protected static function fingerprint(array $payload): string
    {
        $sort = static function (array $values) use (&$sort): array {
            ksort($values);

            return array_map(static fn ($value) => is_array($value) ? $sort($value) : $value, $values);
        };

        return (string) json_encode($sort($payload));
    }
}
