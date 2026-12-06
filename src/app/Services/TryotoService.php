<?php

namespace Siberfx\LaravelTryoto\app\Services;

use Carbon\Carbon;
use Closure;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Siberfx\LaravelTryoto\app\Data\Data;
use Siberfx\LaravelTryoto\app\Exceptions\TryotoApiException;
use Siberfx\LaravelTryoto\app\Exceptions\TryotoException;
use Siberfx\LaravelTryoto\app\Services\Concerns\ManagesAccount;
use Siberfx\LaravelTryoto\app\Services\Concerns\ManagesLocations;
use Siberfx\LaravelTryoto\app\Services\Concerns\ManagesOrders;
use Siberfx\LaravelTryoto\app\Services\Concerns\ManagesPickupLocations;
use Siberfx\LaravelTryoto\app\Services\Concerns\ManagesProducts;
use Siberfx\LaravelTryoto\app\Services\Concerns\ManagesReturns;
use Siberfx\LaravelTryoto\app\Services\Concerns\ManagesShipments;
use Siberfx\LaravelTryoto\app\Services\Concerns\ManagesStock;
use Siberfx\LaravelTryoto\app\Services\Concerns\ManagesWebhooks;
use Siberfx\LaravelTryoto\app\Services\Concerns\ValidatesArguments;
use Siberfx\LaravelTryoto\app\Support\CircuitBreaker;
use Siberfx\LaravelTryoto\app\Support\RequestLogger;

/**
 * Client for the OTO REST API v2 (https://apis.tryoto.com).
 *
 * Endpoints are grouped into traits under Concerns/, mirroring the sections of the official
 * documentation. Anything not wrapped there can still be reached through request()/call().
 */
class TryotoService
{
    use ManagesAccount;
    use ManagesLocations;
    use ManagesOrders;
    use ManagesPickupLocations;
    use ManagesProducts;
    use ManagesReturns;
    use ManagesShipments;
    use ManagesStock;
    use ManagesWebhooks;
    use ValidatesArguments;

    /**
     * Read-only POST endpoints that may be retried; used when the published config predates
     * tryoto.retry.safe_post_paths.
     */
    public const array SAFE_POST_PATHS = [
        '/rest/v2/checkOTODeliveryFee',
        '/rest/v2/checkDeliveryFee',
        '/rest/v2/getDeliveryFee',
        '/rest/v2/orderStatus',
        '/rest/v2/orderHistory',
        '/rest/v2/trackShipment',
        '/rest/v2/printLabel',
        '/rest/v2/getShippingPriceTransactionsList',
        '/rest/v2/checkCoverage',
        '/rest/v2/availableCities',
        '/rest/v2/availableTimeslots',
        '/rest/v2/getCities',
        '/rest/v2/getDeliveryEstimation',
        '/rest/v2/aiEstimatedDeliveryDates',
        '/rest/v2/getNationalAddressFromShortCode',
        '/rest/v2/getReturnLink',
        '/rest/v2/getReturnDetails',
        '/rest/v2/productList',
        '/rest/v2/getPackingOrders',
        '/rest/v2/availableStoresForPickup',
        '/rest/v2/availableCitiesForPickup',
        '/rest/v2/checkOrderAvailability',
    ];

    private string $url;
    private string $_token;
    private ?string $accessToken = null;
    private string $cacheName;
    private int $cacheTime;
    private int $timeout;
    private bool $encryptCache;

    public function __construct()
    {
        $environment = config('laravel-tryoto.tryoto.sandbox') ? 'test' : 'live';

        $this->url = rtrim((string) config("laravel-tryoto.tryoto.{$environment}.url"), '/');
        $this->_token = (string) config("laravel-tryoto.tryoto.{$environment}.token");

        // separate cache entries so switching sandbox on/off never reuses the other environment's token
        $this->cacheName = config('laravel-tryoto.tryoto.cache_name') . ($environment === 'test' ? '_sandbox' : '');
        $this->cacheTime = (int) config('laravel-tryoto.tryoto.cache_time');
        $this->timeout = (int) config('laravel-tryoto.tryoto.timeout', 30);
        $this->encryptCache = (bool) config('laravel-tryoto.tryoto.cache_encrypt', true);
    }

