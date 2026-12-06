<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Siberfx\LaravelTryoto\app\Support\RequestLogger;

it('logs nothing for successful calls by default', function () {
    $this->fakeOto();

    $this->oto()->accountInfo();

    expect(tryotoLogs())->toBe([]);
});

it('logs method, path, status, duration, attempt and correlation id when enabled', function () {
    config([
        'laravel-tryoto.tryoto.logging.log_requests' => true,
        'laravel-tryoto.tryoto.logging.level' => 'info',
    ]);
    $this->fakeOto(['companyName' => 'ACME']);

    $this->oto()->accountInfo();

    $logs = tryotoLogs('/rest/v2/accountInfo');
    expect($logs)->toHaveCount(1)
        ->and($logs[0]['level'])->toBe('info')
        ->and($logs[0]['message'])->toBe('[tryoto] GET /rest/v2/accountInfo 200')
        ->and($logs[0]['context'])->toHaveKeys(['method', 'path', 'status', 'duration_ms', 'attempt', 'correlation_id'])
        ->and($logs[0]['context'])->toMatchArray(['method' => 'GET', 'status' => 200, 'attempt' => 1])
        ->and($logs[0]['context'])->not->toHaveKey('response');
});

it('adds masked payloads when log_payloads is on', function () {
    config([
        'laravel-tryoto.tryoto.logging.log_requests' => true,
        'laravel-tryoto.tryoto.logging.log_payloads' => true,
    ]);
    $this->fakeOto(['success' => true, 'customer' => ['name' => 'Jo'], 'token' => 'abc']);

    $this->oto()->createOrder([
        'orderId' => 'A-1',
        'customer' => ['name' => 'Jo', 'mobile' => '9665'],
        'items' => [['sku' => 'S1']],
    ]);

    $context = tryotoLogs('/rest/v2/createOrder')[0]['context'];
    expect($context['request'])->toBe(['orderId' => 'A-1', 'customer' => '***', 'items' => [['sku' => 'S1']]])
        ->and($context['response'])->toBe(['success' => true, 'customer' => '***', 'token' => '***']);
});

it('masks configured keys at any depth, case insensitively', function () {
    $logger = new RequestLogger(['mask' => ['phone', 'SecretKey']]);

    expect($logger->mask([
        'Phone' => '1',
        'nested' => ['secretkey' => 's', 'list' => [['PHONE' => '2', 'keep' => 'x']]],
        'keep' => 'y',
    ]))->toBe([
        'Phone' => '***',
        'nested' => ['secretkey' => '***', 'list' => [['PHONE' => '***', 'keep' => 'x']]],
        'keep' => 'y',
    ]);
});

it('never logs the access token or refresh token', function () {
    config([
        'laravel-tryoto.tryoto.logging.log_requests' => true,
        'laravel-tryoto.tryoto.logging.log_payloads' => true,
    ]);
    $this->fakeOto();

    $this->oto()->accountInfo();

    expect(json_encode(tryotoLogs()))->not->toContain('access-token')->not->toContain('live-refresh-token');
});

it('logs failed attempts as warnings even when request logging is off', function () {
    config(['laravel-tryoto.tryoto.retry.attempts' => 2]);
    $this->fakeOto(routes: ['*/rest/v2/accountInfo' => Http::response([], 503)]);

    $this->oto()->accountInfo();

    $logs = tryotoLogs('/rest/v2/accountInfo');
    expect($logs)->toHaveCount(2)
        ->and(array_column($logs, 'level'))->toBe(['warning', 'warning'])
        ->and(array_column(array_column($logs, 'context'), 'attempt'))->toBe([1, 2]);
});

it('can silence error logs', function () {
    config([
        'laravel-tryoto.tryoto.logging.log_errors' => false,
        'laravel-tryoto.tryoto.retry.attempts' => 1,
    ]);
    $this->fakeOto(routes: ['*/rest/v2/accountInfo' => Http::response([], 500)]);

    $this->oto()->accountInfo();

    expect(tryotoLogs())->toBe([]);
});

it('sends an X-Correlation-ID header and logs the same id', function () {
    config(['laravel-tryoto.tryoto.logging.log_requests' => true]);
    $this->fakeOto();

    $this->oto()->accountInfo();

    $sent = lastApiRequest()->header('X-Correlation-ID')[0];
    expect(Str::isUuid($sent))->toBeTrue()
        ->and(tryotoLogs('/rest/v2/accountInfo')[0]['context']['correlation_id'])->toBe($sent);
});

it('keeps one correlation id across retries', function () {
    config(['laravel-tryoto.tryoto.retry.attempts' => 2]);
    $this->fakeOto(routes: ['*/rest/v2/accountInfo' => Http::sequence()->push([], 500)->push(['ok' => true])]);

    $this->oto()->accountInfo();

    $ids = collect(apiRequests())->map(fn ($request) => $request->header('X-Correlation-ID')[0])->unique();
    expect($ids)->toHaveCount(1);
});

it('reuses the incoming request correlation id', function (string $header, string $value, bool $reused) {
    app()->instance('request', Request::create('/', 'GET', server: [$header => $value]));
    $this->fakeOto();

    $this->oto()->accountInfo();

    $sent = lastApiRequest()->header('X-Correlation-ID')[0];
    $reused ? expect($sent)->toBe($value) : expect(Str::isUuid($sent))->toBeTrue();
})->with([
    'X-Correlation-ID' => ['HTTP_X_CORRELATION_ID', 'abc-123', true],
    'X-Request-ID' => ['HTTP_X_REQUEST_ID', 'req.42', true],
    'unsafe value' => ['HTTP_X_CORRELATION_ID', "bad\nvalue", false],
]);
