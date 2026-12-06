# Changelog

All notable changes to `siberfx/laravel-tryoto` are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [4.0.0] - 2026-12-06

A hardening release: the package is now safer by default, survives OTO outages and rate limits,
and is observable in production. See [Upgrading from 3.x](#upgrading-from-3x) below.

### Added

- **Retries:** connection errors, `5xx` and `429` responses are retried with exponential backoff and jitter (`tryoto.retry.attempts`, `base_delay`, `max_delay`). Non-idempotent POSTs are only retried for read-only endpoints (`retry.safe_post_paths`) or when the connection was never established, so `createOrder()` and friends are never sent twice.
- **Rate limits:** `429` responses honour `Retry-After` (seconds or an HTTP date), capped by `retry.max_delay`, and are logged.
- **Circuit breaker:** after `circuit_breaker.threshold` consecutive failures, calls fail fast with `TryotoException` for `circuit_breaker.cooldown` seconds. The state is shared through the cache.
- **Logging** (`tryoto.logging`): per request method, path, status, duration, attempt and correlation id (`log_requests`), optional masked payloads (`log_payloads`), and warnings for failures and incidents (`log_errors`, on by default). Every request sends `X-Correlation-ID`, reusing the incoming request's id when there is one.
- **`TryotoApiException`** with `status`, `otoErrorCode`, `otoErrorMessage`, `method`, `path` and `response`, thrown when `tryoto.throw_on_error` is enabled for non-2xx responses, non-JSON bodies and `"success": false`.
- **Per-endpoint timeouts** (`tryoto.timeouts`, keyed by path prefix, with defaults for `healthCheck` and printing) and a `timeout` argument on `request()`, `call()` and `callObject()`.
- **Webhook idempotency:** a payload already processed within `webhook.idempotency_ttl` minutes (default 1440) is acknowledged without dispatching the event again. A failing listener releases the key so OTO's retry is processed.
- **`php artisan tryoto:check`**: checks the configuration, token exchange, API health and webhook settings, exits with `1` on failure, and supports `--fresh`, `--watch`, `--interval` and `--max-runs`.
- **Response objects:** `Data` (read-only, array access, dot-notation `get()`, JSON), `OrderStatus`, `DeliveryFee` and `WebhookPayload`, `callDto()`, and `TryotoWebhookReceived::data()`.
- **Configuration validation:** `TryotoServiceProvider::validateConfig()` / `configErrors()`, run when `TryotoService` is first resolved.
- **`callObject()`**, used by `listOrders()` and `orderDetail()`.
- **`openapi.json`**, an OpenAPI 3.0 description of every wrapped endpoint, with a contract test.
- **Tooling:** Pint (`composer lint` / `format`), PHPStan with Larastan at level 5 (`composer analyse`), `composer check`, and a static analysis GitHub workflow.
- README sections on securing webhooks, a production checklist, retries, logging, timeouts, error handling and the health check command (431 tests in total).

### Changed

- **Breaking:** `GET /tryoto/set-webhook` requires the `web`, `auth` and `can:manage-tryoto-webhooks` middleware (`tryoto.routes.set_webhook.middleware`) and can be disabled with `TRYOTO_SET_WEBHOOK_ROUTE=false`.
- **Breaking:** wrapper methods validate their arguments and throw `InvalidArgumentException` before sending anything. Empty order ids no longer return `[]` silently.
- **Breaking:** wrapper methods have parameter and return types (`string|int` ids, `array` bodies, `?array` results).
- **Breaking:** the cached access token is encrypted with `APP_KEY` (`tryoto.cache_encrypt`, default `true`). Existing plaintext tokens are discarded and replaced on the next call.
- **Breaking:** an unreachable API throws `TryotoException` (with the `ConnectionException` as `getPrevious()`) instead of a raw `ConnectionException`, including during the token exchange.
- **Breaking:** an invalid configuration (e.g. a missing refresh token) throws `TryotoException` when `TryotoService` is resolved.
- **Breaking:** `TryOtoController` only keeps `setWebhook()` and `listenWebhook()`.
- `call()` returns `null` for JSON scalars as well as non-JSON bodies.
- The token exchange runs under a cache lock and re-checks the cache once the lock is held; after a `401`, a token another worker just renewed is reused.
- In production, the callback logs a warning (at most once a day) while webhook signature verification is off; `tryoto:check` reports it too.
- `SECURITY.md`: only 4.x receives security fixes.

### Removed

- **Breaking:** `TryOtoController::auth()`, `cancelOrder()`, `holdOrder()`, `unHoldOrder()`, `updateOrderStatus()`, `orderDetail()`, `orderList()`, `createOrder()`, `dataSet()`, `productsParser()` and the public `$service` property. The hardcoded sample order is gone; build orders in your own code (see the README).

### Upgrading from 3.x

1. **Grant access to `set-webhook`.** If you use `GET /tryoto/set-webhook`, define the gate, e.g. `Gate::define('manage-tryoto-webhooks', fn ($user) => $user->is_admin);`, or change `tryoto.routes.set_webhook.middleware`. If you don't use it, set `TRYOTO_SET_WEBHOOK_ROUTE=false`. A published `routes/tryoto.php` keeps working as before but is not protected: compare it with the package's version.
2. **Republish or merge the config** (`php artisan vendor:publish --tag=config --force`, or copy the new `retry`, `circuit_breaker`, `logging`, `routes`, `timeouts`, `cache_encrypt`, `throw_on_error` and `webhook.idempotency_ttl` keys). Missing keys fall back to the package defaults.
3. **Stop relying on `[]` for empty ids.** Code that passed an empty order id to `orderDetail()`, `cancelOrder()`, `holdOrder()`, `unHoldOrder()` or `updateOrderStatus()` and expected `[]` must check the id first or catch `InvalidArgumentException`. Bodies must contain their required fields, e.g. `createOrder()` needs `orderId`, `customer` and `items`.
4. **Check argument types.** Ids must be strings or integers, amounts and box dimensions numbers, bodies arrays.
5. **Catch `TryotoException` for outages.** Code catching `Illuminate\Http\Client\ConnectionException` around package calls should catch `TryotoException` (the original exception is `getPrevious()`). It is also thrown while the circuit breaker is open.
6. **Replace controller helpers.** If you called `TryOtoController::dataSet()` or the order delegates, call `TryotoService` directly instead.
7. **Make sure the configuration is complete** wherever `TryotoService` is resolved: a missing refresh token now throws there. Run `php artisan tryoto:check` after deploying.
8. **Optional:** set `TRYOTO_THROW_ON_ERROR=true`, `TRYOTO_LOG_CHANNEL` and the webhook keys (see "Securing webhooks" and "Production checklist" in the README).

## [3.1.0] - 2026-10-05

### Added

- Slack, Telegram and email notifications for incoming webhooks (`TryotoNotifier`, `SlackChannel`, `TelegramChannel`, `MailChannel`), with no extra dependencies:
  - every channel is disabled while its credentials are `null` (the default);
  - email goes through the app's Laravel mailer as an HTML `TryotoNotificationMail`, with configurable recipients, mailer, sender and subject prefix;
  - optional `types` / `statuses` filters and queueing (`queue`, `queue_connection`) via the `SendTryotoNotification` job;
  - a separate message for each webhook type (`orderStatus`, `shipmentError`, `newOrders`, `walletTransaction`);
  - `TryotoMessage` for sending your own messages, and `TryotoNotifier::extend()` for custom channels;
  - messages in English (default) or Turkish via `notifications.locale`, with publishable `tryoto::notifications` language files (`--tag=lang`) and English fallback for other locales;
  - a failing channel is reported and doesn't block the others or the webhook response.
- `TryotoWebhookReceived::type()` / `detectType()` and type constants.
- Tests for notifications and localization (168 tests in total).

### Changed

- The `TRYOTO_REFRESH_TOKEN` / `TRYOTO_TEST_REFRESH_TOKEN` config defaults are `null` instead of placeholder strings.
- `SECURITY.md`: only 3.x receives security fixes.

### Fixed

- `verifyWebhookSignature()` now handles `walletTransaction` payloads (signed with `transactionStatus`) and `newOrders` payloads (order id and status nested under `order`).

## [3.0.0] - 2026-10-05

### Added

- Wrappers for every documented OTO API v2 endpoint group, split into traits under `src/app/Services/Concerns`:
  - **Account & transactions:** `healthCheck()`, `accountInfo()`, `buyCredit()`, `requestMobileVerification()`, `verifyMobileNumber()`, `shippingPriceTransactions()`, `creditTransactions()`, `shipmentTransactions()`, `codTransactions()`.
  - **Orders:** `checkOrderAvailability()`, `customerNotifications()`.
  - **Shipping prices & shipments:** `checkOTODeliveryFee()`, `checkDeliveryFee()`, `getDeliveryFee()`, `getDeliveryOptions()`, `createShipment()`, `cancelShipment()`.
  - **Printing & tracking:** `printAwb()`, `printLabel()`, `orderStatus()`, `orderHistory()`, `trackShipment()`.
  - **Returns:** `createReturnShipment()`, `getReturnLink()`, `getReturnDetails()`, `triggerReturnSms()`.
  - **Pickup locations:** `createPickupLocation()`, `updatePickupLocation()`, `getPickupLocationList()`, `pickupLocationWorkingHours()`.
  - **Webhooks:** `listWebhooks()`, `updateWebhook()`, `deleteWebhook()`, `verifyWebhookSignature()`.
  - **Products & stock:** `createProduct()`, `productList()`, `addBox()`, `updateBox()`, `getBox()`, `updateStockQuantity()`, `checkInventoryStock()`, `checkGlobalStock()`, `createInventoryOrder()`, `updatePackingStatus()`, `getPackingOrders()`, `availableStoresForPickup()`, `availableCitiesForPickup()`.
  - **Coverage:** `checkCoverage()`, `availableCities()`, `availableTimeslots()`, `getCities()`, `getDeliveryEstimation()`, `aiEstimatedDeliveryDates()`, `nationalAddressFromShortCode()`.
- Generic `request()` / `call()` methods for endpoints without a dedicated wrapper.
- Automatic token renewal: a `401` response re-authorizes and retries the request once.
- `TryotoException`, thrown when the refresh token exchange fails.
- `TryotoWebhookReceived` event, dispatched for every accepted webhook call.
- `webhook` config section (`url`, `type`, `secret_key`, `verify_signature`, `authorization_key`, `timestamp_format`, `order_prefix`) and a `timeout` option.
- `TryotoService` is registered as a container singleton.
- Pest test suite (116 tests) covering every endpoint wrapper, authentication, webhooks, the controller and the service provider.
- GitHub Actions CI for PHP 8.4/8.5 × Laravel 12/13, at both lowest and stable dependency versions.
- `LICENSE.md`, `CONTRIBUTING.md`, `SECURITY.md`, `.gitattributes` and `.editorconfig`.

### Changed

- **Breaking:** `setWebhook()` returns the decoded response array instead of the raw `Illuminate\Http\Client\Response`.
- **Breaking:** the webhook callback returns a JSON response and dispatches `TryotoWebhookReceived`. Move code that lived in an overridden `listenWebhook()` into an event listener.
- The access token is fetched on the first API call instead of in the constructor, so resolving the service no longer makes an HTTP request.
- The sandbox token is cached under its own key (`<cache_name>_sandbox`), so switching environments never reuses the other environment's token.
- `setWebhook()` accepts overrides and reads its defaults from config.
- The webhook callback route accepts `PUT` as well as `POST`, and checks the configured authorization key and (optionally) the signature.
- The controller resolves `TryotoService` from the container.

### Fixed

- `setWebhook()` was sent without the `Authorization` header, so OTO rejected it. In sandbox mode it also registered a hardcoded placeholder URL.
- `productsParser()` hit undefined index errors for products without `taxAmount`, `serialnumber` or `image` (the bundled sample data triggered it).
- `(double)` casts replaced with `(float)`; the former are deprecated on PHP 8.5.

## [2.0.0] - 2026-06-17

### Added

- `holdOrder()`, `unHoldOrder()` and `updateOrderStatus()` service methods (with matching controller actions) for the documented `/rest/v2/holdOrder`, `/rest/v2/unHoldOrder` and `/rest/v2/updateOrderStatus` endpoints.
- `listOrders()` accepts an optional `$filters` array (`status`, `minDate`, `maxDate`) in addition to pagination.

### Changed

- Require PHP `^8.4`.
- Support Laravel `^12.0|^13.0` (dropped Laravel 11).
- Added property/return types and switched `cacheTime` to `int`.
- The service provider merges config in `register()` and loads routes/publishes assets in `boot()`.
- `listOrders()` uses the official `GET /rest/v2/orders` instead of the undocumented `/rest/v2/getAllOrders`.

### Fixed

- **Config paths:** `TryotoService` read `services.tryoto.sandbox`, `laravel-tryoto.cache_name` and `laravel-tryoto.cache_time`, none of which exist. Sandbox mode never activated and token caching silently failed. It now reads `laravel-tryoto.tryoto.*`.
- **`listOrders()` authorization:** sent the refresh token instead of the Bearer access token, causing 401s.
- **`listOrders()` pagination:** `page`/`perPage` were passed as URI-template placeholders and dropped. They are now sent as query parameters.
- **`cancelOrder()`:** used `GET` with a query parameter; the OTO docs specify `POST /rest/v2/cancelOrder` with `orderId` in the body.
- **Routes never registered:** `setupRoutes()` was never invoked, so the `tryoto.callback` route did not exist and the service constructor threw `RouteNotFoundException` in live mode.

### Removed

- The broken deferred-provider setup (`$defer`/`provides()`) that referenced an unbound `tryoto` service.

## [1.0.1] - 2024-08-04

### Changed

- Updated the default configuration file.

## [1.0.0] - 2024-08-04

### Added

- Initial release: `TryotoService` with token caching, `listOrders()`, `orderDetail()`, `createOrder()`, `updateOrder()`, `cancelOrder()` and `setWebhook()`, a sample controller and the webhook callback route.

[Unreleased]: https://github.com/siberfx/laravel-tryoto/compare/4.0.0...HEAD
[4.0.0]: https://github.com/siberfx/laravel-tryoto/compare/3.1.0...4.0.0
[3.1.0]: https://github.com/siberfx/laravel-tryoto/compare/3.0.0...3.1.0
[3.0.0]: https://github.com/siberfx/laravel-tryoto/compare/2.0.0...3.0.0
[2.0.0]: https://github.com/siberfx/laravel-tryoto/compare/1.0.1...2.0.0
[1.0.1]: https://github.com/siberfx/laravel-tryoto/compare/1.0.0...1.0.1
[1.0.0]: https://github.com/siberfx/laravel-tryoto/releases/tag/1.0.0
