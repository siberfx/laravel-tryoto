<?php

use Carbon\CarbonInterval;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Siberfx\LaravelTryoto\app\Exceptions\TryotoException;

function connectionRefused(): Closure
{
    return fn () => throw new ConnectionException('cURL error 7: Failed to connect to api.tryoto.com port 443');
}

function connectionTimedOut(): Closure
{
    return fn () => throw new ConnectionException('cURL error 28: Operation timed out after 30001 milliseconds');
}

describe('retries', function () {
    it('retries idempotent requests on 5xx and returns the first success', function () {
        $this->fakeOto(routes: [
            '*/rest/v2/accountInfo' => Http::sequence()
                ->push(['message' => 'Bad gateway'], 502)
                ->push(['message' => 'Unavailable'], 503)
                ->push(['companyName' => 'ACME']),
        ]);

        expect($this->oto()->accountInfo())->toBe(['companyName' => 'ACME'])
            ->and(apiRequests())->toHaveCount(3);

        Sleep::assertSleptTimes(2);
    });

    it('returns the last 5xx response once attempts are exhausted', function () {
        $this->fakeOto(routes: ['*/rest/v2/accountInfo' => Http::response(['message' => 'down'], 500)]);

        $response = $this->oto()->request('GET', '/rest/v2/accountInfo');

        expect($response->status())->toBe(500)
            ->and(apiRequests())->toHaveCount(3);
    });

    it('honours the configured number of attempts', function (int $attempts) {
        config(['laravel-tryoto.tryoto.retry.attempts' => $attempts]);
        $this->fakeOto(routes: ['*/rest/v2/accountInfo' => Http::response([], 500)]);

        $this->oto()->accountInfo();

        expect(apiRequests())->toHaveCount($attempts);
    })->with([1, 2, 5]);

    it('backs off exponentially with jitter up to max_delay', function () {
        config([
            'laravel-tryoto.tryoto.retry.attempts' => 5,
            'laravel-tryoto.tryoto.retry.base_delay' => 100,
            'laravel-tryoto.tryoto.retry.max_delay' => 300,
        ]);
        $slept = [];
        Sleep::whenFakingSleep(function (CarbonInterval $duration) use (&$slept) {
            $slept[] = (int) $duration->totalMilliseconds;
        });
        $this->fakeOto(routes: ['*/rest/v2/accountInfo' => Http::response([], 500)]);

        $this->oto()->accountInfo();

        expect($slept)->toHaveCount(4)
            ->and($slept[0])->toBeBetween(50, 100)
            ->and($slept[1])->toBeBetween(100, 200)
            ->and($slept[2])->toBeBetween(150, 300)
            ->and($slept[3])->toBeBetween(150, 300);
    });

    it('retries read-only POST endpoints on 5xx', function () {
        $this->fakeOto(routes: [
            '*/rest/v2/orderStatus' => Http::sequence()->push([], 503)->push(['status' => 'delivered']),
        ]);

        expect($this->oto()->orderStatus('1'))->toBe(['status' => 'delivered']);
    });

    it('never retries a non-idempotent POST on 5xx', function () {
        $this->fakeOto(routes: ['*/rest/v2/createShipment' => Http::response(['message' => 'oops'], 500)]);

        $response = $this->oto()->request('POST', '/rest/v2/createShipment', ['orderId' => '1']);

        expect($response->status())->toBe(500)
            ->and(apiRequests())->toHaveCount(1);
        Sleep::assertNeverSlept();
    });

    it('retries connection timeouts on GET requests', function () {
        $calls = 0;
        $this->fakeOto(routes: [
            '*/rest/v2/accountInfo' => function () use (&$calls) {
                return ++$calls === 1 ? connectionTimedOut()() : Http::response(['companyName' => 'ACME']);
            },
        ]);

        expect($this->oto()->accountInfo())->toBe(['companyName' => 'ACME'])
            ->and($calls)->toBe(2);
    });

    it('does not retry a POST that may have reached OTO (timeout)', function () {
        $calls = 0;
        $this->fakeOto(routes: [
            '*/rest/v2/createOrder' => function () use (&$calls) {
                $calls++;

                return connectionTimedOut()();
            },
        ]);

        expect(fn () => $this->oto()->createOrder(['orderId' => '1', 'customer' => ['name' => 'Jo'], 'items' => [['sku' => 'S1']]]))
            ->toThrow(TryotoException::class, 'OTO API unreachable: POST /rest/v2/createOrder failed (cURL error 28');

        expect($calls)->toBe(1);
    });

    it('retries a POST when the connection was never established', function () {
        $calls = 0;
        $this->fakeOto(routes: [
            '*/rest/v2/createOrder' => function () use (&$calls) {
                return ++$calls < 3 ? connectionRefused()() : Http::response(['success' => true]);
            },
        ]);

        expect($this->oto()->createOrder(['orderId' => '1', 'customer' => ['name' => 'Jo'], 'items' => [['sku' => 'S1']]]))
            ->toBe(['success' => true])
            ->and($calls)->toBe(3);
    });

    it('wraps the final connection error in a TryotoException', function () {
        $this->fakeOto(routes: ['*/rest/v2/accountInfo' => connectionRefused()]);

        try {
            $this->oto()->accountInfo();
            $this->fail('TryotoException was not thrown');
        } catch (TryotoException $exception) {
            expect($exception->getPrevious())->toBeInstanceOf(ConnectionException::class)
                ->and($exception->getMessage())->toStartWith('OTO API unreachable: GET /rest/v2/accountInfo failed');
        }
    });

    it('does not retry 4xx responses', function () {
        $this->fakeOto(routes: ['*/rest/v2/accountInfo' => Http::response(['message' => 'bad'], 422)]);

        $this->oto()->accountInfo();

        expect(apiRequests())->toHaveCount(1);
        Sleep::assertNeverSlept();
    });
});

