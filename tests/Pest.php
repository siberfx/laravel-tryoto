<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Monolog\Handler\TestHandler;
use Siberfx\LaravelTryoto\Tests\TestCase;

uses(TestCase::class)->in(__DIR__);

/**
 * The API requests recorded by Http::fake(), excluding the token exchange.
 *
 * @return list<Request>
 */
function apiRequests(): array
{
    return Http::recorded()
        ->map(fn (array $pair) => $pair[0])
        ->reject(fn (Request $request) => str_ends_with($request->url(), '/rest/v2/refreshToken'))
        ->values()
        ->all();
}

/**
 * The single API request sent by the code under test.
 */
function lastApiRequest(): Request
{
    $requests = apiRequests();

    expect($requests)->not->toBeEmpty();

    return end($requests);
}

/**
 * Decoded JSON body of a recorded request ([] when it has none).
 */
function jsonBody(Request $request): array
{
    return $request->body() === '' ? [] : json_decode($request->body(), true);
}

/**
 * Records written to the package log channel during the test.
 *
 * @return list<array{level: string, message: string, context: array}>
 */
function tryotoLogs(?string $contains = null): array
{
    /** @var TestHandler $handler */
    $handler = Log::channel('tryoto_test')->getLogger()->getHandlers()[0];

    return collect($handler->getRecords())
        ->map(fn ($record) => [
            'level' => strtolower($record->level->getName()),
            'message' => $record->message,
            'context' => $record->context,
        ])
        ->filter(fn (array $record) => $contains === null || str_contains($record['message'], $contains))
        ->values()
        ->all();
}
