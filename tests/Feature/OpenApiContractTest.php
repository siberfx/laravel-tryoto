<?php

use Siberfx\LaravelTryoto\app\Services\TryotoService;

/*
 * openapi.json must describe every endpoint the package calls, and only those.
 */

function openApiSpec(): array
{
    static $spec;

    return $spec ??= json_decode(file_get_contents(__DIR__ . '/../../openapi.json'), true, flags: JSON_THROW_ON_ERROR);
}

/**
 * The spec operation for a concrete request, matching templated paths like /print/{orderId}.
 */
function specOperation(string $method, string $path): ?array
{
    foreach (openApiSpec()['paths'] as $template => $operations) {
        $pattern = '#^' . preg_replace('/\{\w+\}/', '[^/]+', $template) . '$#'; // paths only contain letters, - and /

        if (preg_match($pattern, $path) && isset($operations[strtolower($method)])) {
            return $operations[strtolower($method)];
        }
    }

    return null;
}

it('is a valid OpenAPI 3 document with unique operation ids', function () {
    $spec = openApiSpec();

    $operationIds = collect($spec['paths'])->flatMap(fn (array $operations) => array_column($operations, 'operationId'));

    expect($spec['openapi'])->toStartWith('3.')
        ->and($spec['info']['title'])->not->toBeEmpty()
        ->and(array_column($spec['servers'], 'url'))->toBe(['https://api.tryoto.com', 'https://staging-api.tryoto.com'])
        ->and($operationIds->duplicates()->all())->toBe([]);
});

it('describes the endpoint each wrapper calls', function (Closure $call, string $method, string $path) {
    $this->fakeOto(['success' => true]);

    $call($this->oto());

    $request = lastApiRequest();
    $sentPath = parse_url($request->url(), PHP_URL_PATH);
    $operation = specOperation($request->method(), $sentPath);

    expect($operation)->not->toBeNull("{$request->method()} {$sentPath} is missing from openapi.json")
        ->and(method_exists(TryotoService::class, $operation['operationId']))->toBeTrue();
})->with('endpoints');

it('lists every public wrapper method', function () {
    $wrappers = collect((new ReflectionClass(TryotoService::class))->getTraits())
        ->filter(fn (ReflectionClass $trait) => str_starts_with($trait->getShortName(), 'Manages'))
        ->flatMap(fn (ReflectionClass $trait) => $trait->getMethods(ReflectionMethod::IS_PUBLIC))
        ->reject(fn (ReflectionMethod $method) => $method->isStatic())
        ->map->getName()
        ->push('authorize')
        ->sort()
        ->values();

    $operationIds = collect(openApiSpec()['paths'])
        ->flatMap(fn (array $operations) => array_column($operations, 'operationId'))
        ->sort()
        ->values();

    expect($operationIds->all())->toBe($wrappers->all());
});

it('documents the fields the package requires', function () {
    $createOrder = specOperation('POST', '/rest/v2/createOrder');

    expect($createOrder['requestBody']['content']['application/json']['schema']['required'])
        ->toBe(['orderId', 'customer', 'items']);
});
