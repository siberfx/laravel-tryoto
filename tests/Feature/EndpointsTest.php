<?php

/*
 * Every wrapper method must hit the documented OTO endpoint with the documented HTTP method,
 * query string and JSON body. See https://apis.tryoto.com/ and tests/Datasets/Endpoints.php.
 */

it('calls the documented endpoint', function (Closure $call, string $method, string $path, array $query, array $body) {
    $this->fakeOto(['success' => true, 'ok' => 'yes']);

    $result = $call($this->oto());

    $request = lastApiRequest();
    $url = parse_url($request->url());
    parse_str($url['query'] ?? '', $sentQuery);

    expect($request->method())->toBe($method)
        ->and($url['scheme'] . '://' . $url['host'])->toBe(self::BASE_URL)
        ->and($url['path'])->toBe($path)
        ->and($sentQuery)->toBe($query)
        ->and(jsonBody($request))->toBe($body)
        ->and($request->header('Authorization'))->toBe(['Bearer access-token'])
        ->and($request->header('Accept'))->toBe(['application/json'])
        ->and($result)->toBe(['success' => true, 'ok' => 'yes']);
})->with('endpoints');
