<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Siberfx\LaravelTryoto\app\Exceptions\TryotoException;
use Siberfx\LaravelTryoto\app\Services\TryotoService;
use Siberfx\LaravelTryoto\app\Support\RequestLogger;
use Siberfx\LaravelTryoto\TryotoServiceProvider;

function resolveOto(): TryotoService
{
    app()->forgetInstance(TryotoService::class);

    return app(TryotoService::class);
}

it('accepts the default configuration with a token', function () {
    expect(TryotoServiceProvider::configErrors())->toBe([])
        ->and(resolveOto())->toBeInstanceOf(TryotoService::class);
});

it('refuses to resolve the service without a refresh token', function () {
    config(['laravel-tryoto.tryoto.live.token' => null]);
    Http::fake();

    expect(fn () => resolveOto())->toThrow(
        TryotoException::class,
        "Invalid laravel-tryoto configuration:\n - tryoto.live.token is empty: set TRYOTO_REFRESH_TOKEN.",
    );

    Http::assertNothingSent();
});

it('checks the sandbox token in sandbox mode', function () {
    config([
        'laravel-tryoto.tryoto.sandbox' => true,
        'laravel-tryoto.tryoto.test.token' => '',
        'laravel-tryoto.tryoto.live.token' => 'live',
    ]);

    expect(TryotoServiceProvider::configErrors())
        ->toBe(['tryoto.test.token is empty: set TRYOTO_TEST_REFRESH_TOKEN (sandbox mode is on).']);
});

it('reports invalid settings', function (string $key, mixed $value, string $error) {
    config(["laravel-tryoto.tryoto.{$key}" => $value]);

    expect(TryotoServiceProvider::configErrors())->toBe([$error]);
})->with([
    'url without scheme' => ['live.url', 'api.tryoto.com', 'tryoto.live.url must be an http(s) URL: check TRYOTO_URL.'],
    'ftp url' => ['live.url', 'ftp://api.tryoto.com', 'tryoto.live.url must be an http(s) URL: check TRYOTO_URL.'],
    'empty url' => ['live.url', '', 'tryoto.live.url must be an http(s) URL: check TRYOTO_URL.'],
    'cache time' => ['cache_time', 0, 'tryoto.cache_time must be at least 1 minute.'],
    'timeout' => ['timeout', 0, 'tryoto.timeout must be at least 1 second.'],
    'retry attempts' => ['retry.attempts', 0, 'tryoto.retry.attempts must be at least 1.'],
    'webhook url' => ['webhook.url', 'not a url', 'tryoto.webhook.url must be an http(s) URL: check TRYOTO_WEBHOOK_URL.'],
    'webhook type' => ['webhook.type', 'orders', 'tryoto.webhook.type must be one of orderStatus, shipmentError, newOrders, walletTransaction: check TRYOTO_WEBHOOK_TYPE.'],
    'signature without secret' => ['webhook.verify_signature', true, 'tryoto.webhook.verify_signature is on but secret_key is empty: set TRYOTO_WEBHOOK_SECRET.'],
]);

it('lists every problem at once', function () {
    config([
        'laravel-tryoto.tryoto.live.token' => null,
        'laravel-tryoto.tryoto.live.url' => 'nope',
    ]);

    expect(fn () => resolveOto())->toThrow(TryotoException::class, " - tryoto.live.token is empty: set TRYOTO_REFRESH_TOKEN.\n - tryoto.live.url must be an http(s) URL");
});

it('does not validate during boot, so the app and webhooks work without credentials', function () {
    config(['laravel-tryoto.tryoto.live.token' => null]);

    $this->postJson('/tryoto/webhook/callback', ['orderId' => '1', 'status' => 'delivered'])->assertOk();
    $this->artisan('route:list')->assertSuccessful();
});

it('keeps safe defaults for keys missing from a config published by 3.x', function () {
    $published = config('laravel-tryoto.tryoto');
    unset($published['retry'], $published['circuit_breaker'], $published['logging'], $published['routes'],
        $published['timeouts'], $published['cache_encrypt'], $published['throw_on_error'], $published['webhook']['idempotency_ttl']);
    config(['laravel-tryoto.tryoto' => $published]);

    expect(TryotoServiceProvider::configErrors())->toBe([])
        ->and(config('laravel-tryoto.tryoto.retry'))->toBeNull()
        ->and((new RequestLogger([]))->mask(['phone' => '1', 'refresh_token' => 't']))
        ->toBe(['phone' => '***', 'refresh_token' => '***']);

    $this->fakeOto(routes: [
        '*/rest/v2/orderStatus' => Http::sequence()->push([], 503)->push(['status' => 'delivered']),
    ]);

    expect(resolveOto()->orderStatus('1'))->toBe(['status' => 'delivered'])
        ->and(Cache::get('oto_api_token'))->not->toContain('access-token');
});

it('mirrors the config defaults in the code fallbacks', function () {
    $config = require __DIR__ . '/../../src/config/laravel-tryoto.php';

    expect($config['tryoto']['retry']['safe_post_paths'])->toBe(TryotoService::SAFE_POST_PATHS)
        ->and($config['tryoto']['logging']['mask'])->toBe(RequestLogger::DEFAULT_MASK);
});
