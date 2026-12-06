<?php

use Illuminate\Support\Facades\Event;
use Siberfx\LaravelTryoto\app\Events\TryotoWebhookReceived;
use Siberfx\LaravelTryoto\app\Services\TryotoService;

function signedPayload(string $secret = 'secret', array $overrides = []): array
{
    $payload = array_merge([
        'orderId' => '1234',
        'status' => 'delivered',
        'timestamp' => '1595941360328',
        'trackingNumber' => 'ASD00123',
    ], $overrides);

    $payload['signature'] = base64_encode(hash_hmac(
        'sha256',
        "{$payload['orderId']}:{$payload['status']}:{$payload['timestamp']}",
        $secret,
        true,
    ));

    return $payload;
}

describe('registering webhooks', function () {
    it('registers the package callback route by default', function () {
        $this->fakeOto(['success' => true, 'id' => '59']);

        $result = $this->oto()->setWebhook();

        $request = lastApiRequest();
        expect($request->method())->toBe('POST')
            ->and($request->url())->toBe('https://api.tryoto.com/rest/v2/webhook')
            ->and($request->header('Authorization'))->toBe(['Bearer access-token'])
            ->and(jsonBody($request))->toBe([
                'method' => 'post',
                'url' => route('tryoto.callback'),
                'orderPrefix' => '',
                'timestampFormat' => 'yyyy-MM-dd HH:mm:ss',
                'secretKey' => '',
                'authorizationKey' => '',
                'webhookType' => 'orderStatus',
            ])
            ->and($result)->toBe(['success' => true, 'id' => '59']);
    });

    it('reads its defaults from config', function () {
        config(['laravel-tryoto.tryoto.webhook' => [
            'url' => 'https://shop.test/oto',
            'type' => 'shipmentError',
            'secret_key' => 'sec',
            'authorization_key' => 'auth',
            'timestamp_format' => 'yyyy-MM-dd',
            'order_prefix' => 'shop-',
        ]]);
        $this->fakeOto();

        $this->oto()->setWebhook();

        expect(jsonBody(lastApiRequest()))->toMatchArray([
            'url' => 'https://shop.test/oto',
            'webhookType' => 'shipmentError',
            'secretKey' => 'sec',
            'authorizationKey' => 'auth',
            'timestampFormat' => 'yyyy-MM-dd',
            'orderPrefix' => 'shop-',
        ]);
    });

    it('accepts overrides', function () {
        $this->fakeOto();

        $this->oto()->setWebhook(['webhookType' => 'walletTransaction', 'method' => 'put']);

        expect(jsonBody(lastApiRequest()))->toMatchArray(['webhookType' => 'walletTransaction', 'method' => 'put']);
    });

    it('updates a webhook with the required fields filled in', function () {
        $this->fakeOto();

        $this->oto()->updateWebhook(59, ['webhookType' => 'newOrders', 'id' => 'ignored']);

        $request = lastApiRequest();
        expect($request->method())->toBe('PUT')
            ->and(jsonBody($request))->toMatchArray([
                'id' => 59,
                'method' => 'post',
                'url' => route('tryoto.callback'),
                'webhookType' => 'newOrders',
            ]);
    });
});

