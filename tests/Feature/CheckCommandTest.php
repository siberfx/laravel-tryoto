<?php

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

beforeEach(function () {
    config([
        'laravel-tryoto.tryoto.webhook.url' => 'https://shop.test/tryoto/webhook/callback',
        'laravel-tryoto.tryoto.webhook.authorization_key' => 'auth-key',
        'laravel-tryoto.tryoto.webhook.secret_key' => 'secret',
        'laravel-tryoto.tryoto.webhook.verify_signature' => true,
        'laravel-tryoto.tryoto.retry.attempts' => 1,
    ]);
});

function fakeHealthyOto(array $routes = []): void
{
    Http::fake(array_merge([
        '*/rest/v2/refreshToken' => Http::response(['access_token' => 'access-token']),
        '*/rest/v2/healthCheck' => Http::response(['success' => true]),
        '*/rest/v2/webhook' => Http::response(['webhooks' => [['id' => 1, 'url' => 'https://shop.test/tryoto/webhook/callback']]]),
    ], $routes));
}

it('passes when everything is in order', function () {
    fakeHealthyOto();

    $this->artisan('tryoto:check')
        ->expectsOutputToContain('valid, live (https://api.tryoto.com)')
        ->expectsOutputToContain('registered with OTO')
        ->expectsOutputToContain('All checks passed.')
        ->assertExitCode(0);
});

it('fails on invalid configuration without calling OTO', function () {
    config(['laravel-tryoto.tryoto.live.token' => null]);
    Http::fake();

    $this->artisan('tryoto:check')
        ->expectsOutputToContain('tryoto.live.token is empty')
        ->expectsOutputToContain('check(s) failed')
        ->assertExitCode(1);

    Http::assertNothingSent();
});

it('fails when the refresh token is rejected', function () {
    Http::fake(['*/rest/v2/refreshToken' => Http::response(['otoErrorMessage' => 'Invalid refresh token'], 401)]);

    $this->artisan('tryoto:check')
        ->expectsOutputToContain('Invalid refresh token')
        ->assertExitCode(1);
});

it('fails when the health check fails', function () {
    fakeHealthyOto(['*/rest/v2/healthCheck' => Http::response(['message' => 'maintenance'], 503)]);

    $this->artisan('tryoto:check')
        ->expectsOutputToContain('HTTP 503: maintenance')
        ->assertExitCode(1);
});

it('fails when OTO is unreachable', function () {
    fakeHealthyOto(['*/rest/v2/healthCheck' => fn () => throw new ConnectionException('cURL error 7: refused')]);

    $this->artisan('tryoto:check')
        ->expectsOutputToContain('OTO API unreachable')
        ->assertExitCode(1);
});

it('warns about webhook settings without failing', function () {
    config([
        'laravel-tryoto.tryoto.webhook.url' => 'http://shop.test/oto',
        'laravel-tryoto.tryoto.webhook.authorization_key' => null,
        'laravel-tryoto.tryoto.webhook.verify_signature' => false,
    ]);
    fakeHealthyOto(['*/rest/v2/webhook' => Http::response(['webhooks' => []])]);

    $this->artisan('tryoto:check')
        ->expectsOutputToContain('is not HTTPS')
        ->expectsOutputToContain('the callback accepts calls from anyone')
        ->expectsOutputToContain('is not registered with OTO')
        ->expectsOutputToContain('verification is off: set TRYOTO_WEBHOOK_SECRET')
        ->expectsOutputToContain('All checks passed with 4 warning(s).')
        ->assertExitCode(0);
});

it('forces a new token with --fresh', function () {
    fakeHealthyOto();
    $this->oto()->authorize();

    $this->artisan('tryoto:check --fresh')->expectsOutputToContain('new access token obtained')->assertExitCode(0);

    expect(Http::recorded(fn (Request $request) => str_ends_with($request->url(), '/refreshToken')))->toHaveCount(2);
});

it('repeats the checks with --watch', function () {
    fakeHealthyOto();

    $this->artisan('tryoto:check --watch --interval=30 --max-runs=3')
        ->expectsOutputToContain('run 3')
        ->assertExitCode(0);

    Sleep::assertSleptTimes(2);
    Sleep::assertSequence([Sleep::for(30)->seconds(), Sleep::for(30)->seconds()]);
    expect(Http::recorded(fn (Request $request) => str_ends_with($request->url(), '/healthCheck')))->toHaveCount(3);
});

it('returns the result of the last run in watch mode', function () {
    fakeHealthyOto(['*/rest/v2/healthCheck' => Http::sequence()->push(['ok' => true])->push([], 500)]);

    $this->artisan('tryoto:check --watch --max-runs=2')->assertExitCode(1);
});

it('confirms signature verification when it is on', function () {
    fakeHealthyOto();

    $this->artisan('tryoto:check')->expectsOutputToContain('HmacSHA256 signatures verified')->assertExitCode(0);
});

it('flags unverified webhooks louder in production', function () {
    config(['laravel-tryoto.tryoto.webhook.verify_signature' => false]);
    $this->app['env'] = 'production';
    fakeHealthyOto();

    $this->artisan('tryoto:check')->expectsOutputToContain('verification is off IN PRODUCTION')->assertExitCode(0);
});
