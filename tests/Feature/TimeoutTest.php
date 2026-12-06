<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

it('picks the timeout from the longest matching prefix', function (string $path, int $expected) {
    config([
        'laravel-tryoto.tryoto.timeout' => 30,
        'laravel-tryoto.tryoto.timeouts' => [
            '/rest/v2/print' => 60,
            '/rest/v2/printLabel' => 90,
            'rest/v2/healthCheck' => 5,
            '/rest/v2/orders' => 0, // ignored
        ],
    ]);

    expect($this->oto()->timeoutFor($path))->toBe($expected);
})->with([
    'default' => ['/rest/v2/accountInfo', 30],
    'prefix' => ['/rest/v2/print/OID-1', 60],
    'longest prefix' => ['/rest/v2/printLabel', 90],
    'prefix without leading slash' => ['/rest/v2/healthCheck', 5],
    'path without leading slash' => ['rest/v2/print/1', 60],
    'zero is ignored' => ['/rest/v2/orders', 30],
]);

it('prefers an explicit timeout', function () {
    expect($this->oto()->timeoutFor('/rest/v2/print/1', 120))->toBe(120);
});

it('ships sensible defaults', function () {
    expect($this->oto()->timeoutFor('/rest/v2/healthCheck'))->toBe(10)
        ->and($this->oto()->timeoutFor('/rest/v2/print/1'))->toBe(60)
        ->and($this->oto()->timeoutFor('/rest/v2/printLabel'))->toBe(60)
        ->and($this->oto()->timeoutFor('/rest/v2/createOrder'))->toBe(30);
});

it('sends requests with the resolved timeout', function (Closure $call, int|float $expected) {
    $timeouts = [];

    // capture the timeout Guzzle receives
    Http::fake(function (Request $request, array $options) use (&$timeouts) {
        if (!str_ends_with($request->url(), '/refreshToken')) {
            $timeouts[] = $options['timeout'] ?? null;
        }

        return str_ends_with($request->url(), '/refreshToken')
            ? Http::response(['access_token' => 'access-token'])
            : Http::response(['success' => true]);
    });

    $call($this->oto());

    expect($timeouts)->toBe([$expected]);
})->with([
    'default' => [fn ($oto) => $oto->accountInfo(), 30],
    'per endpoint' => [fn ($oto) => $oto->printLabel('1'), 60],
    'call() override' => [fn ($oto) => $oto->call('GET', '/rest/v2/accountInfo', timeout: 7), 7],
    'request() override' => [fn ($oto) => $oto->request('GET', '/rest/v2/print/1', timeout: 3), 3],
]);