describe('signature verification', function () {
    it('accepts a valid HmacSHA256 signature', function () {
        expect(TryotoService::verifyWebhookSignature(signedPayload('secret'), 'secret'))->toBeTrue();
    });

    it('rejects invalid signatures', function (array $payload, string $secret) {
        expect(TryotoService::verifyWebhookSignature($payload, $secret))->toBeFalse();
    })->with([
        'wrong secret' => [fn () => signedPayload('other'), 'secret'],
        'tampered status' => [fn () => array_merge(signedPayload('secret'), ['status' => 'returned']), 'secret'],
        'missing signature' => [fn () => array_diff_key(signedPayload('secret'), ['signature' => true]), 'secret'],
        'non string signature' => [fn () => array_merge(signedPayload('secret'), ['signature' => ['x']]), 'secret'],
        'empty secret' => [fn () => signedPayload(''), ''],
    ]);

    it('signs wallet transactions with transactionStatus', function () {
        $payload = ['orderId' => 'OID-1', 'transactionStatus' => 'completed', 'timestamp' => 1767011253000];
        $payload['signature'] = base64_encode(hash_hmac('sha256', 'OID-1:completed:1767011253000', 'secret', true));

        expect(TryotoService::verifyWebhookSignature($payload, 'secret'))->toBeTrue();
    });

    it('signs new orders with the nested order id and status', function () {
        $payload = ['order' => ['incrementId' => 'OID-9', 'status' => 'assignedToWarehouse'], 'timestamp' => 1742822768001];
        $payload['signature'] = base64_encode(hash_hmac('sha256', 'OID-9:assignedToWarehouse:1742822768001', 'secret', true));

        expect(TryotoService::verifyWebhookSignature($payload, 'secret'))->toBeTrue();
    });

    it('signs payloads without a status (shipmentError)', function () {
        $payload = signedPayload('secret', ['status' => '']);
        unset($payload['status']);

        expect(TryotoService::verifyWebhookSignature($payload, 'secret'))->toBeTrue();
    });
});

describe('receiving webhooks', function () {
    beforeEach(fn () => Event::fake([TryotoWebhookReceived::class]));

    it('dispatches an event for accepted calls', function (string $method) {
        $this->json($method, '/tryoto/webhook/callback', signedPayload())
            ->assertOk()
            ->assertExactJson(['success' => true]);

        Event::assertDispatched(TryotoWebhookReceived::class, fn (TryotoWebhookReceived $event) => $event->payload['orderId'] === '1234'
            && $event->payload['trackingNumber'] === 'ASD00123');
    })->with(['POST', 'PUT']);

    it('rejects empty payloads', function () {
        $this->postJson('/tryoto/webhook/callback', [])->assertStatus(422);

        Event::assertNotDispatched(TryotoWebhookReceived::class);
    });

    it('requires the configured authorization key', function (array $headers, int $status) {
        config(['laravel-tryoto.tryoto.webhook.authorization_key' => 'auth-key']);

        $this->postJson('/tryoto/webhook/callback', signedPayload(), $headers)->assertStatus($status);
    })->with([
        'missing header' => [[], 401],
        'wrong key' => [['Authorization' => 'nope'], 401],
        'raw key' => [['Authorization' => 'auth-key'], 200],
        'bearer key' => [['Authorization' => 'Bearer auth-key'], 200],
    ]);

    it('verifies the signature when enabled', function () {
        config([
            'laravel-tryoto.tryoto.webhook.secret_key' => 'secret',
            'laravel-tryoto.tryoto.webhook.verify_signature' => true,
        ]);

        $this->postJson('/tryoto/webhook/callback', signedPayload('wrong'))->assertStatus(401);
        $this->postJson('/tryoto/webhook/callback', signedPayload('secret'))->assertOk();

        Event::assertDispatchedTimes(TryotoWebhookReceived::class, 1);
    });

    it('ignores the signature when verification is disabled', function () {
        config(['laravel-tryoto.tryoto.webhook.secret_key' => 'secret']);

        $this->postJson('/tryoto/webhook/callback', signedPayload('wrong'))->assertOk();
    });
});

