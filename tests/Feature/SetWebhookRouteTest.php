<?php

use Illuminate\Foundation\Auth\User;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Siberfx\LaravelTryoto\TryotoServiceProvider;

function webhookAdmin(): User
{
    return (new User())->forceFill(['id' => 1, 'name' => 'Admin']);
}

/**
 * Re-register the package routes after changing the routes config.
 */
function reloadTryotoRoutes(): void
{
    app('router')->setRoutes(new RouteCollection());
    (new TryotoServiceProvider(app()))->setupRoutes();
    app('router')->getRoutes()->refreshNameLookups();
}

it('rejects guests', function () {
    $this->fakeOto();

    $this->getJson('/tryoto/set-webhook')->assertUnauthorized();

    Http::assertNothingSent();
});

it('rejects users without the manage-tryoto-webhooks ability', function () {
    $this->fakeOto();

    $this->actingAs(webhookAdmin())->getJson('/tryoto/set-webhook')->assertForbidden();

    Http::assertNothingSent();
});

it('registers the webhook for authorized users', function () {
    Gate::define('manage-tryoto-webhooks', fn (User $user) => $user->getKey() === 1);
    $this->fakeOto(['success' => true, 'id' => '1']);

    $this->actingAs(webhookAdmin())->getJson('/tryoto/set-webhook')
        ->assertOk()
        ->assertJson(['success' => true]);

    expect(lastApiRequest()->url())->toBe('https://api.tryoto.com/rest/v2/webhook');
});

it('uses the configured middleware', function () {
    config(['laravel-tryoto.tryoto.routes.set_webhook.middleware' => ['api']]);
    reloadTryotoRoutes();

    expect(Route::getRoutes()->getByName('tryoto.set-webhook')->middleware())->toBe(['api']);
});

it('can be disabled entirely', function () {
    config(['laravel-tryoto.tryoto.routes.set_webhook.enabled' => false]);
    reloadTryotoRoutes();

    expect(Route::has('tryoto.set-webhook'))->toBeFalse()
        ->and(Route::has('tryoto.callback'))->toBeTrue();

    $this->get('/tryoto/set-webhook')->assertNotFound();
});

it('keeps the callback route free of session and CSRF middleware', function () {
    expect(Route::getRoutes()->getByName('tryoto.callback')->gatherMiddleware())->not->toContain('web');
});