    /**
     * Exchange the refresh token for an access token (valid 1 hour) and cache it.
     *
     * The cached token is encrypted with the app key unless tryoto.cache_encrypt is false, so
     * anyone who can read the cache store (shared Redis, file cache, ...) can't reuse it.
     *
     * The exchange runs under a cache lock: when the token expires, concurrent workers wait for
     * the first one to fetch a new token and then reuse it, instead of all calling
     * /refreshToken at once.
     *
     * @param  bool  $fresh  ignore the cached token and always fetch a new one
     * @return string the full Authorization header value ("Bearer ...")
     */
    public function authorize(bool $fresh = false): string
    {
        if ($fresh) {
            $this->accessToken = null;

            return $this->accessToken = $this->withTokenLock(fn () => $this->exchangeAndStore());
        }

        if ($this->accessToken !== null) {
            return $this->accessToken;
        }

        $cached = $this->cachedToken();
        if ($cached !== null) {
            return $this->accessToken = $cached;
        }

        // another worker may have stored a token while we were waiting for the lock
        return $this->accessToken = $this->withTokenLock(fn () => $this->cachedToken() ?? $this->exchangeAndStore());
    }

    /**
     * Replace a token OTO rejected with a 401.
     *
     * If the cache already holds a different token, another worker has refreshed it in the
     * meantime and that one is used; only when the cache still holds the rejected token (or
     * nothing) is a new one fetched. This keeps a burst of 401s from throwing away a token
     * that was just renewed.
     */
    protected function renewRejectedToken(string $rejected): string
    {
        $this->accessToken = null;

        return $this->accessToken = $this->withTokenLock(function () use ($rejected): string {
            $cached = $this->cachedToken();

            return $cached !== null && $cached !== $rejected ? $cached : $this->exchangeAndStore();
        });
    }

    /**
     * @param  Closure(): string  $callback
     */
    protected function withTokenLock(Closure $callback): string
    {
        $store = Cache::getStore();

        if (!$store instanceof LockProvider) {
            return $callback();
        }

        try {
            return $store->lock($this->cacheName . '_lock', 30)->block(15, $callback);
        } catch (LockTimeoutException) {
            // the lock holder is stuck or died: fetch a token ourselves rather than fail the call
            return $this->cachedToken() ?? $this->exchangeAndStore();
        }
    }

    protected function exchangeAndStore(): string
    {
        $token = $this->exchangeRefreshToken();
        $this->storeToken($token);

        return $token;
    }

    /**
     * The token from the cache, or null when there is none or it can't be read: a legacy
     * plaintext entry, one encrypted with another APP_KEY, or an encrypted entry after
     * cache_encrypt was turned off. Any of those simply triggers a new token exchange.
     */
    protected function cachedToken(): ?string
    {
        $value = Cache::get($this->cacheName);

        if (!is_string($value) || $value === '') {
            return null;
        }

        if ($this->encryptCache) {
            try {
                $value = Crypt::decryptString($value);
            } catch (DecryptException) {
                return null;
            }
        }

        return str_starts_with($value, 'Bearer ') ? $value : null;
    }

    protected function storeToken(string $token): void
    {
        Cache::put(
            $this->cacheName,
            $this->encryptCache ? Crypt::encryptString($token) : $token,
            now()->addMinutes($this->cacheTime),
        );
    }

