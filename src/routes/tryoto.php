<?php

use Illuminate\Support\Facades\Route;
use Siberfx\LaravelTryoto\app\Http\Controllers\Api\TryOtoController;

/*
 * WARNING: GET /tryoto/set-webhook changes where OTO sends your webhooks (order statuses,
 * customer details, ...). Anyone who can call it can re-point the webhook to this app's
 * callback URL with your current config, so it is protected by the middleware in
 * laravel-tryoto.tryoto.routes.set_webhook.middleware (default: web, auth and the
 * "manage-tryoto-webhooks" gate). Disable it with TRYOTO_SET_WEBHOOK_ROUTE=false if you register
 * webhooks from code ($oto->setWebhook()), and never strip its middleware.
 */

Route::prefix('tryoto')->group(function () {
    $routes = config('laravel-tryoto.tryoto.routes', []);

    if ($routes['set_webhook']['enabled'] ?? true) {
        Route::get('set-webhook', [TryOtoController::class, 'setWebhook'])
            ->middleware($routes['set_webhook']['middleware'] ?? ['web', 'auth', 'can:manage-tryoto-webhooks'])
            ->name('tryoto.set-webhook');
    }

    Route::match(['post', 'put'], 'webhook/callback', [TryOtoController::class, 'listenWebhook'])
        ->middleware($routes['callback']['middleware'] ?? [])
        ->name('tryoto.callback');
});
