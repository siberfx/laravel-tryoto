# Laravel Tryoto

[![Latest Version on Packagist](https://img.shields.io/packagist/v/siberfx/laravel-tryoto.svg?style=flat-square)](https://packagist.org/packages/siberfx/laravel-tryoto)
[![Tests](https://img.shields.io/github/actions/workflow/status/siberfx/laravel-tryoto/tests.yml?branch=main&label=tests&style=flat-square)](https://github.com/siberfx/laravel-tryoto/actions/workflows/tests.yml)
[![Total Downloads](https://img.shields.io/packagist/dt/siberfx/laravel-tryoto.svg?style=flat-square)](https://packagist.org/packages/siberfx/laravel-tryoto)
[![PHP Version](https://img.shields.io/packagist/dependency-v/siberfx/laravel-tryoto/php.svg?style=flat-square)](https://packagist.org/packages/siberfx/laravel-tryoto)
[![Laravel](https://img.shields.io/badge/laravel-12.x%20%7C%2013.x-FF2D20.svg?style=flat-square&logo=laravel&logoColor=white)](https://laravel.com)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg?style=flat-square)](LICENSE.md)

A Laravel integration for the [OTO](https://tryoto.com) shipping and fulfillment platform
(tryoto.com), built on Laravel's HTTP client. It wraps the OTO REST API v2: orders, delivery rates,
shipments, AWB and label printing, tracking, returns, pickup locations, products, stock, coverage
and webhooks.

> This is an unofficial, community-maintained package. It is not affiliated with OTO.

## Contents

- [Features](#features)
- [Requirements](#requirements)
- [Installation](#installation)
- [Configuration](#configuration)
- [Securing webhooks](#securing-webhooks)
- [Production checklist](#production-checklist)
- [Quick start](#quick-start)
- [Authentication](#authentication)
- [Retries and circuit breaker](#retries-and-circuit-breaker)
- [Logging](#logging)
- [Usage](#usage)
  - [Orders](#orders)
  - [Shipping prices and shipments](#shipping-prices-and-shipments)
  - [Printing](#printing)
  - [Tracking](#tracking)
  - [Returns](#returns)
  - [Pickup locations](#pickup-locations)
  - [Account and transactions](#account-and-transactions)
  - [Products, boxes and stock](#products-boxes-and-stock)
  - [Coverage, cities and addresses](#coverage-cities-and-addresses)
  - [Any other endpoint](#any-other-endpoint)
  - [Response objects](#response-objects)
- [Webhooks](#webhooks)
- [Notifications: Slack, Telegram and email](#notifications-slack-telegram-and-email)
- [Error handling](#error-handling)
- [Health check command](#health-check-command)
- [Endpoint reference](#endpoint-reference)
- [Testing your application](#testing-your-application)
- [Testing the package](#testing-the-package)
- [Changelog](#changelog)
- [Contributing](#contributing)
- [Security](#security)
- [Credits](#credits)
- [License](#license)

## Features

- **Around 70 endpoint wrappers** covering the main sections of the [official OTO API documentation](https://apis.tryoto.com/).
- **Token handling:** the refresh token is exchanged for an access token on first use, under a cache lock so concurrent workers share one token. The access token is cached encrypted, and a `401` triggers one refresh and retry.
- **Resilience:** retries with exponential backoff for connection errors, `5xx` and `429` (honouring `Retry-After`), never duplicating non-idempotent calls, plus a shared circuit breaker and per-endpoint timeouts.
- **Safe by default:** arguments are validated before anything is sent, the configuration is checked on first use, the `set-webhook` route requires an authorized user, and duplicate webhook deliveries are ignored.
- **Observability:** optional request logging with masked payloads and `X-Correlation-ID` propagation, warnings for incidents, and `php artisan tryoto:check` for deployments and monitoring.
- **Errors your way:** OTO error bodies are returned as arrays, or thrown as `TryotoApiException` with `throw_on_error`. Read-only response objects (`OrderStatus`, `DeliveryFee`, `WebhookPayload`) are available through `callDto()`.
- **Sandbox switch:** one env flag moves every call to OTO's staging API, with its own token cache.
- **Webhooks:** register, list, update and delete them from code. The bundled callback route checks the authorization key and signature, then fires a Laravel event.
- **Notifications:** forward webhook events to Slack, Telegram and/or email, filtered by type or status and optionally queued. Off by default, and needs no extra packages.
- **Escape hatch:** `call()` / `request()` reach any endpoint with the same authentication.
- **Tested and typed:** a Pest suite checks each wrapper's HTTP method, path, query and body against the docs and the bundled `openapi.json`. CI runs PHP 8.4/8.5 against Laravel 12/13, plus Pint and PHPStan (level 5).

## Requirements

| Package | PHP       | Laravel    | Supported |
| ------- | --------- | ---------- | --------- |
| 4.x     | 8.4, 8.5  | 12.x, 13.x | Yes       |
| 3.x     | 8.4, 8.5  | 12.x, 13.x | No        |
| 2.x     | 8.4, 8.5  | 12.x, 13.x | No        |
| 1.x     | 8.2, 8.3  | 10.x, 11.x | No        |

## Installation

```bash
composer require siberfx/laravel-tryoto
```

The service provider is registered automatically through package discovery.

Publish the configuration file:

```bash
php artisan vendor:publish --provider="Siberfx\LaravelTryoto\TryotoServiceProvider" --tag=config
```

Optionally publish the routes file to customise or protect the package routes:

```bash
php artisan vendor:publish --provider="Siberfx\LaravelTryoto\TryotoServiceProvider" --tag=routes
```

## Configuration

Add your credentials to `.env`. The refresh token is generated in the OTO dashboard.

```dotenv
TRYOTO_REFRESH_TOKEN=your-live-refresh-token
TRYOTO_SANDBOX=false
```

The configuration is validated the first time `TryotoService` is resolved (not during boot, so
`artisan`, `package:discover` and the webhook route keep working on machines without OTO
credentials). A missing refresh token, a base URL that isn't `http(s)`, an invalid webhook URL or
type, or `verify_signature` without a `secret_key` throws a `TryotoException` listing every problem:

```text
Invalid laravel-tryoto configuration:
 - tryoto.live.token is empty: set TRYOTO_REFRESH_TOKEN.
```

Run `TryotoServiceProvider::configErrors()` to get the list without throwing.

All options in `config/laravel-tryoto.php`:

| Key                                | Env variable                       | Default                          | Description                                                                 |
| ---------------------------------- | ---------------------------------- | -------------------------------- | --------------------------------------------------------------------------- |
| `tryoto.sandbox`                   | `TRYOTO_SANDBOX`                   | `false`                          | Use the staging API and staging refresh token.                              |
| `tryoto.live.url`                  | `TRYOTO_URL`                       | `https://api.tryoto.com`         | Live API base URL.                                                          |
| `tryoto.live.token`                | `TRYOTO_REFRESH_TOKEN`             |                                  | Live refresh token.                                                         |
| `tryoto.test.url`                  | `TRYOTO_TEST_URL`                  | `https://staging-api.tryoto.com` | Staging API base URL.                                                       |
| `tryoto.test.token`                | `TRYOTO_TEST_REFRESH_TOKEN`        |                                  | Staging refresh token.                                                      |
| `tryoto.cache_name`                | —                                  | `oto_api_token`                  | Cache key for the access token (`_sandbox` is appended in sandbox mode).    |
| `tryoto.cache_time`                | —                                  | `58`                             | Minutes to cache the access token (OTO tokens are valid for 60).            |
| `tryoto.cache_encrypt`            | `TRYOTO_CACHE_ENCRYPT`             | `true`                           | Encrypt the cached access token with `APP_KEY`.                             |
| `tryoto.timeout`                   | `TRYOTO_TIMEOUT`                   | `30`                             | HTTP timeout in seconds.                                                    |
| `tryoto.timeouts`                  | —                                  | `healthCheck` 10, `print*` 60    | Per endpoint timeouts in seconds, keyed by path prefix (longest match wins). |
| `tryoto.throw_on_error`            | `TRYOTO_THROW_ON_ERROR`            | `false`                          | Throw `TryotoApiException` instead of returning OTO error bodies.           |
| `tryoto.retry.attempts`             | `TRYOTO_RETRY_ATTEMPTS`            | `3`                              | Total tries per request for connection errors, 5xx and 429. `1` disables retries. |
| `tryoto.retry.base_delay`           | —                                  | `200`                            | First backoff delay in ms, doubled on every attempt (with jitter).          |
| `tryoto.retry.max_delay`            | —                                  | `5000`                           | Upper bound in ms for a single wait, including `Retry-After`.               |
| `tryoto.retry.safe_post_paths`      | —                                  | read-only endpoints              | POST paths that may be retried after a 5xx or a timeout.                    |
| `tryoto.circuit_breaker.enabled`    | `TRYOTO_CIRCUIT_BREAKER`           | `true`                           | Fail fast after repeated failures.                                          |
| `tryoto.circuit_breaker.threshold`  | —                                  | `5`                              | Consecutive failed calls that open the circuit.                             |
| `tryoto.circuit_breaker.cooldown`   | —                                  | `30`                             | Seconds the circuit stays open.                                             |
| `tryoto.logging.channel`           | `TRYOTO_LOG_CHANNEL`               | `null`                           | Log channel. `null` uses the default channel.                               |
| `tryoto.logging.level`             | `TRYOTO_LOG_LEVEL`                 | `debug`                          | Level for successful requests.                                              |
| `tryoto.logging.log_requests`      | `TRYOTO_LOG_REQUESTS`              | `false`                          | Log every request (method, path, status, duration, attempt, correlation id). |
| `tryoto.logging.log_payloads`      | `TRYOTO_LOG_PAYLOADS`              | `false`                          | Add the query, request and response bodies (masked).                        |
| `tryoto.logging.log_errors`        | `TRYOTO_LOG_ERRORS`                | `true`                           | Log failed attempts and incidents (retries, rate limits, circuit trips) as warnings. |
| `tryoto.logging.mask`              | —                                  | tokens, keys, contact details    | Keys replaced with `***` in logged payloads, at any depth.                  |
| `tryoto.routes.set_webhook.enabled`    | `TRYOTO_SET_WEBHOOK_ROUTE`     | `true`                           | Register `GET /tryoto/set-webhook`. `false` removes the route.                |
| `tryoto.routes.set_webhook.middleware` | —                              | `['web', 'auth', 'can:manage-tryoto-webhooks']` | Middleware protecting the set-webhook route.                   |
| `tryoto.routes.callback.middleware`    | —                              | `[]`                             | Extra middleware for the webhook callback, e.g. `['throttle:120,1']`.         |
| `tryoto.webhook.url`               | `TRYOTO_WEBHOOK_URL`               | `route('tryoto.callback')`       | URL registered by `setWebhook()`.                                           |
| `tryoto.webhook.type`              | `TRYOTO_WEBHOOK_TYPE`              | `orderStatus`                    | `orderStatus`, `shipmentError`, `newOrders` or `walletTransaction`.         |
| `tryoto.webhook.authorization_key` | `TRYOTO_WEBHOOK_AUTHORIZATION_KEY` |                                  | Sent to OTO on registration; required on incoming calls when set.           |
| `tryoto.webhook.secret_key`        | `TRYOTO_WEBHOOK_SECRET`            |                                  | Key OTO uses to sign webhook payloads.                                      |
| `tryoto.webhook.verify_signature`  | `TRYOTO_WEBHOOK_VERIFY_SIGNATURE`  | `false`                          | Reject incoming calls whose signature does not match `secret_key`.          |
| `tryoto.webhook.idempotency_ttl`   | `TRYOTO_WEBHOOK_IDEMPOTENCY_TTL`   | `1440`                           | Minutes to remember processed webhook payloads. `0` disables duplicate suppression. |
| `tryoto.webhook.timestamp_format`  | —                                  | `yyyy-MM-dd HH:mm:ss`            | Timestamp format OTO uses in payloads.                                      |
| `tryoto.webhook.order_prefix`      | —                                  | `''`                             | Prefix OTO strips from order ids before sending the webhook.                |

Notification options (`tryoto.notifications.*`). Everything defaults to `null`, so no notification is sent until you set credentials:

| Key                                     | Env variable                             | Default                    | Description                                                              |
| --------------------------------------- | ---------------------------------------- | -------------------------- | ------------------------------------------------------------------------ |
| `notifications.locale`                  | `TRYOTO_NOTIFICATIONS_LOCALE`            | `en`                       | Message language: `en` or `tr`. Other locales fall back to English.        |
| `notifications.types`                   | —                                        | `null`                     | `null` for all webhook types, or e.g. `['orderStatus', 'shipmentError']`. |
| `notifications.statuses`                | —                                        | `null`                     | `null` for all order statuses, or e.g. `['delivered', 'returned']`.       |
| `notifications.queue`                   | `TRYOTO_NOTIFICATIONS_QUEUE`             | `null`                     | Queue name. `null` sends during the webhook request.                      |
| `notifications.queue_connection`        | `TRYOTO_NOTIFICATIONS_QUEUE_CONNECTION`  | `null`                     | Queue connection. `null` uses the default.                                |
| `notifications.slack.webhook_url`       | `TRYOTO_SLACK_WEBHOOK_URL`               | `null`                     | Slack incoming webhook URL. Setting it enables Slack.                     |
| `notifications.slack.channel`           | `TRYOTO_SLACK_CHANNEL`                   | `null`                     | Channel override (legacy webhooks only).                                  |
| `notifications.slack.username`          | `TRYOTO_SLACK_USERNAME`                  | `null`                     | Bot name override (legacy webhooks only).                                 |
| `notifications.telegram.bot_token`      | `TRYOTO_TELEGRAM_BOT_TOKEN`              | `null`                     | Bot token from @BotFather. Set it with `chat_id` to enable Telegram.      |
| `notifications.telegram.chat_id`        | `TRYOTO_TELEGRAM_CHAT_ID`                | `null`                     | User, group or channel id.                                                |
| `notifications.telegram.thread_id`      | `TRYOTO_TELEGRAM_THREAD_ID`              | `null`                     | Forum topic id (optional).                                                |
| `notifications.telegram.api_url`        | `TRYOTO_TELEGRAM_API_URL`                | `https://api.telegram.org` | For self-hosted Bot API servers.                                          |
| `notifications.mail.to`                 | `TRYOTO_MAIL_TO`                         | `null`                     | Recipients, comma separated or an array. Setting it enables email.        |
| `notifications.mail.mailer`             | `TRYOTO_MAIL_MAILER`                     | `null`                     | Mailer from `config/mail.php`. `null` uses the default.                   |
| `notifications.mail.from_address`       | `TRYOTO_MAIL_FROM_ADDRESS`               | `null`                     | Sender address. `null` uses `mail.from.address`.                          |
| `notifications.mail.from_name`          | `TRYOTO_MAIL_FROM_NAME`                  | `null`                     | Sender name. `null` uses `mail.from.name`.                                |
| `notifications.mail.subject_prefix`     | `TRYOTO_MAIL_SUBJECT_PREFIX`             | `[OTO]`                    | Prepended to the subject, which is the message title.                     |

## Securing webhooks

> [!IMPORTANT]
> The webhook callback is a public URL. Until you lock it down, anyone who knows it can send fake
> order updates ("delivered", "returned", ...) to your app. Do both steps below before going live.

**1. Require the authorization key.** OTO sends it in the `Authorization` header of every call.
Calls without it get `401`:

```dotenv
TRYOTO_WEBHOOK_AUTHORIZATION_KEY=a-long-random-string
```

**2. Verify the payload signature.** OTO signs each payload with HmacSHA256 using your secret key:

```dotenv
TRYOTO_WEBHOOK_SECRET=another-long-random-string
TRYOTO_WEBHOOK_VERIFY_SIGNATURE=true
```

Both keys are sent to OTO when you register the webhook, so run `$oto->setWebhook()` (or
`updateWebhook()`) again after changing them.

`verify_signature` stays off by default because the keys only take effect once the webhook is
registered with them. While it is off in production:

- the callback logs a warning (once a day) on the package log channel;
- `php artisan tryoto:check` reports it as a warning;
- turning it on without a `secret_key` is a configuration error, so you can't end up rejecting
  every call by accident.

Also keep the `set-webhook` route behind its middleware (see [The `set-webhook` route](#the-set-webhook-route))
and serve the callback over HTTPS.

## Production checklist

Go through this list before you ship, and again after changing credentials or servers. See
[SECURITY.md](SECURITY.md) for how to report a vulnerability and more hardening tips.

**Credentials**

- [ ] `TRYOTO_REFRESH_TOKEN` and the webhook keys live in `.env` or your secret manager, never in git.
- [ ] Rotate the OTO refresh token periodically (and right away when someone with access leaves):
  generate a new one in the OTO dashboard, update `TRYOTO_REFRESH_TOKEN`, run
  `php artisan config:cache` if you cache config, then `php artisan tryoto:check --fresh`. The
  cached access token is replaced on the next 401.
- [ ] `APP_KEY` is set and stable: the cached access token is encrypted with it.
- [ ] `TRYOTO_SANDBOX=false` on production, `true` everywhere else.

**Webhooks**

- [ ] `TRYOTO_WEBHOOK_AUTHORIZATION_KEY` is set (see [Securing webhooks](#securing-webhooks)).
- [ ] `TRYOTO_WEBHOOK_SECRET` is set and `TRYOTO_WEBHOOK_VERIFY_SIGNATURE=true`.
- [ ] The webhook was (re-)registered with those keys, over HTTPS (`tryoto:check` shows it as registered).
- [ ] `GET /tryoto/set-webhook` keeps its `auth` + `can:manage-tryoto-webhooks` middleware and only
  administrators pass the gate, or the route is disabled with `TRYOTO_SET_WEBHOOK_ROUTE=false`.
- [ ] Heavy listeners of `TryotoWebhookReceived` implement `ShouldQueue`, so OTO gets its `200` quickly.

**Infrastructure**

- [ ] The cache store is shared by every server and worker (Redis, Memcached or database) and
  supports locks. The token, the token lock, the circuit breaker and webhook idempotency all live there.
- [ ] A queue worker runs if you set `TRYOTO_NOTIFICATIONS_QUEUE` or queue your listeners, for
  example under Supervisor: `php artisan queue:work --queue=tryoto,default`.
- [ ] Consider `TRYOTO_THROW_ON_ERROR=true` so failed calls can't go unnoticed.

**Monitoring**

- [ ] `TRYOTO_LOG_CHANNEL` points to a channel you actually watch; `TRYOTO_LOG_ERRORS` stays `true`.
- [ ] Alert on `401` problems: an expired or revoked refresh token makes every call throw
  `TryotoException` ("OTO authorization failed ..."), so watch your exception tracker for it. A
  single `401` on an API call is handled for you by refreshing the access token.
- [ ] Alert on the package warnings: "rate limited by OTO (429)", "circuit breaker opened" and
  failed attempts ("connection failed", `5xx`).
- [ ] `TRYOTO_LOG_PAYLOADS` stays `false` unless you are debugging; payloads contain customer data
  even with masking.
- [ ] `php artisan tryoto:check` runs in your deployment pipeline (it exits with `1` on failure),
  and on a schedule or with `--watch` for ongoing monitoring.

## Quick start

`TryotoService` is bound as a singleton. Inject it anywhere:

```php
use Siberfx\LaravelTryoto\app\Services\TryotoService;

class ShippingController
{
    public function __construct(private TryotoService $oto)
    {
    }

    public function ship(string $orderId)
    {
        // pick the first delivery option offered for the order...
        $options = $this->oto->getDeliveryFee($orderId);
        $optionId = $options['deliveryCompany'][0]['deliveryOptionId'];

        // ...create the shipment and return the AWB print URL
        $this->oto->createShipment($orderId, $optionId);

        return $this->oto->printAwb($orderId)['printAWBURL'];
    }
}
```

Methods return the decoded JSON response as an array. `listOrders()` and `orderDetail()` return
objects (`stdClass`), as in earlier versions.

### Sending your orders to OTO

The package controller only handles the webhook routes. Build the OTO order from your own data in
your own controller or job. A typical mapping from an Eloquent order:

```php
use App\Models\Order;
use Siberfx\LaravelTryoto\app\Services\TryotoService;

class SendOrderToOto
{
    public function __construct(private TryotoService $oto)
    {
    }

    public function __invoke(Order $order): array
    {
        return $this->oto->createOrder([
            'orderId' => $order->reference,
            'pickupLocationCode' => 'main-warehouse',
            'payment_method' => $order->is_paid ? 'paid' : 'cod',
            'amount' => $order->total,
            'amount_due' => $order->is_paid ? 0 : $order->total,
            'subtotal' => $order->subtotal,
            'shippingAmount' => $order->shipping_total,
            'currency' => $order->currency,
            'packageCount' => 1,
            'packageWeight' => $order->weight_kg,
            'orderDate' => $order->created_at->format('d/m/Y H:i'),
            'customer' => [
                'name' => $order->customer_name,
                'email' => $order->customer_email,
                'mobile' => $order->customer_phone,
                'address' => $order->address_line,
                'district' => $order->district,
                'city' => $order->city,
                'country' => $order->country_code,
                'postcode' => $order->postcode,
            ],
            'items' => $order->lines->map(fn ($line) => [
                'productId' => $line->product_id,
                'name' => $line->name,
                'price' => $line->unit_price,
                'rowTotal' => $line->unit_price * $line->quantity,
                'taxAmount' => $line->tax_total,
                'quantity' => $line->quantity,
                'sku' => $line->sku,
            ])->all(),
        ]);
    }
}
```

See the "Create Order" section of the [OTO API docs](https://apis.tryoto.com/) for every field.

## Authentication

OTO access tokens are valid for one hour. On the first API call the service exchanges your refresh
token (`POST /rest/v2/refreshToken`) for an access token and caches it for `cache_time` minutes.
Every request sends it as `Authorization: Bearer <token>`.

- If OTO answers `401`, the token is refreshed and the request is retried **once**. If another
  worker already renewed the token in the meantime, that token is reused instead of fetching yet
  another one.
- The token exchange runs under a cache lock (`<cache_name>_lock`). When the token expires under
  load, one worker fetches a new token while the others wait up to 15 seconds and then reuse it,
  so OTO's `/refreshToken` endpoint isn't hit by every worker at once. Cache stores without lock
  support simply skip the lock.
- If the token exchange itself fails, `Siberfx\LaravelTryoto\app\Exceptions\TryotoException` is thrown.
- `$oto->authorize(fresh: true)` forces a new token.
- The cached token is encrypted with your `APP_KEY` (`tryoto.cache_encrypt`, on by default), so
  someone who can read the cache store can't reuse it. An entry that can't be decrypted (a
  plaintext token cached by 3.x, or one encrypted with an old `APP_KEY`) is discarded and a new
  token is fetched.

## Retries and circuit breaker

Every call goes through `request()`, which handles transient failures for you:

- **Retries.** Connection errors and `5xx` responses are retried up to `retry.attempts` times in
  total, waiting `base_delay * 2^(attempt - 1)` milliseconds with random jitter (capped at
  `max_delay`). GET, PUT and DELETE requests are always retried. POST requests are only retried
  when the endpoint is read-only (listed in `retry.safe_post_paths`, e.g. `orderStatus`,
  `checkDeliveryFee`) or when the connection was never established, so `createOrder()`,
  `createShipment()` and the like are never sent twice.
- **Rate limits.** A `429 Too Many Requests` is retried for every method, because OTO rejected the
  request without processing it. The package waits for the `Retry-After` header (seconds or an
  HTTP date), or the jittered backoff when there is none, never longer than `retry.max_delay`.
  Every rate limit is logged as a warning, and when attempts run out the `429` response is returned
  (or thrown as `TryotoApiException` with `throw_on_error`). Rate limits don't count towards the
  circuit breaker.
- **Circuit breaker.** When `circuit_breaker.threshold` calls in a row fail (a connection error, or
  a `5xx` once retries are used up), the circuit opens for `cooldown` seconds. During that time
  every call throws `TryotoException` ("circuit breaker open") without contacting OTO, and the
  trip is logged as a warning. The state lives in your cache store, so all workers share it. After
  the cooldown one call is let through: a success closes the circuit, a failure opens it again.
- **Unreachable API.** When the last attempt fails to connect, a `TryotoException` is thrown with
  the original `Illuminate\Http\Client\ConnectionException` as `getPrevious()`.

`4xx` responses are neither retried nor counted as failures.

### Timeouts

`tryoto.timeout` (30 seconds) applies to every request unless a prefix in `tryoto.timeouts`
matches the path; the longest matching prefix wins:

```php
'timeouts' => [
    '/rest/v2/healthCheck' => 10,       // fail fast for monitoring
    '/rest/v2/print' => 60,             // print/{orderId} and printLabel render documents
    '/rest/v2/createShipment' => 45,    // carrier booking can be slow
    '/rest/v2/orders' => 20,            // listOrders()
],
```

Recommended values: 5-10 seconds for health checks, 20-30 seconds for reads and order updates,
45-60 seconds for shipment creation and label printing. For a one-off call, pass `timeout` to
`request()`, `call()` or `callObject()`:

```php
$oto->call('POST', '/rest/v2/printLabel', ['orderId' => 'A-1', 'type' => 'awb'], timeout: 120);
```

## Logging

Point the package at a log channel and choose what to record:

```dotenv
TRYOTO_LOG_CHANNEL=tryoto      # a channel from config/logging.php, or empty for the default
TRYOTO_LOG_REQUESTS=true       # one entry per request
TRYOTO_LOG_PAYLOADS=false      # add request and response bodies
```

Each entry carries the method, path, status, duration in milliseconds, attempt number and a
correlation id:

```text
[tryoto] POST /rest/v2/createShipment 200 {"method":"POST","path":"/rest/v2/createShipment","status":200,"duration_ms":312.4,"attempt":1,"correlation_id":"6f1c..."}
```

- Failed attempts (connection errors, `5xx`) and incidents (circuit breaker trips, rate limits)
  are logged as warnings even when `log_requests` is off. Set `TRYOTO_LOG_ERRORS=false` to silence them.
- Payload values whose key is listed in `logging.mask` (tokens, webhook keys, signatures, phone,
  mobile, email, customer, address, ...) are replaced with `***` at any depth. The `Authorization`
  header is never logged.
- Every request sends an `X-Correlation-ID` header to OTO. When the code runs inside an HTTP
  request that carries `X-Correlation-ID` or `X-Request-ID`, that id is reused, so a page view or
  webhook can be traced through your logs and OTO's support. Otherwise a UUID is generated per call
  and kept across its retries.

## Usage

### Orders

```php
$oto->createOrder([
    'orderId' => '1234',
    'pickupLocationCode' => 'jdd_wh',
    'createShipment' => false,
    'payment_method' => 'paid', // or "cod"
    'amount' => 100,
    'amount_due' => 0,
    'currency' => 'SAR',
    'packageCount' => 1,
    'packageWeight' => 1,
    'orderDate' => '30/12/2026 15:45',
    'customer' => [
        'name' => 'John Doe',
        'email' => 'john@doe.com',
        'mobile' => '966500000000',
        'address' => 'Street 1',
        'city' => 'Riyadh',
        'country' => 'SA',
    ],
    'items' => [
        ['productId' => 1, 'name' => 'Product', 'price' => 100, 'quantity' => 1, 'sku' => 'SKU-1'],
    ],
]);

$oto->updateOrder($body);
$oto->listOrders(page: 1, filters: ['status' => 'delivered', 'minDate' => '2026-01-01', 'maxDate' => '2026-02-01']);
$oto->orderDetail('1234');
$oto->cancelOrder('1234');
$oto->holdOrder('1234', 'Waiting for stock', 'en');
$oto->unHoldOrder('1234');
$oto->updateOrderStatus(['1234', '1235'], 'delivered', 'Delivered by own fleet', '2026-10-05 12:00:00');
$oto->checkOrderAvailability('1234', ruleIds: [1, 2]);
$oto->customerNotifications('1234');
```

### Shipping prices and shipments

```php
$oto->checkOTODeliveryFee(['weight' => 1, 'originCity' => 'Riyadh', 'destinationCity' => 'Jeddah', 'height' => 10, 'width' => 10, 'length' => 10]);
$oto->checkDeliveryFee(['weight' => 1, 'totalDue' => 0, 'originCity' => 'Riyadh', 'destinationCity' => 'Jeddah']);
$oto->getDeliveryFee('1234');                    // options for an existing order
$oto->getDeliveryOptions(['city' => 'Riyadh']);  // or ['id' => 10]

$oto->createShipment('1234', deliveryOptionId: 564);
$oto->cancelShipment('1234', shipmentId: 987);
```

### Printing

```php
$oto->printAwb('1234');                                    // ['printAWBURL' => ..., 'trackingNumber' => ...]
$oto->printAwb('1234', ['printReverseShipment' => true]);
$oto->printAwb('1234', ['internationalProforma' => true]);
$oto->printLabel('1234', type: 'awb', returnUrl: true);    // proforma, awb, orderDetailsTemplate, return-order
```

### Tracking

```php
$oto->orderStatus('1234');
$oto->orderStatus('1234', ['labelType' => 'ZPL']);
$oto->orderHistory(['1234', '1235']);
$oto->trackShipment(['trackingNumber' => 'ASD00123', 'deliveryCompanyName' => 'aramex']);
```

### Returns

```php
$oto->createReturnShipment(['orderId' => '1234', 'deliveryOptionId' => 564, 'pickupLocationCode' => 'jdd_wh', 'items' => [/* ... */]]);
$oto->getReturnLink('1234');
$oto->getReturnDetails('1234');
$oto->triggerReturnSms('1234');
```

### Pickup locations

```php
$oto->createPickupLocation(['type' => 'warehouse', 'code' => 'jdd_wh', 'name' => 'Jeddah WH', 'city' => 'Jeddah', 'country' => 'SA' /* ... */]);
$oto->updatePickupLocation(['code' => 'jdd_wh', 'status' => 'active' /* ... */]);
$oto->getPickupLocationList(['status' => 'active']);
$oto->pickupLocationWorkingHours([/* ... */]);
```

### Account and transactions

```php
$oto->healthCheck();
$oto->accountInfo();
$oto->buyCredit(500);
$oto->requestMobileVerification('966500000000');
$oto->verifyMobileNumber('966500000000', $code, $token);
$oto->shippingPriceTransactions(['orderId' => '1234']);
$oto->creditTransactions(['page' => 1, 'perPage' => 50, 'minDate' => '2026-01-01', 'maxDate' => '2026-02-01']);
$oto->shipmentTransactions(['page' => 1]);
$oto->codTransactions(['page' => 1]);
```

### Products, boxes and stock

```php
$oto->createProduct(['productName' => 'T-shirt', 'sku' => 'TS-1', 'price' => 50]);
$oto->productList(currentPage: 1, pageSize: 50);
$oto->addBox('medium', 30, 20, 15);          // name, length, width, height (cm)
$oto->updateBox('medium', 30, 25, 15);
$oto->getBox('medium');                      // or getBox() for all boxes

$oto->updateStockQuantity(['actionType' => 'adjust', 'locationCode' => 'jdd_wh', 'sku' => 'TS-1', 'qty' => 10]);
$oto->checkInventoryStock(['TS-1', 'TS-2']);
$oto->checkGlobalStock('TS-1');
$oto->createInventoryOrder([/* ... */]);
$oto->updatePackingStatus('1234', 'packed');
$oto->getPackingOrders('jdd_wh');
$oto->availableStoresForPickup($items, selectedCity: 'Riyadh');
$oto->availableCitiesForPickup();
```

### Coverage, cities and addresses

```php
$oto->checkCoverage(['lat' => 24.7, 'lon' => 46.6, 'city' => 'Riyadh']);
$oto->availableCities(limit: 50);
$oto->availableTimeslots(['serviceType' => '...', 'packageSize' => 'small', 'lat' => 24.7, 'lon' => 46.6]);
$oto->getCities('SA', page: 1, perPage: 100);
$oto->getDeliveryEstimation([/* ... */]);
$oto->aiEstimatedDeliveryDates([/* ... */]);
$oto->nationalAddressFromShortCode('RGUC8214');
```

### Any other endpoint

Endpoints without a dedicated method (marketplace, brands, sales channels, OTO Flex, carrier
activation, ...) use the same authentication and retry handling through `call()` and `request()`:

```php
$oto->call('GET', '/rest/v2/getBrandList');                                       // array|null
$oto->call('POST', '/rest/v2/assignDriver', ['orderIDs' => ['1234'], 'driverID' => 5]);
$oto->call('GET', '/rest/v2/creditTransactions', query: ['page' => 2]);

$response = $oto->request('GET', '/rest/v2/salesChannel/getSalesChannelsList');   // Illuminate\Http\Client\Response
$response->status();
```

### Response objects

The wrapper methods return arrays. When you prefer objects, `callDto()` sends the same request as
`call()` and wraps the decoded body in a `Data` class (or returns `null` when the body isn't JSON):

```php
use Siberfx\LaravelTryoto\app\Data\DeliveryFee;
use Siberfx\LaravelTryoto\app\Data\OrderStatus;

$fees = $oto->callDto(DeliveryFee::class, 'POST', '/rest/v2/getDeliveryFee', ['orderId' => 'A-1']);
$fees->options();               // every delivery option
$option = $fees->cheapest();    // the lowest price, or null
$fees->option(564);             // a single option by deliveryOptionId

$status = $oto->callDto(OrderStatus::class, 'POST', '/rest/v2/orderStatus', ['orderId' => 'A-1']);
$status->status();              // "shipmentInProgress"
$status->trackingNumber();
$status->trackingUrl();
$status->isDelivered();
$status->isFinal();             // delivered, returned or canceled
```

Every `Data` object is read-only and behaves like the array it wraps (`$status['status']`,
`foreach`, `count()`, `json_encode()`), with dot-notation access through `get()`
(`$fees->get('deliveryCompany.0.price')`), `has()`, `successful()` and `toArray()`. Fields OTO adds
later are kept. Extend `Data` for your own response types:

```php
use Siberfx\LaravelTryoto\app\Data\Data;

class Brand extends Data
{
    public function name(): ?string
    {
        return $this->get('brandName');
    }
}

$brands = $oto->callDto(Brand::class, 'GET', '/rest/v2/getBrandList');
```

## Webhooks

### Registering

```php
$oto->setWebhook();                                    // defaults from the "webhook" config section
$oto->setWebhook(['webhookType' => 'shipmentError']);  // override any field
$oto->listWebhooks();                                  // or listWebhooks($id)
$oto->updateWebhook(59, ['url' => 'https://example.com/oto']);
$oto->deleteWebhook(59);
```

OTO allows up to 10 webhooks per account and supports four types: `orderStatus`, `shipmentError`,
`newOrders` and `walletTransaction`.

### The `set-webhook` route

The package exposes `GET /tryoto/set-webhook` (route `tryoto.set-webhook`), which calls
`setWebhook()` with your config. It is protected by the middleware in
`tryoto.routes.set_webhook.middleware`, by default `web`, `auth` and `can:manage-tryoto-webhooks`.
Laravel denies abilities that aren't defined, so nobody can use the route until you define the gate:

```php
// AppServiceProvider::boot()
use Illuminate\Support\Facades\Gate;

Gate::define('manage-tryoto-webhooks', fn ($user) => $user->is_admin);
```

Change the middleware in the published config (for example `['api', 'auth:sanctum', 'can:manage-tryoto-webhooks']`),
or remove the route entirely if you register webhooks from code:

```dotenv
TRYOTO_SET_WEBHOOK_ROUTE=false
```

> [!WARNING]
> Never remove the middleware from this route. Anyone who can call it can re-point your OTO webhook.

### Receiving

OTO calls `POST|PUT /tryoto/webhook/callback` (route `tryoto.callback`). The controller:

1. returns `401` if `authorization_key` is set and the `Authorization` header doesn't match it (with or without a `Bearer ` prefix);
2. returns `401` if `verify_signature` is enabled and the signature is invalid. OTO signs `orderId:status:timestamp` with HmacSHA256 using your `secret_key`, Base64 encoded;
3. returns `422` for an empty payload;
4. answers `{"success": true, "duplicate": true}` without dispatching anything if the exact same payload was already processed in the last `webhook.idempotency_ttl` minutes (default 1440, `0` disables). OTO retries deliveries it considers failed, so this keeps your listeners from handling the same status twice;
5. dispatches `Siberfx\LaravelTryoto\app\Events\TryotoWebhookReceived` and responds `{"success": true}`. If a synchronous listener throws, the idempotency key is released and the error is returned to OTO, so its retry is processed normally.

Handle the event with a listener:

```php
use Illuminate\Support\Facades\Event;
use Siberfx\LaravelTryoto\app\Events\TryotoWebhookReceived;

Event::listen(function (TryotoWebhookReceived $event) {
    $orderId  = $event->payload['orderId'];
    $status   = $event->payload['status'] ?? null;          // shipmentProcessing, delivered, returned, ...
    $tracking = $event->payload['trackingNumber'] ?? null;

    Order::where('reference', $orderId)->update(['shipping_status' => $status]);
});
```

`$event->data()` wraps the payload in a `WebhookPayload` object whose accessors work for every
webhook type (`newOrders` nests the order under `order`, `walletTransaction` uses
`transactionStatus`):

```php
Event::listen(function (TryotoWebhookReceived $event) {
    $webhook = $event->data();

    $webhook->type();             // orderStatus, shipmentError, newOrders or walletTransaction
    $webhook->orderId();
    $webhook->status();
    $webhook->trackingNumber();
    $webhook->get('driverName');  // any other field, with dot notation
});
```

To verify a signature yourself, for example in your own route:

```php
TryotoService::verifyWebhookSignature($request->all(), config('laravel-tryoto.tryoto.webhook.secret_key'));
```

## Notifications: Slack, Telegram and email

Accepted webhook calls can be forwarded to Slack, Telegram and email. Every channel is off until its credentials are
set; leave them `null` if you don't need notifications.

```dotenv
# Slack: create an incoming webhook at https://api.slack.com/messaging/webhooks
TRYOTO_SLACK_WEBHOOK_URL=https://hooks.slack.com/services/T000/B000/XXXX

# Telegram: create a bot with @BotFather and add it to your chat
TRYOTO_TELEGRAM_BOT_TOKEN=123456:ABC-DEF
TRYOTO_TELEGRAM_CHAT_ID=-1001234567890

# Email: uses your app's Laravel mailer (config/mail.php)
TRYOTO_MAIL_TO=ops@shop.test,owner@shop.test

# optional: send from a queue worker instead of during the webhook request
TRYOTO_NOTIFICATIONS_QUEUE=notifications

# optional: message language, en (default) or tr
TRYOTO_NOTIFICATIONS_LOCALE=tr
```

Each webhook type gets its own message:

| Webhook type        | Example message                                                              |
| ------------------- | ---------------------------------------------------------------------------- |
| `orderStatus`       | **✅ Order 1234 is delivered** · Carrier: aramex · Tracking number · tracking link |
| `shipmentError`     | **⚠️ Shipment error for order 7523** · Error · Code · Carrier response        |
| `newOrders`         | **🆕 New order OID-23331-1035** · Status · Total · Payment · Customer · Items |
| `walletTransaction` | **💳 Wallet transaction -29** · Order · Type · Status · Remaining balance     |

Limit what gets sent in `config/laravel-tryoto.php`:

```php
'notifications' => [
    'types' => ['orderStatus', 'shipmentError'],  // null = all types
    'statuses' => ['delivered', 'returned'],      // null = all statuses (orderStatus only)
    // ...
],
```

Emails are HTML, with the same title, fields and tracking button as the chat messages. The subject is
the message title, e.g. `[OTO] ✅ Order 1234 is delivered`.

A failing channel is passed to Laravel's exception handler with `report()`. It doesn't stop the
other channels and doesn't change the response sent to OTO.

### Languages

Messages are in English by default. Set `TRYOTO_NOTIFICATIONS_LOCALE=tr` to send them in Turkish:

| Locale | Example title                            | Field labels                         |
| ------ | ---------------------------------------- | ------------------------------------ |
| `en`   | ✅ Order 1234 is delivered               | Status, Carrier, Tracking number     |
| `tr`   | ✅ 1234 numaralı sipariş: teslim edildi  | Durum, Kargo firması, Takip numarası |

The language is set by this setting only, not by the app's `app.locale`, so notifications stay
the same language no matter which user triggered them. Known OTO status codes (`delivered`,
`outForDelivery`, `pickedUp`, ...) get readable names in the title. Unknown codes are shown as
sent, and the `Status` field always shows the raw code.

To change the wording or add another language, publish the language files:

```bash
php artisan vendor:publish --provider="Siberfx\LaravelTryoto\TryotoServiceProvider" --tag=lang
```

This copies them to `lang/vendor/tryoto/{en,tr}/notifications.php`. Add e.g.
`lang/vendor/tryoto/de/notifications.php` and set the locale to `de`. Any line missing from a
translation falls back to English.

You can also pick the language per message:

```php
TryotoMessage::fromWebhook($payload, 'tr');
TryotoMessage::make('Günlük rapor', 'tr')->field('Kargolanan', 42);
```

### Sending your own messages

```php
use Siberfx\LaravelTryoto\app\Notifications\TryotoMessage;
use Siberfx\LaravelTryoto\app\Notifications\TryotoNotifier;

app(TryotoNotifier::class)->send(
    TryotoMessage::make('📦 Daily shipping report')
        ->field('Shipped', 42)
        ->field('Delivered', 37)
        ->link('https://app.tryoto.com', 'Open OTO')
);
```

### Custom channels

Implement `NotificationChannel` and register it, for example in `AppServiceProvider::boot()`:

```php
use Siberfx\LaravelTryoto\app\Notifications\Channels\NotificationChannel;
use Siberfx\LaravelTryoto\app\Notifications\TryotoMessage;
use Siberfx\LaravelTryoto\app\Notifications\TryotoNotifier;

class DiscordChannel implements NotificationChannel
{
    public function isConfigured(): bool
    {
        return filled(config('services.discord.webhook'));
    }

    public function send(TryotoMessage $message): void
    {
        Http::post(config('services.discord.webhook'), ['content' => $message->title])->throw();
    }
}

app(TryotoNotifier::class)->extend('discord', new DiscordChannel());
```

## Error handling

### Invalid arguments

Wrapper methods check their arguments before sending anything. An empty order id, shipment id,
phone, sku or status, an empty list, or a body without its required fields (for example
`createOrder()` without `orderId`, `customer` and `items`, or `trackShipment()` without
`trackingNumber`) throws `InvalidArgumentException`, and no request is sent:

```php
$oto->cancelOrder('');
// InvalidArgumentException: cancelOrder(): orderId must not be empty.

$oto->createOrder(['orderId' => 'A-1']);
// InvalidArgumentException: createOrder(): missing required field(s): customer, items.
```

### API errors

The package has two modes, picked with `tryoto.throw_on_error` (`TRYOTO_THROW_ON_ERROR`).

**Returning errors (default, `false`).** Non-2xx responses aren't thrown. OTO's error body is
returned so you can inspect it, and a body that isn't JSON comes back as `null`:

```php
$result = $oto->cancelOrder('missing');
// ['success' => false, 'otoErrorCode' => 'OTO1002', 'otoErrorMessage' => 'The order ID does not exist']

if (($result['success'] ?? false) !== true) {
    report(new RuntimeException($result['otoErrorMessage'] ?? 'OTO request failed'));
}
```

**Throwing errors (`true`, recommended for new projects).** `call()`, `callObject()` and every
wrapper method throw `TryotoApiException` when OTO answers with a non-2xx status, a body that
isn't JSON, or `"success": false`:

```php
use Siberfx\LaravelTryoto\app\Exceptions\TryotoApiException;

try {
    $oto->cancelOrder('missing');
} catch (TryotoApiException $e) {
    $e->status;            // 404
    $e->otoErrorCode;      // "OTO1002"
    $e->otoErrorMessage;   // "The order ID does not exist"
    $e->method;            // "POST"
    $e->path;              // "/rest/v2/cancelOrder"
    $e->response;          // the Illuminate\Http\Client\Response
    $e->getMessage();      // "OTO API error on POST /rest/v2/cancelOrder: The order ID does not exist [OTO1002] (HTTP 404)"
}
```

`request()` always returns the raw `Response`, whatever the mode.

### Exceptions at a glance

| Exception                  | When                                                                                   |
| -------------------------- | -------------------------------------------------------------------------------------- |
| `InvalidArgumentException` | A wrapper method got an empty id or a body without its required fields. Nothing is sent. |
| `TryotoApiException`       | `throw_on_error` is on and OTO answered with an error (see above).                     |
| `TryotoException`          | The refresh token exchange failed, OTO is unreachable after retries, the circuit breaker is open, or the config is invalid. |

`TryotoApiException` extends `TryotoException`, so catching `TryotoException` covers every OTO
failure:

```php
use Siberfx\LaravelTryoto\app\Exceptions\TryotoException;

try {
    $oto->accountInfo();
} catch (TryotoException $e) {
    $e->getMessage();   // e.g. "OTO authorization failed: Refresh Token is required (HTTP 400)"
    $e->response;       // the Illuminate\Http\Client\Response, when there was one
}
```

The full list of `OTO1xxx` error codes is in the "Error Codes" section of the [API docs](https://apis.tryoto.com/).

## Health check command

`php artisan tryoto:check` verifies the integration end to end:

| Check                 | Fails when                                                    | Warns when                                         |
| --------------------- | ------------------------------------------------------------- | -------------------------------------------------- |
| Configuration         | `configErrors()` reports a problem                            |                                                    |
| Token exchange        | OTO rejects the refresh token or can't be reached             |                                                    |
| API health            | `GET /rest/v2/healthCheck` doesn't answer 2xx                 |                                                    |
| Webhook URL           | no URL is configured and the callback route is missing        | the URL isn't HTTPS                                |
| Webhook authorization |                                                               | `authorization_key` is empty                       |
| Webhook registration  |                                                               | the URL isn't among the webhooks registered at OTO |

```text
$ php artisan tryoto:check
+-----------------------+--------+-----------------------------------------------+
| Check                 | Status | Details                                       |
+-----------------------+--------+-----------------------------------------------+
| Configuration         | OK     | valid, live (https://api.tryoto.com)          |
| Token exchange        | OK     | access token available                        |
| API health            | OK     | HTTP 200 in 184 ms                            |
| Webhook URL           | OK     | https://shop.test/tryoto/webhook/callback     |
| Webhook authorization | OK     | Authorization header required                 |
| Webhook registration  | OK     | registered with OTO                           |
+-----------------------+--------+-----------------------------------------------+
All checks passed.
```

The command exits with `1` when a check fails (warnings don't), so it can gate a deployment:

```bash
php artisan tryoto:check --fresh        # also prove the refresh token still works
php artisan tryoto:check --watch        # repeat every 60 seconds until stopped
php artisan tryoto:check --watch --interval=300 --max-runs=12
```

## Endpoint reference

| Section            | Endpoint                                              | Method                                   |
| ------------------ | ----------------------------------------------------- | ---------------------------------------- |
| Authorization      | `POST /rest/v2/refreshToken`                          | `authorize()`                            |
|                    | `GET /rest/v2/healthCheck`                            | `healthCheck()`                          |
| Account            | `GET /rest/v2/accountInfo`                            | `accountInfo()`                          |
|                    | `POST /rest/v2/buyCredit`                             | `buyCredit()`                            |
|                    | `POST /rest/v2/requestMobileVerification`             | `requestMobileVerification()`            |
|                    | `POST /rest/v2/verifyMobileNumber`                    | `verifyMobileNumber()`                   |
| Transactions       | `POST /rest/v2/getShippingPriceTransactionsList`      | `shippingPriceTransactions()`            |
|                    | `GET /rest/v2/creditTransactions`                     | `creditTransactions()`                   |
|                    | `GET /rest/v2/shipmentTransactions`                   | `shipmentTransactions()`                 |
|                    | `GET /rest/v2/codTransactions`                        | `codTransactions()`                      |
| Orders             | `POST /rest/v2/createOrder`                           | `createOrder()`                          |
|                    | `POST /rest/v2/updateOrder`                           | `updateOrder()`                          |
|                    | `POST /rest/v2/updateOrderStatus`                     | `updateOrderStatus()`                    |
|                    | `POST /rest/v2/cancelOrder`                           | `cancelOrder()`                          |
|                    | `GET /rest/v2/orders`                                 | `listOrders()`                           |
|                    | `POST /rest/v2/holdOrder`                             | `holdOrder()`                            |
|                    | `POST /rest/v2/unHoldOrder`                           | `unHoldOrder()`                          |
|                    | `GET /rest/v2/orderDetails`                           | `orderDetail()`                          |
|                    | `POST /rest/v2/checkOrderAvailability`                | `checkOrderAvailability()`               |
|                    | `GET /rest/v2/orders/{orderId}/customer-notifications`| `customerNotifications()`                |
| Shipping prices    | `POST /rest/v2/checkOTODeliveryFee`                   | `checkOTODeliveryFee()`                  |
|                    | `POST /rest/v2/checkDeliveryFee`                      | `checkDeliveryFee()`                     |
|                    | `POST /rest/v2/getDeliveryFee`                        | `getDeliveryFee()`                       |
|                    | `GET /rest/v2/getDeliveryOptions`                     | `getDeliveryOptions()`                   |
| Shipments          | `POST /rest/v2/createShipment`                        | `createShipment()`                       |
|                    | `POST /rest/v2/cancelShipment`                        | `cancelShipment()`                       |
| Print              | `GET /rest/v2/print/{orderId}`                        | `printAwb()`                             |
|                    | `POST /rest/v2/printLabel`                            | `printLabel()`                           |
| Tracking           | `POST /rest/v2/orderStatus`                           | `orderStatus()`                          |
|                    | `POST /rest/v2/orderHistory`                          | `orderHistory()`                         |
|                    | `POST /rest/v2/trackShipment`                         | `trackShipment()`                        |
| Return shipments   | `POST /rest/v2/createReturnShipment`                  | `createReturnShipment()`                 |
|                    | `POST /rest/v2/getReturnLink`                         | `getReturnLink()`                        |
|                    | `POST /rest/v2/getReturnDetails`                      | `getReturnDetails()`                     |
|                    | `POST /rest/v2/triggerReturnSms`                      | `triggerReturnSms()`                     |
| Pickup locations   | `POST /rest/v2/createPickupLocation`                  | `createPickupLocation()`                 |
|                    | `POST /rest/v2/updatePickupLocation`                  | `updatePickupLocation()`                 |
|                    | `GET /rest/v2/getPickupLocationList`                  | `getPickupLocationList()`                |
|                    | `POST /rest/v2/pickupLocationWorkingHours`            | `pickupLocationWorkingHours()`           |
| Webhooks           | `POST /rest/v2/webhook`                               | `setWebhook()`                           |
|                    | `GET /rest/v2/webhook`                                | `listWebhooks()`                         |
|                    | `PUT /rest/v2/webhook`                                | `updateWebhook()`                        |
|                    | `DELETE /rest/v2/webhook`                             | `deleteWebhook()`                        |
| Products           | `POST /rest/v2/createProduct`                         | `createProduct()`                        |
|                    | `POST /rest/v2/productList`                           | `productList()`                          |
|                    | `POST /rest/v2/addBox`                                | `addBox()`                               |
|                    | `POST /rest/v2/updateBox`                             | `updateBox()`                            |
|                    | `GET /rest/v2/getBox`                                 | `getBox()`                               |
| Stock management   | `POST /rest/v2/updateStockQuantity`                   | `updateStockQuantity()`                  |
|                    | `GET /rest/v2/checkInventoryStock`                    | `checkInventoryStock()`                  |
|                    | `GET /rest/v2/checkGlobalStock`                       | `checkGlobalStock()`                     |
|                    | `POST /rest/v2/createInventoryOrder`                  | `createInventoryOrder()`                 |
|                    | `POST /rest/v2/updatePackingStatus`                   | `updatePackingStatus()`                  |
|                    | `POST /rest/v2/getPackingOrders`                      | `getPackingOrders()`                     |
|                    | `POST /rest/v2/availableStoresForPickup`              | `availableStoresForPickup()`             |
|                    | `POST /rest/v2/availableCitiesForPickup`              | `availableCitiesForPickup()`             |
| Carrier & coverage | `POST /rest/v2/checkCoverage`                         | `checkCoverage()`                        |
|                    | `POST /rest/v2/availableCities`                       | `availableCities()`                      |
|                    | `POST /rest/v2/availableTimeslots`                    | `availableTimeslots()`                   |
|                    | `POST /rest/v2/getCities`                             | `getCities()`                            |
|                    | `POST /rest/v2/getDeliveryEstimation`                 | `getDeliveryEstimation()`                |
|                    | `POST /rest/v2/aiEstimatedDeliveryDates`              | `aiEstimatedDeliveryDates()`             |
| National address   | `POST /rest/v2/getNationalAddressFromShortCode`       | `nationalAddressFromShortCode()`         |
| Anything else      | any                                                   | `call()` / `request()`                   |

### OpenAPI specification

[`openapi.json`](openapi.json) (OpenAPI 3.0) describes every endpoint in the table above: method,
path, query parameters, the body fields the package requires, the bearer authentication and OTO's
error format. Each `operationId` is the name of the `TryotoService` method that calls it. The file
ships with the package (`vendor/siberfx/laravel-tryoto/openapi.json`), so you can:

- browse it in Swagger UI, Redoc, Postman or Insomnia;
- generate a client in another language with OpenAPI Generator;
- validate your fakes or recorded requests against it in contract tests, for example with
  [`league/openapi-psr7-validator`](https://github.com/thephpleague/openapi-psr7-validator).

The package's own test suite checks that every wrapper calls an endpoint described in the spec and
that every operation in the spec has a wrapper. It covers the wrapped endpoints only; see the
[official docs](https://apis.tryoto.com/) for all fields.

## Testing your application

The package uses Laravel's HTTP client, so `Http::fake()` keeps your tests away from the real API:

```php
use Illuminate\Support\Facades\Http;
use Siberfx\LaravelTryoto\app\Services\TryotoService;

it('ships an order', function () {
    Http::fake([
        '*/rest/v2/refreshToken' => Http::response(['access_token' => 'fake-token']),
        '*/rest/v2/createShipment' => Http::response(['success' => true, 'shipmentId' => 1]),
    ]);

    app(TryotoService::class)->createShipment('1234', 564);

    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/rest/v2/createShipment')
        && $request['orderId'] === '1234');
});
```

## Testing the package

```bash
composer install
composer test           # vendor/bin/pest
composer test-coverage  # requires Xdebug or PCOV
composer lint           # Pint, Laravel preset (composer format fixes the style)
composer analyse        # PHPStan with Larastan, level 5, on src
composer check          # lint + analyse + test, as run in CI
```

## Changelog

See [CHANGELOG.md](CHANGELOG.md) for what changed in each release.

## Contributing

Pull requests are welcome. See [CONTRIBUTING.md](CONTRIBUTING.md).

## Security

If you find a security issue, email **info@siberfx.com** instead of opening an issue. See
[SECURITY.md](SECURITY.md).

## Credits

- [Selim Görmüş](https://siberfx.com) - Lead Software Engineer & Maintainer
- [All contributors](https://github.com/siberfx/laravel-tryoto/contributors)

## License

The MIT License (MIT). See [LICENSE.md](LICENSE.md) for details.
