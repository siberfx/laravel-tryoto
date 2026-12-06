<?php

namespace Siberfx\LaravelTryoto;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Siberfx\LaravelTryoto\app\Console\Commands\TryotoCheckCommand;
use Siberfx\LaravelTryoto\app\Events\TryotoWebhookReceived;
use Siberfx\LaravelTryoto\app\Exceptions\TryotoException;
use Siberfx\LaravelTryoto\app\Listeners\SendWebhookNotification;
use Siberfx\LaravelTryoto\app\Notifications\TryotoNotifier;
use Siberfx\LaravelTryoto\app\Services\TryotoService;

class TryotoServiceProvider extends ServiceProvider
{
    public string $routeFilePath = '/routes/tryoto.php';

    /**
     * Register package services and merge configuration.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(
            __DIR__ . '/config/laravel-tryoto.php',
            'laravel-tryoto'
        );

        // validated on first use, not in boot(): artisan and package:discover keep working on
        // machines without OTO credentials (CI, fresh clones, ...)
        $this->app->singleton(TryotoService::class, function () {
            static::validateConfig();

            return new TryotoService();
        });
        $this->app->singleton(TryotoNotifier::class);
    }

    /**
     * Bootstrap package routes, listeners and publishable assets.
     */
    public function boot(): void
    {
        $this->setupRoutes();

        $this->loadTranslationsFrom(__DIR__ . '/lang', 'tryoto');

        // no-op until a Slack or Telegram channel is configured
        Event::listen(TryotoWebhookReceived::class, SendWebhookNotification::class);

        if ($this->app->runningInConsole()) {
            $this->commands([TryotoCheckCommand::class]);

            $this->publishes([
                __DIR__ . '/config/laravel-tryoto.php' => config_path('laravel-tryoto.php'),
            ], 'config');

            $this->publishes([
                __DIR__ . $this->routeFilePath => base_path($this->routeFilePath),
            ], 'routes');

            $this->publishes([
                __DIR__ . '/lang' => $this->app->langPath('vendor/tryoto'),
            ], 'lang');
        }
    }

    /**
     * @param  array<string, mixed>|null  $config  the "laravel-tryoto.tryoto" config (defaults to the current one)
     *
     * @throws TryotoException listing every problem found
     */
    public static function validateConfig(?array $config = null): void
    {
        $errors = static::configErrors($config);

        if ($errors !== []) {
            throw TryotoException::invalidConfig($errors);
        }
    }

    /**
     * Every problem with the package configuration, as human readable messages.
     *
     * @param  array<string, mixed>|null  $config  the "laravel-tryoto.tryoto" config (defaults to the current one)
     * @return list<string>
     */
    public static function configErrors(?array $config = null): array
    {
        $config ??= (array) config('laravel-tryoto.tryoto', []);
        $errors = [];

        $sandbox = filter_var($config['sandbox'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $environment = $sandbox ? 'test' : 'live';
        $tokenEnv = $sandbox ? 'TRYOTO_TEST_REFRESH_TOKEN' : 'TRYOTO_REFRESH_TOKEN';
        $urlEnv = $sandbox ? 'TRYOTO_TEST_URL' : 'TRYOTO_URL';

        if (trim((string) ($config[$environment]['token'] ?? '')) === '') {
            $errors[] = "tryoto.{$environment}.token is empty: set {$tokenEnv}" . ($sandbox ? ' (sandbox mode is on)' : '') . '.';
        }

        if (!static::isHttpUrl($config[$environment]['url'] ?? null)) {
            $errors[] = "tryoto.{$environment}.url must be an http(s) URL: check {$urlEnv}.";
        }

        if ((int) ($config['cache_time'] ?? 0) < 1) {
            $errors[] = 'tryoto.cache_time must be at least 1 minute.';
        }

        if ((int) ($config['timeout'] ?? 0) < 1) {
            $errors[] = 'tryoto.timeout must be at least 1 second.';
        }

        if (array_key_exists('attempts', (array) ($config['retry'] ?? [])) && (int) $config['retry']['attempts'] < 1) {
            $errors[] = 'tryoto.retry.attempts must be at least 1.';
        }

        $webhook = (array) ($config['webhook'] ?? []);

        if (($webhook['url'] ?? null) !== null && $webhook['url'] !== '' && !static::isHttpUrl($webhook['url'])) {
            $errors[] = 'tryoto.webhook.url must be an http(s) URL: check TRYOTO_WEBHOOK_URL.';
        }

        $types = ['orderStatus', 'shipmentError', 'newOrders', 'walletTransaction'];
        if (!in_array($webhook['type'] ?? 'orderStatus', $types, true)) {
            $errors[] = 'tryoto.webhook.type must be one of ' . implode(', ', $types) . ': check TRYOTO_WEBHOOK_TYPE.';
        }

        if (filter_var($webhook['verify_signature'] ?? false, FILTER_VALIDATE_BOOLEAN)
            && trim((string) ($webhook['secret_key'] ?? '')) === '') {
            $errors[] = 'tryoto.webhook.verify_signature is on but secret_key is empty: set TRYOTO_WEBHOOK_SECRET.';
        }

        return $errors;
    }

    protected static function isHttpUrl(mixed $url): bool
    {
        return is_string($url)
            && filter_var($url, FILTER_VALIDATE_URL) !== false
            && in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true);
    }

    /**
     * Load the package routes, preferring an app-level override if present.
     */
    public function setupRoutes(): void
    {
        // by default, use the routes file provided in the package
        $routeFilePathInUse = __DIR__ . $this->routeFilePath;

        // but if there's a file with the same name in the app's routes, use that one
        if (file_exists(base_path() . $this->routeFilePath)) {
            $routeFilePathInUse = base_path() . $this->routeFilePath;
        }

        $this->loadRoutesFrom($routeFilePathInUse);
    }
}
