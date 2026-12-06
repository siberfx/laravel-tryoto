<?php

namespace Siberfx\LaravelTryoto\app\Exceptions;

use Illuminate\Http\Client\Response;

/**
 * An OTO API call that did not succeed: a non-2xx status, a body that is not JSON, or a JSON
 * body with "success": false. Only thrown when tryoto.throw_on_error is enabled.
 */
class TryotoApiException extends TryotoException
{
    public function __construct(
        string $message,
        public readonly int $status,
        public readonly ?string $otoErrorCode = null,
        public readonly ?string $otoErrorMessage = null,
        public readonly string $method = '',
        public readonly string $path = '',
    ) {
        parent::__construct($message, $status);
    }

    public static function fromResponse(Response $response, string $method, string $path): self
    {
        $json = $response->json();
        $json = is_array($json) ? $json : [];

        $code = isset($json['otoErrorCode']) ? (string) $json['otoErrorCode'] : null;
        $message = $json['otoErrorMessage'] ?? $json['message'] ?? null;
        $message = $message !== null ? (string) $message : null;

        $reason = match (true) {
            $message !== null => $message,
            $json === [] && $response->body() !== '' => 'response is not JSON',
            default => 'request failed',
        };

        $exception = new self(
            "OTO API error on {$method} {$path}: {$reason}" . ($code !== null ? " [{$code}]" : '') . " (HTTP {$response->status()})",
            $response->status(),
            $code,
            $message,
            $method,
            $path,
        );
        $exception->response = $response;

        return $exception;
    }
}