describe('idempotency', function () {
    beforeEach(fn () => Event::fake([TryotoWebhookReceived::class]));

    it('acknowledges a duplicate without dispatching it again', function () {
        $payload = signedPayload();

        $this->postJson('/tryoto/webhook/callback', $payload)->assertOk()->assertExactJson(['success' => true]);
        $this->postJson('/tryoto/webhook/callback', $payload)->assertOk()->assertExactJson(['success' => true, 'duplicate' => true]);

        Event::assertDispatchedTimes(TryotoWebhookReceived::class, 1);
    });

    it('treats the same payload with a different key order as a duplicate', function () {
        $this->postJson('/tryoto/webhook/callback', ['orderId' => '1', 'status' => 'delivered', 'extra' => ['a' => 1, 'b' => 2]]);
        $this->postJson('/tryoto/webhook/callback', ['extra' => ['b' => 2, 'a' => 1], 'status' => 'delivered', 'orderId' => '1'])
            ->assertJson(['duplicate' => true]);

        Event::assertDispatchedTimes(TryotoWebhookReceived::class, 1);
    });

    it('processes a new status for the same order', function () {
        $this->postJson('/tryoto/webhook/callback', signedPayload(overrides: ['status' => 'shipped']));
        $this->postJson('/tryoto/webhook/callback', signedPayload(overrides: ['status' => 'delivered']));

        Event::assertDispatchedTimes(TryotoWebhookReceived::class, 2);
    });

    it('forgets processed payloads after the ttl', function () {
        config(['laravel-tryoto.tryoto.webhook.idempotency_ttl' => 10]);
        $payload = signedPayload();

        $this->postJson('/tryoto/webhook/callback', $payload);
        $this->travel(11)->minutes();
        $this->postJson('/tryoto/webhook/callback', $payload)->assertExactJson(['success' => true]);

        Event::assertDispatchedTimes(TryotoWebhookReceived::class, 2);
    });

    it('can be disabled with a ttl of 0', function () {
        config(['laravel-tryoto.tryoto.webhook.idempotency_ttl' => 0]);
        $payload = signedPayload();

        $this->postJson('/tryoto/webhook/callback', $payload);
        $this->postJson('/tryoto/webhook/callback', $payload);

        Event::assertDispatchedTimes(TryotoWebhookReceived::class, 2);
    });

    it('does not remember rejected calls', function () {
        config(['laravel-tryoto.tryoto.webhook.authorization_key' => 'auth-key']);
        $payload = signedPayload();

        $this->postJson('/tryoto/webhook/callback', $payload)->assertUnauthorized();
        $this->postJson('/tryoto/webhook/callback', $payload, ['Authorization' => 'auth-key'])->assertExactJson(['success' => true]);

        Event::assertDispatchedTimes(TryotoWebhookReceived::class, 1);
    });
});

it('releases the idempotency key when a listener fails, so OTO\'s retry is processed', function () {
    $calls = 0;
    Event::listen(TryotoWebhookReceived::class, function () use (&$calls) {
        if (++$calls === 1) {
            throw new RuntimeException('database down');
        }
    });
    $payload = signedPayload();

    $this->postJson('/tryoto/webhook/callback', $payload)->assertServerError();
    $this->postJson('/tryoto/webhook/callback', $payload)->assertOk()->assertExactJson(['success' => true]);

    expect($calls)->toBe(2);
});

describe('production warning', function () {
    beforeEach(fn () => Event::fake([TryotoWebhookReceived::class]));

    it('warns once a day when signatures are not verified in production', function () {
        $this->app['env'] = 'production';

        $this->postJson('/tryoto/webhook/callback', signedPayload(overrides: ['status' => 'a']))->assertOk();
        $this->postJson('/tryoto/webhook/callback', signedPayload(overrides: ['status' => 'b']))->assertOk();

        $warnings = tryotoLogs('signature verification is off in production');
        expect($warnings)->toHaveCount(1)
            ->and($warnings[0]['level'])->toBe('warning');

        $this->travel(25)->hours();
        $this->postJson('/tryoto/webhook/callback', signedPayload(overrides: ['status' => 'c']));

        expect(tryotoLogs('signature verification is off in production'))->toHaveCount(2);
    });

    it('stays quiet outside production', function () {
        $this->postJson('/tryoto/webhook/callback', signedPayload())->assertOk();

        expect(tryotoLogs('signature verification'))->toBe([]);
    });

    it('stays quiet when verification is on', function () {
        $this->app['env'] = 'production';
        config([
            'laravel-tryoto.tryoto.webhook.secret_key' => 'secret',
            'laravel-tryoto.tryoto.webhook.verify_signature' => true,
        ]);

        $this->postJson('/tryoto/webhook/callback', signedPayload('secret'))->assertOk();

        expect(tryotoLogs('signature verification'))->toBe([]);
    });
});
