<?php

use Carbon\CarbonInterval;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

function recordSleeps(): Closure
{
    $slept = [];
    Sleep::whenFakingSleep(function (CarbonInterval $duration) use (&$slept) {
        $slept[] = (int) $duration->totalMilliseconds;
    });

    return function () use (&$slept) {
        return $slept;
    };
}

it('waits for Retry-After seconds and retries', function () {
    $slept = recordSleeps();
    $this->fakeOto(routes: [
        '*/rest/v2/accountInfo' => Http::sequence()
            ->push(['message' => 'Too many requests'], 429, ['Retry-After' => '2'])
            ->push(['companyName' => 'ACME']),
    ]);

    expect($this->oto()->accountInfo())->toBe(['companyName' => 'ACME'])
        ->and($slept())->toBe([2000]);
});

it('understands an HTTP date in Retry-After', function () {
    $this->freezeTime();
    $slept = recordSleeps();
    $this->fakeOto(routes: [
        '*/rest/v2/accountInfo' => Http::sequence()
            ->push([], 429, ['Retry-After' => now()->addSeconds(3)->toRfc7231String()])
            ->push(['ok' => true]),
    ]);

    $this->oto()->accountInfo();

    expect($slept())->toBe([3000]);
});

it('caps Retry-After at retry.max_delay', function () {
    config(['laravel-tryoto.tryoto.retry.max_delay' => 1500]);
    $slept = recordSleeps();
    $this->fakeOto(routes: [
        '*/rest/v2/accountInfo' => Http::sequence()->push([], 429, ['Retry-After' => '120'])->push(['ok' => true]),
    ]);

    $this->oto()->accountInfo();

    expect($slept())->toBe([1500]);
});

it('uses jittered backoff when no Retry-After is sent', function () {
    config(['laravel-tryoto.tryoto.retry.base_delay' => 400]);
    $slept = recordSleeps();
    $this->fakeOto(routes: [
        '*/rest/v2/accountInfo' => Http::sequence()->push([], 429)->push(['ok' => true]),
    ]);

    $this->oto()->accountInfo();

    expect($slept())->toHaveCount(1)
        ->and($slept()[0])->toBeBetween(200, 400);
});

it('retries rate limited POSTs too, since OTO did not process them', function () {
    $this->fakeOto(routes: [
        '*/rest/v2/createShipment' => Http::sequence()->push([], 429, ['Retry-After' => '1'])->push(['success' => true]),
    ]);

    expect($this->oto()->createShipment('1', 5))->toBe(['success' => true])
        ->and(apiRequests())->toHaveCount(2);
});

it('returns the 429 once attempts are exhausted and logs every rate limit', function () {
    $this->fakeOto(routes: ['*/rest/v2/accountInfo' => Http::response(['message' => 'slow down'], 429, ['Retry-After' => '1'])]);

    $response = $this->oto()->request('GET', '/rest/v2/accountInfo');

    expect($response->status())->toBe(429)
        ->and(apiRequests())->toHaveCount(3);

    $logs = tryotoLogs('rate limited');
    expect($logs)->toHaveCount(3)
        ->and($logs[0]['level'])->toBe('warning')
        ->and($logs[0]['context'])->toMatchArray(['path' => '/rest/v2/accountInfo', 'attempt' => 1, 'retry_after' => '1', 'delay_ms' => 1000])
        ->and($logs[2]['message'])->toContain('giving up');
});

it('does not trip the circuit breaker', function () {
    config([
        'laravel-tryoto.tryoto.retry.attempts' => 1,
        'laravel-tryoto.tryoto.circuit_breaker.threshold' => 2,
    ]);
    $this->fakeOto(routes: ['*/rest/v2/accountInfo' => Http::response([], 429)]);

    foreach (range(1, 4) as $ignored) {
        $this->oto()->accountInfo();
    }

    expect($this->oto()->circuitBreaker()->openUntil())->toBeNull()
        ->and(apiRequests())->toHaveCount(4);
});