    /**
     * POST /rest/v2/refreshToken
     *
     * @return string the Authorization header value ("Bearer ...")
     *
     * @throws TryotoException when OTO rejects the refresh token or can't be reached
     */
    protected function exchangeRefreshToken(): string
    {
        try {
            $response = Http::acceptJson()
                ->timeout($this->timeout)
                ->post($this->url . '/rest/v2/refreshToken', [
                    'refresh_token' => $this->_token,
                ]);
        } catch (ConnectionException $exception) {
            throw TryotoException::connectionFailed($exception, 'POST', '/rest/v2/refreshToken');
        }

        if (!$response->successful() || !$response->json('access_token')) {
            throw TryotoException::authorizationFailed($response);
        }

        return 'Bearer ' . $response->json('access_token');
    }

    /**
     * Send an authenticated request to any OTO endpoint.
     *
     * - A 401 response refreshes the access token once and retries, so an expired cached token
     *   never surfaces to the caller.
     * - Connection errors and 5xx responses are retried with exponential backoff and jitter
     *   (tryoto.retry). Non-idempotent POSTs are only retried when OTO can't have processed them
     *   (the connection was never established) unless the path is listed in retry.safe_post_paths.
     * - 429 responses are retried for every method (OTO rejected the request without processing
     *   it), waiting for Retry-After (seconds or an HTTP date) or the jittered backoff, capped at
     *   retry.max_delay.
     * - Repeated failures open the circuit breaker (tryoto.circuit_breaker): further calls throw
     *   a TryotoException straight away until the cooldown has passed.
     *
     * @param  string  $path  path relative to the base URL, e.g. "/rest/v2/orders"
     * @param  array<string, mixed>  $data  JSON body
     * @param  array<string, mixed>  $query  query string parameters
     * @param  int|null  $timeout  seconds, overrides tryoto.timeouts / tryoto.timeout for this call
     *
     * @throws TryotoException when OTO is unreachable or the circuit breaker is open
     */
    public function request(string $method, string $path, array $data = [], array $query = [], ?int $timeout = null): Response
    {
        $method = strtoupper($method);
        $path = '/' . ltrim($path, '/');
        $options = [];

        $query = self::withoutEmpty($query);
        if ($query !== []) {
            $options['query'] = $query;
        }

        if ($data !== []) {
            $options['json'] = $data;
        }

        $breaker = $this->circuitBreaker();
        $breaker->ensureClosed();

        $timeout = $this->timeoutFor($path, $timeout);

        $logger = RequestLogger::fromConfig();
        $correlationId = RequestLogger::correlationId();

        $maxAttempts = max(1, (int) config('laravel-tryoto.tryoto.retry.attempts', 3));
        $retrySafe = $this->isRetrySafe($method, $path);
        $refreshed = false;
        $attempt = 1;

        while (true) {
            $started = hrtime(true);

            $token = $this->authorize();

            try {
                $response = $this->http($token, $correlationId, $timeout)->send($method, $this->url . $path, $options);
            } catch (ConnectionException $exception) {
                $logger->attempt($method, $path, $attempt, $correlationId, self::elapsedMs($started), null, $exception, $options);

                if ($attempt < $maxAttempts && ($retrySafe || self::neverConnected($exception))) {
                    $this->pause($this->backoffDelay($attempt++));

                    continue;
                }

                $this->recordFailure($breaker, $logger, $method, $path);

                throw TryotoException::connectionFailed($exception, $method, $path);
            }

            $logger->attempt($method, $path, $attempt, $correlationId, self::elapsedMs($started), $response, null, $options);

            if ($response->status() === 401 && !$refreshed) {
                $refreshed = true;
                $this->renewRejectedToken($token);

                continue;
            }

            if ($response->status() === 429) {
                $delay = $this->retryAfterDelay($response) ?? $this->backoffDelay($attempt);
                $retrying = $attempt < $maxAttempts;

                $logger->warning($retrying ? 'rate limited by OTO (429), retrying' : 'rate limited by OTO (429), giving up', [
                    'method' => $method,
                    'path' => $path,
                    'attempt' => $attempt,
                    'retry_after' => $response->header('Retry-After') ?: null,
                    'delay_ms' => $retrying ? $delay : null,
                    'correlation_id' => $correlationId,
                ]);

                if ($retrying) {
                    $this->pause($delay);
                    $attempt++;

                    continue;
                }

                // a rejected request says nothing about OTO's health: leave the circuit breaker alone
                return $response;
            }

            if ($response->serverError() && $retrySafe && $attempt < $maxAttempts) {
                $this->pause($this->backoffDelay($attempt++));

                continue;
            }

            if ($response->serverError()) {
                $this->recordFailure($breaker, $logger, $method, $path);
            } else {
                $breaker->recordSuccess();
            }

            return $response;
        }
    }

