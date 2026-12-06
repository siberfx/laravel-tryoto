<?php

namespace Siberfx\LaravelTryoto\app\Exceptions;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use RuntimeException;

class TryotoException extends RuntimeException
{
    public ?Response $response = null;

    public static function authorizationFailed(Response $response): self
    {
        $exception = new self(
            'OTO authorization failed: ' . ($response->json('otoErrorMessage') ?? $response->json('message') ?? 'no access_token returned') . ' (HTTP ' . $response->status() . ')',
            $response->status()
        );
        $exception->response = $response;

        return $exception;
    }

    public static function connectionFailed(ConnectionException $previous, string $method, string $path): self
    {
        return new self("OTO API unreachable: {$method} {$path} failed ({$previous->getMessage()})", 0, $previous);
    }

    public static function circuitOpen(int $openUntil): self
    {
        $seconds = max(0, $openUntil - time());

        return new self("OTO API calls are paused after repeated failures; retrying in {$seconds}s (circuit breaker open)");
    }

    /**
     * @param  list<string>  $errors
     */
    public static function invalidConfig(array $errors): self
    {
        return new self("Invalid laravel-tryoto configuration:\n - " . implode("\n - ", $errors));
    }
}
