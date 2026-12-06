<?php

use Siberfx\LaravelTryoto\app\Http\Controllers\Api\TryOtoController;
use Siberfx\LaravelTryoto\app\Services\TryotoService;

it('only exposes the webhook endpoints', function () {
    $methods = collect((new ReflectionClass(TryOtoController::class))->getMethods(ReflectionMethod::IS_PUBLIC))
        ->filter(fn (ReflectionMethod $method) => $method->class === TryOtoController::class)
        ->map->getName()
        ->values()
        ->all();

    expect($methods)->toBe(['setWebhook', 'listenWebhook']);
});

it('ships no sample order data', function () {
    $source = file_get_contents((new ReflectionClass(TryOtoController::class))->getFileName());

    expect($source)->not->toContain('John Doe')
        ->not->toContain('dataSet')
        ->not->toContain('productsParser');
});

it('receives webhooks without resolving the API client', function () {
    $this->postJson('/tryoto/webhook/callback', ['orderId' => '1', 'status' => 'delivered'])->assertOk();

    expect(app()->resolved(TryotoService::class))->toBeFalse();
});