describe('circuit breaker', function () {
    beforeEach(function () {
        config([
            'laravel-tryoto.tryoto.retry.attempts' => 1,
            'laravel-tryoto.tryoto.circuit_breaker.threshold' => 3,
            'laravel-tryoto.tryoto.circuit_breaker.cooldown' => 60,
        ]);
    });

    it('opens after the configured number of consecutive failures and fails fast', function () {
        Log::shouldReceive('channel')->andReturnSelf();
        Log::shouldReceive('warning')->once()->withArgs(fn (string $message, array $context) => str_contains($message, 'circuit breaker opened')
            && $context['failures'] === 3
            && $context['cooldown_seconds'] === 60);
        $this->fakeOto(routes: ['*/rest/v2/accountInfo' => Http::response([], 500)]);

        foreach (range(1, 3) as $ignored) {
            $this->oto()->accountInfo();
        }

        expect(fn () => $this->oto()->accountInfo())
            ->toThrow(TryotoException::class, 'circuit breaker open');

        expect(apiRequests())->toHaveCount(3);
    });

    it('counts connection failures', function () {
        $this->fakeOto(routes: ['*/rest/v2/accountInfo' => connectionRefused()]);

        foreach (range(1, 3) as $ignored) {
            try {
                $this->oto()->accountInfo();
            } catch (TryotoException) {
            }
        }

        expect($this->oto()->circuitBreaker()->openUntil())->toBeGreaterThan(time());
    });

    it('resets the failure count after a success', function () {
        $this->fakeOto(routes: [
            '*/rest/v2/accountInfo' => Http::sequence()
                ->push([], 500)->push([], 500)
                ->push(['ok' => true])
                ->push([], 500)->push([], 500)
                ->push(['ok' => true]),
        ]);

        foreach (range(1, 6) as $ignored) {
            $this->oto()->accountInfo();
        }

        expect($this->oto()->circuitBreaker()->openUntil())->toBeNull()
            ->and(apiRequests())->toHaveCount(6);
    });

    it('lets a call through after the cooldown and closes on success', function () {
        $this->fakeOto(routes: [
            '*/rest/v2/accountInfo' => Http::sequence()->push([], 500)->push([], 500)->push([], 500)->push(['ok' => true]),
        ]);

        foreach (range(1, 3) as $ignored) {
            $this->oto()->accountInfo();
        }

        $this->travel(61)->seconds();

        expect($this->oto()->accountInfo())->toBe(['ok' => true])
            ->and($this->oto()->circuitBreaker()->failures())->toBe(0);
    });

    it('does not count 4xx responses as failures', function () {
        $this->fakeOto(routes: ['*/rest/v2/accountInfo' => Http::response([], 404)]);

        foreach (range(1, 5) as $ignored) {
            $this->oto()->accountInfo();
        }

        expect($this->oto()->circuitBreaker()->openUntil())->toBeNull();
    });

    it('can be disabled', function () {
        config(['laravel-tryoto.tryoto.circuit_breaker.enabled' => false]);
        $this->fakeOto(routes: ['*/rest/v2/accountInfo' => Http::response([], 500)]);

        foreach (range(1, 5) as $ignored) {
            $this->oto()->accountInfo();
        }

        expect(apiRequests())->toHaveCount(5)
            ->and(Cache::has('oto_api_token_circuit_open_until'))->toBeFalse();
    });
});
