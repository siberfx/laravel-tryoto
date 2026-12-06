<?php

namespace Siberfx\LaravelTryoto\Tests;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Monolog\Handler\TestHandler;
use Orchestra\Testbench\TestCase as Orchestra;
use Siberfx\LaravelTryoto\app\Services\TryotoService;
use Siberfx\LaravelTryoto\TryotoServiceProvider;

abstract class TestCase extends Orchestra
{
    public const BASE_URL = 'https://api.tryoto.com';

    protected function setUp(): void
    {
        parent::setUp();

        // retries and --watch never really wait in tests
        Sleep::fake();
    }

    protected function getPackageProviders($app): array
    {
        return [TryotoServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:' . base64_encode(str_repeat('k', 32)));
        $app['config']->set('cache.default', 'array');
        $app['config']->set('logging.channels.tryoto_test', ['driver' => 'monolog', 'handler' => TestHandler::class]);
        $app['config']->set('laravel-tryoto.tryoto.logging.channel', 'tryoto_test');
        $app['config']->set('laravel-tryoto.tryoto.sandbox', false);
        $app['config']->set('laravel-tryoto.tryoto.live.token', 'live-refresh-token');
        $app['config']->set('laravel-tryoto.tryoto.test.token', 'test-refresh-token');
    }

    /**
     * Fake the OTO API: the token exchange succeeds and every other endpoint answers $response.
     */
    protected function fakeOto(array $response = ['success' => true], array $routes = []): void
    {
        Http::fake(array_merge([
            '*/rest/v2/refreshToken' => Http::response(['access_token' => 'access-token']),
        ], $routes, [
            '*' => Http::response($response),
        ]));
    }

    protected function oto(): TryotoService
    {
        return $this->app->make(TryotoService::class);
    }
}
