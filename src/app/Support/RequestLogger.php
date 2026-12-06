<?php

namespace Siberfx\LaravelTryoto\app\Support;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Writes OTO API traffic and incidents to the configured log channel (tryoto.logging).
 *
 * - Every attempt is logged at `level` when `log_requests` is on: method, path, status,
 *   duration, attempt number and correlation id. Bodies are added with `log_payloads`.
 * - Failed attempts (connection errors, 5xx) and incidents (retries, rate limits, circuit
 *   breaker trips) are logged as warnings whenever `log_errors` is on (the default).
 * - Keys listed in `mask` are replaced with "***" at any depth, so tokens, keys and customer
 *   contact details never reach the logs.
 */
class RequestLogger
{
    public const string MASK = '***';

    /** Masked keys when the published config predates tryoto.logging.mask. */
    public const array DEFAULT_MASK = [
        'authorization', 'refresh_token', 'access_token', 'token', 'secretKey', 'secret_key', 'authorizationKey', 'authorization_key', 'signature', 'password', 'code', 'phone', 'mobile', 'email', 'customer', 'address', 'lat', 'lon',
    ];

    /**
     * @param  array{channel?: string|null, level?: string, log_requests?: bool, log_payloads?: bool, log_errors?: bool, mask?: list<string>}  $config
     */
    public function __construct(private readonly array $config = [])
    {
    }

    public static function fromConfig(): self
    {
        return new self((array) config('laravel-tryoto.tryoto.logging', []));
    }

    /**
     * The id sent to OTO as X-Correlation-ID: the incoming request's X-Correlation-ID (or
     * X-Request-ID) when there is one, so a webhook or page view can be traced end to end,
     * otherwise a new UUID.
     */
    public static function correlationId(): string
    {
        if (app()->bound('request')) {
            $request = app('request');
            $incoming = $request->header('X-Correlation-ID') ?: $request->header('X-Request-ID');

            if (is_string($incoming) && preg_match('/^[A-Za-z0-9._:-]{1,128}$/', $incoming)) {
                return $incoming;
            }
        }

        return (string) Str::uuid();
    }

    /**
     * @param  array{query?: array<string, mixed>, json?: array<string, mixed>}  $options
     */
    public function attempt(
        string $method,
        string $path,
        int $attempt,
        string $correlationId,
        float $durationMs,
        ?Response $response,
        ?Throwable $exception = null,
        array $options = [],
    ): void {
        $failed = $exception !== null || ($response !== null && $response->serverError());

        if (!($failed && $this->enabled('log_errors', true)) && !$this->enabled('log_requests', false)) {
            return;
        }

        $context = [
            'method' => $method,
            'path' => $path,
            'status' => $response?->status(),
            'duration_ms' => round($durationMs, 1),
            'attempt' => $attempt,
            'correlation_id' => $correlationId,
        ];

        if ($exception !== null) {
            $context['error'] = $exception->getMessage();
        }

        if ($this->enabled('log_payloads', false)) {
            $context['query'] = $this->mask($options['query'] ?? []);
            $context['request'] = $this->mask($options['json'] ?? []);
            $context['response'] = $response !== null ? $this->maskBody($response) : null;
        }

        $message = "[tryoto] {$method} {$path} " . ($response?->status() ?? 'connection failed');

        $failed
            ? $this->logger()->warning($message, $context)
            : $this->logger()->log((string) ($this->config['level'] ?? 'debug'), $message, $context);
    }

    /**
     * Log an incident (retry, rate limit, circuit breaker trip) as a warning.
     *
     * @param  array<string, mixed>  $context
     */
    public function warning(string $message, array $context = []): void
    {
        if ($this->enabled('log_errors', true)) {
            $this->logger()->warning('[tryoto] ' . $message, $this->mask($context));
        }
    }

    /**
     * Replace the values of sensitive keys (case insensitive, at any depth) with "***".
     *
     * @param  array<array-key, mixed>  $values
     * @return array<array-key, mixed>
     */
    public function mask(array $values): array
    {
        $keys = array_map('strtolower', (array) ($this->config['mask'] ?? self::DEFAULT_MASK));

        foreach ($values as $key => $value) {
            if (is_string($key) && in_array(strtolower($key), $keys, true)) {
                $values[$key] = self::MASK;
            } elseif (is_array($value)) {
                $values[$key] = $this->mask($value);
            }
        }

        return $values;
    }

    /**
     * @return array<array-key, mixed>|string
     */
    private function maskBody(Response $response): array|string
    {
        $json = $response->json();

        return is_array($json) ? $this->mask($json) : Str::limit($response->body(), 500);
    }

    private function enabled(string $key, bool $default): bool
    {
        return filter_var($this->config[$key] ?? $default, FILTER_VALIDATE_BOOLEAN);
    }

    private function logger(): LoggerInterface
    {
        return Log::channel($this->config['channel'] ?? null);
    }
}
