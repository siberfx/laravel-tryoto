<?php

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Siberfx\LaravelTryoto\app\Events\TryotoWebhookReceived;
use Siberfx\LaravelTryoto\app\Exceptions\TryotoApiException;
use Siberfx\LaravelTryoto\app\Exceptions\TryotoException;

/*
 * Failure modes that are easy to miss: broken bodies, a dead token endpoint, misconfigured
 * webhook verification, ...
 */

describe('responses', function () {
    it('returns null from call() for invalid JSON', function () {
        $this->fakeOto(routes: ['*/rest/v2/accountInfo' => Http::response('{"broken": ', 200)]);

        expect($this->oto()->accountInfo())->toBeNull();
    });

    it('returns null from the object methods for invalid JSON', function () {
        $this->fakeOto(routes: ['*/rest/v2/orders*' => Http::response('<html></html>', 200)]);

        expect($this->oto()->listOrders())->toBeNull();
    });

    it('throws TryotoApiException for a 5xx once retries are exhausted when throw_on_error is on', function () {
        config(['laravel-tryoto.tryoto.throw_on_error' => true]);
        $this->fakeOto(routes: ['*/rest/v2/accountInfo' => Http::response(['message' => 'Service unavailable'], 503)]);

        expect(fn () => $this->oto()->accountInfo())
            ->toThrow(TryotoApiException::class, 'Service unavailable (HTTP 503)');

        expect(apiRequests())->toHaveCount(3);
    });

    it('returns an error body with a 200 status when throw_on_error is off', function () {
        $this->fakeOto(['success' => false, 'otoErrorMessage' => 'No credit']);

        expect($this->oto()->createShipment('1', 2))->toBe(['success' => false, 'otoErrorMessage' => 'No credit']);
    });
});

describe('token endpoint', function () {
    it('wraps a connection failure in TryotoException', function () {
        Http::fake(['*/rest/v2/refreshToken' => fn () => throw new ConnectionException('cURL error 6: Could not resolve host')]);

        try {
            $this->oto()->accountInfo();
            $this->fail('TryotoException was not thrown');
        } catch (TryotoException $exception) {
            expect($exception->getPrevious())->toBeInstanceOf(ConnectionException::class)
                ->and($exception->getMessage())->toContain('POST /rest/v2/refreshToken');
        }
    });

    it('throws TryotoException when OTO answers 5xx', function () {
        Http::fake(['*/rest/v2/refreshToken' => Http::response(['message' => 'Internal error'], 500)]);

        expect(fn () => $this->oto()->accountInfo())
            ->toThrow(TryotoException::class, 'OTO authorization failed: Internal error (HTTP 500)');
    });

    it('does not cache anything when the exchange fails', function () {
        Http::fake(['*/rest/v2/refreshToken' => Http::response([], 400)]);

        try {
            $this->oto()->authorize();
        } catch (TryotoException) {
        }

        expect(Cache::has('oto_api_token'))->toBeFalse();
    });
});

describe('webhooks', function () {
    beforeEach(fn () => Event::fake([TryotoWebhookReceived::class]));

    it('fails closed when signature verification is on without a secret', function () {
        config([
            'laravel-tryoto.tryoto.webhook.verify_signature' => true,
            'laravel-tryoto.tryoto.webhook.secret_key' => '',
        ]);

        $this->postJson('/tryoto/webhook/callback', signedPayload(''))->assertUnauthorized();

        Event::assertNotDispatched(TryotoWebhookReceived::class);
    });

    it('accepts form encoded payloads', function () {
        $this->post('/tryoto/webhook/callback', ['orderId' => '1', 'status' => 'delivered'])->assertOk();

        Event::assertDispatched(TryotoWebhookReceived::class, fn ($event) => $event->payload['status'] === 'delivered');
    });

    it('rejects a body that is not JSON', function () {
        $this->call('POST', '/tryoto/webhook/callback', server: ['CONTENT_TYPE' => 'application/json'], content: 'not json')
            ->assertStatus(422);

        Event::assertNotDispatched(TryotoWebhookReceived::class);
    });
});
