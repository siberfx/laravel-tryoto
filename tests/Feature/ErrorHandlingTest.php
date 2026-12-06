<?php

use Illuminate\Support\Facades\Http;
use Siberfx\LaravelTryoto\app\Exceptions\TryotoApiException;
use Siberfx\LaravelTryoto\app\Exceptions\TryotoException;

describe('with throw_on_error off (default)', function () {
    it('returns OTO error bodies', function () {
        $this->fakeOto(routes: ['*/rest/v2/cancelOrder' => Http::response(['success' => false, 'otoErrorCode' => 'OTO1002'], 404)]);

        expect($this->oto()->cancelOrder('x'))->toBe(['success' => false, 'otoErrorCode' => 'OTO1002']);
    });

    it('returns null for a body that is not JSON', function () {
        $this->fakeOto(routes: ['*/rest/v2/accountInfo' => Http::response('<html>Bad gateway</html>', 200)]);

        expect($this->oto()->accountInfo())->toBeNull();
    });

    it('returns null for a JSON scalar body', function () {
        $this->fakeOto(routes: ['*/rest/v2/accountInfo' => Http::response('"ok"', 200)]);

        expect($this->oto()->accountInfo())->toBeNull();
    });
});

describe('with throw_on_error on', function () {
    beforeEach(fn () => config([
        'laravel-tryoto.tryoto.throw_on_error' => true,
        'laravel-tryoto.tryoto.retry.attempts' => 1,
    ]));

    it('throws on a non-2xx status with the OTO error details', function () {
        $this->fakeOto(routes: [
            '*/rest/v2/cancelOrder' => Http::response(['success' => false, 'otoErrorCode' => 'OTO1002', 'otoErrorMessage' => 'The order ID does not exist'], 404),
        ]);

        try {
            $this->oto()->cancelOrder('missing');
            $this->fail('TryotoApiException was not thrown');
        } catch (TryotoApiException $exception) {
            expect($exception->status)->toBe(404)
                ->and($exception->getCode())->toBe(404)
                ->and($exception->otoErrorCode)->toBe('OTO1002')
                ->and($exception->otoErrorMessage)->toBe('The order ID does not exist')
                ->and($exception->method)->toBe('POST')
                ->and($exception->path)->toBe('/rest/v2/cancelOrder')
                ->and($exception->response?->status())->toBe(404)
                ->and($exception->getMessage())->toBe('OTO API error on POST /rest/v2/cancelOrder: The order ID does not exist [OTO1002] (HTTP 404)');
        }
    });

    it('throws on a 5xx response', function () {
        $this->fakeOto(routes: ['*/rest/v2/accountInfo' => Http::response(['message' => 'Internal error'], 500)]);

        expect(fn () => $this->oto()->accountInfo())
            ->toThrow(TryotoApiException::class, 'OTO API error on GET /rest/v2/accountInfo: Internal error (HTTP 500)');
    });

    it('throws on "success": false with a 200 status', function () {
        $this->fakeOto(routes: ['*/rest/v2/createShipment' => Http::response(['success' => false, 'otoErrorMessage' => 'No credit'])]);

        expect(fn () => $this->oto()->createShipment('1', 5))
            ->toThrow(TryotoApiException::class, 'No credit');
    });

    it('throws on a body that is not JSON', function () {
        $this->fakeOto(routes: ['*/rest/v2/accountInfo' => Http::response('<html>oops</html>', 200)]);

        expect(fn () => $this->oto()->accountInfo())
            ->toThrow(TryotoApiException::class, 'response is not JSON (HTTP 200)');
    });

    it('also applies to the object returning methods', function () {
        $this->fakeOto(routes: ['*/rest/v2/orderDetails*' => Http::response(['success' => false, 'message' => 'not found'], 404)]);

        expect(fn () => $this->oto()->orderDetail('1'))->toThrow(TryotoApiException::class, 'not found');
    });

    it('returns successful bodies, including ones without a success key', function () {
        $this->fakeOto(['companyName' => 'ACME']);

        expect($this->oto()->accountInfo())->toBe(['companyName' => 'ACME']);
    });

    it('accepts an empty 2xx body', function () {
        $this->fakeOto(routes: ['*/rest/v2/deleteThing' => Http::response('', 204)]);

        expect($this->oto()->call('DELETE', '/rest/v2/deleteThing'))->toBeNull();
    });

    it('leaves request() untouched', function () {
        $this->fakeOto(routes: ['*/rest/v2/accountInfo' => Http::response([], 500)]);

        expect($this->oto()->request('GET', '/rest/v2/accountInfo')->status())->toBe(500);
    });

    it('is a TryotoException, so one catch block covers every failure', function () {
        $this->fakeOto(routes: ['*/rest/v2/accountInfo' => Http::response([], 500)]);

        expect(fn () => $this->oto()->accountInfo())->toThrow(TryotoException::class);
    });
});