    /**
     * Same as request(), returning the decoded JSON body as an array (null when the body is
     * not JSON).
     *
     * With tryoto.throw_on_error enabled, a non-2xx status, a body that is not JSON or a body
     * with "success": false throws TryotoApiException instead of being returned.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>|null
     *
     * @throws TryotoApiException
     * @throws TryotoException
     */
    public function call(string $method, string $path, array $data = [], array $query = [], ?int $timeout = null): ?array
    {
        $response = $this->request($method, $path, $data, $query, $timeout);
        $this->ensureSuccessful($response, $method, $path);

        $json = $response->json();

        return is_array($json) ? $json : null;
    }

    /**
     * Same as call(), decoding JSON objects as stdClass (used by listOrders() and orderDetail()).
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $query
     * @return object|array<mixed>|null
     *
     * @throws TryotoApiException
     * @throws TryotoException
     */
    public function callObject(string $method, string $path, array $data = [], array $query = [], ?int $timeout = null): object|array|null
    {
        $response = $this->request($method, $path, $data, $query, $timeout);
        $this->ensureSuccessful($response, $method, $path);

        $decoded = json_decode($response->body(), false);

        return is_object($decoded) || is_array($decoded) ? $decoded : null;
    }

    /**
     * Same as call(), wrapping the decoded body in a Data object (OrderStatus, DeliveryFee or
     * your own subclass). Returns null when the body is not JSON.
     *
     * @template TData of Data
     *
     * @param  class-string<TData>  $class
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $query
     * @return TData|null
     *
     * @throws TryotoApiException
     * @throws TryotoException
     */
    public function callDto(string $class, string $method, string $path, array $data = [], array $query = [], ?int $timeout = null): ?Data
    {
        $json = $this->call($method, $path, $data, $query, $timeout);

        return $json === null ? null : $class::from($json);
    }

    /**
     * @throws TryotoApiException when throw_on_error is on and the call did not succeed
     */
    protected function ensureSuccessful(Response $response, string $method, string $path): void
    {
        if (!config('laravel-tryoto.tryoto.throw_on_error', false)) {
            return;
        }

        $json = $response->json();
        $emptyBody = trim($response->body()) === '';

        if (!$response->successful()
            || (!is_array($json) && !$emptyBody)
            || (is_array($json) && ($json['success'] ?? null) === false)) {
            throw TryotoApiException::fromResponse($response, strtoupper($method), '/' . ltrim($path, '/'));
        }
    }

    protected function http(?string $token = null, ?string $correlationId = null, ?int $timeout = null): PendingRequest
    {
        return Http::acceptJson()
            ->timeout($timeout ?? $this->timeout)
            ->withHeaders(array_filter([
                'Authorization' => $token ?? $this->authorize(),
                'X-Correlation-ID' => $correlationId,
            ]));
    }

    /**
     * HTTP timeout in seconds for a path: the explicit override, else the longest matching
     * prefix in tryoto.timeouts, else tryoto.timeout.
     */
    public function timeoutFor(string $path, ?int $override = null): int
    {
        if ($override !== null && $override > 0) {
            return $override;
        }

        $path = '/' . ltrim($path, '/');
        $match = null;

        foreach ((array) config('laravel-tryoto.tryoto.timeouts', []) as $prefix => $seconds) {
            $prefix = '/' . ltrim((string) $prefix, '/');

            if (str_starts_with($path, $prefix) && (int) $seconds > 0 && ($match === null || strlen($prefix) > strlen($match[0]))) {
                $match = [$prefix, (int) $seconds];
            }
        }

        return $match[1] ?? $this->timeout;
    }

