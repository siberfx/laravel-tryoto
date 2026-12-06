<?php

namespace Siberfx\LaravelTryoto\app\Services;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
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
     * @return string the full Authorization header value ("Bearer ...")
     */
    public function authorize(bool $fresh = false): string
    {
        if ($fresh) {
            Cache::forget($this->cacheName);
            $this->accessToken = null;
        }

        if ($this->accessToken !== null) {
            return $this->accessToken;
        }

        $cached = $this->cachedToken();
        if ($cached !== null) {
            return $this->accessToken = $cached;
        }

        $token = $this->exchangeRefreshToken();
        $this->storeToken($token);

        return $this->accessToken = $token;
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
     */
    protected function exchangeRefreshToken(): string
    {
        $response = Http::acceptJson()
            ->timeout($this->timeout)
            ->post($this->url . '/rest/v2/refreshToken', [
                'refresh_token' => $this->_token,
            ]);

        if (!$response->successful() || !$response->json('access_token')) {
            throw TryotoException::authorizationFailed($response);
        }

        return 'Bearer ' . $response->json('access_token');
    }


    /**
     * Send an authenticated request to any OTO endpoint.
     *
     * A 401 response refreshes the access token once and retries, so an expired cached token
     * never surfaces to the caller.
     *
     * @param  string  $path  path relative to the base URL, e.g. "/rest/v2/orders"
     * @param  array  $data  JSON body
     * @param  array  $query  query string parameters
     */
    public function request(string $method, string $path, array $data = [], array $query = []): Response
    {
        $options = [];

        $query = self::withoutEmpty($query);
        if ($query !== []) {
            $options['query'] = $query;
        }

        if ($data !== []) {
            $options['json'] = $data;
        }

        $url = $this->url . '/' . ltrim($path, '/');

        $response = $this->http()->send(strtoupper($method), $url, $options);

        if ($response->status() === 401) {
            $this->authorize(fresh: true);
            $response = $this->http()->send(strtoupper($method), $url, $options);
        }

        return $response;
    }


    /**
     * Same as request(), returning the decoded JSON body as an array.
     */
    public function call(string $method, string $path, array $data = [], array $query = []): ?array
    {
        $json = $this->request($method, $path, $data, $query)->json();

        return is_array($json) ? $json : null;
    }


    /**
     * Same as call(), decoding JSON objects as stdClass (used by listOrders() and orderDetail()).
     */
    public function callObject(string $method, string $path, array $data = [], array $query = []): object|array|null
    {
        $decoded = $this->request($method, $path, $data, $query)->object();

        return is_object($decoded) || is_array($decoded) ? $decoded : null;
    }


    protected function http(): PendingRequest
    {
        return Http::acceptJson()
            ->timeout($this->timeout)
            ->withHeaders(['Authorization' => $this->authorize()]);
    }


    protected static function withoutEmpty(array $values): array
    {
        return array_filter($values, static fn ($value) => $value !== null && $value !== '');
    }

}