    public function circuitBreaker(): CircuitBreaker
    {
        $config = (array) config('laravel-tryoto.tryoto.circuit_breaker', []);

        return new CircuitBreaker(
            $this->cacheName,
            (int) ($config['threshold'] ?? 5),
            (int) ($config['cooldown'] ?? 30),
            (bool) ($config['enabled'] ?? true),
        );
    }

    /**
     * GET, PUT, DELETE, ... are idempotent. POSTs are only when the path is a known read-only
     * endpoint (retry.safe_post_paths), because retrying e.g. createOrder could duplicate it.
     */
    protected function isRetrySafe(string $method, string $path): bool
    {
        if ($method !== 'POST' && $method !== 'PATCH') {
            return true;
        }

        $safePaths = (array) config('laravel-tryoto.tryoto.retry.safe_post_paths', self::SAFE_POST_PATHS);

        return in_array($path, $safePaths, true);
    }

    /**
     * cURL couldn't resolve the host or open the connection, so the request never reached OTO
     * and it is safe to retry whatever the method.
     */
    protected static function neverConnected(ConnectionException $exception): bool
    {
        return (bool) preg_match('/cURL error (6|7):/', $exception->getMessage());
    }

    /**
     * Exponential backoff with full jitter, in milliseconds: a random delay between half and
     * all of base_delay * 2^(attempt - 1), capped at max_delay.
     */
    protected function backoffDelay(int $attempt): int
    {
        $base = max(0, (int) config('laravel-tryoto.tryoto.retry.base_delay', 200));
        $max = max(0, (int) config('laravel-tryoto.tryoto.retry.max_delay', 5000));

        $delay = (int) min($max, $base * (2 ** ($attempt - 1)));

        return $delay > 1 ? random_int(intdiv($delay, 2), $delay) : $delay;
    }

    /**
     * The wait OTO asked for in Retry-After, in milliseconds and capped at retry.max_delay, or
     * null when the header is missing or unreadable.
     */
    protected function retryAfterDelay(Response $response): ?int
    {
        $header = trim($response->header('Retry-After'));

        if ($header === '') {
            return null;
        }

        if (ctype_digit($header)) {
            $milliseconds = (int) $header * 1000;
        } else {
            $timestamp = strtotime($header);

            if ($timestamp === false) {
                return null;
            }

            $milliseconds = max(0, ($timestamp - Carbon::now()->getTimestamp()) * 1000);
        }

        return min($milliseconds, max(0, (int) config('laravel-tryoto.tryoto.retry.max_delay', 5000)));
    }

    protected function pause(int $milliseconds): void
    {
        if ($milliseconds > 0) {
            Sleep::for($milliseconds)->milliseconds();
        }
    }

    protected function recordFailure(CircuitBreaker $breaker, RequestLogger $logger, string $method, string $path): void
    {
        if ($breaker->recordFailure()) {
            $logger->warning('circuit breaker opened: OTO calls are paused', [
                'method' => $method,
                'path' => $path,
                'failures' => $breaker->failures(),
                'cooldown_seconds' => $breaker->cooldown(),
            ]);
        }
    }

    protected static function elapsedMs(int|float $started): float
    {
        return (hrtime(true) - $started) / 1e6;
    }

    /**
     * Drop null and empty-string values (optional parameters that were not given).
     *
     * @template TKey of array-key
     *
     * @param  array<TKey, mixed>  $values
     * @return array<TKey, mixed>
     */
    protected static function withoutEmpty(array $values): array
    {
        return array_filter($values, static fn ($value) => $value !== null && $value !== '');
    }

}
