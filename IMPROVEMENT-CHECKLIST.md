# 📦 Laravel Tryoto — Improvement Checklist

**Package:** `siberfx/laravel-tryoto`  
**Path:** `X:\Herd\XXX-TOOLS\packages\laravel-tryoto`  
**Framework:** Laravel 12 / 13 · PHP 8.4 / 8.5  
**Generated:** Sun Dec 06 2026  
**Status:** Draft — do not commit or push. Use as a working checklist.

---

## 🎯 Purpose

This checklist captures every improvement needed to make the Laravel Tryoto package **stable, secure, and production-grade**. Each item maps to a specific code, configuration, test, or documentation change. Mark items `[x]` as they are completed and verified.

---

## 📋 How to Use

1. Pick an item from the checklist (start with 🔴 Critical).
2. Read **Location**, **Problem**, **Risk**, and **Remediation**.
3. Apply the change in source, config, tests, or docs.
4. Run `composer test` and add new tests where indicated.
5. Change `[ ]` to `[x]` and add a short verification note.
6. Move to the next item.

---

## 🔴 CRITICAL — Must Be Fixed Before Production

### [ ] TRY-01: Protect the `GET /tryoto/set-webhook` Route

| Field | Detail |
|-------|--------|
| **Location** | `src/routes/tryoto.php:8`<br>`src/app/Http/Controllers/Api/TryOtoController.php:61-64` |
| **Problem** | The `set-webhook` route is exposed with **no middleware** — anyone who can reach it can register, update, or delete webhooks on the OTO account, redirecting webhook callbacks to an attacker-controlled URL. |
| **Risk** | Account takeover via webhook hijacking, shipment redirection, credential exposure through webhook payloads. |
| **Remediation** | 1. Add middleware (e.g. `auth:sanctum` or a custom `can:manage-tryoto-webhooks` gate) to the route group.<br>2. Document that the route **must** be protected or removed in production.<br>3. Add a test asserting the route returns 403/401 without authentication.<br>4. Add a warning comment directly in the routes file. |
| **Status** | `[ ]` Not started |

---

### [ ] TRY-02: Input Validation on All Public Service Methods

| Field | Detail |
|-------|--------|
| **Location** | `src/app/Services/Concerns/*.php` (all 9 traits)<br>`src/app/Services/TryotoService.php` |
| **Problem** | Most public methods accept `mixed`/`array` parameters with no validation. Empty order IDs, missing required fields, or malformed arrays are sent blindly to OTO, producing cryptic API errors. |
| **Risk** | Failed shipments, lost orders, poor developer experience, hard-to-debug production issues. |
| **Remediation** | 1. Add validation at the start of each public method (e.g. `Validator::make()` or simple `assert`/`throw`).<br>2. Require non-empty strings for `orderId`, `shipmentId`, `phone`, `sku`.<br>3. Require arrays for `items`, `parameters`, `filters`.<br>4. Throw `\InvalidArgumentException` with a clear message.<br>5. Add tests verifying validation failures. |
| **Status** | `[ ]` Not started |

---

### [ ] TRY-03: Encrypt Cached Access Tokens

| Field | Detail |
|-------|--------|
| **Location** | `src/app/Services/TryotoService.php:91`<br>`config/laravel-tryoto.php` |
| **Problem** | OTO access tokens are cached in plaintext via `Cache::put()`. Anyone with cache or filesystem access (shared hosting, misconfigured Redis) can read bearer tokens and impersonate the OTO account. |
| **Risk** | Full account compromise — create/cancel orders, read customer data, modify shipments. |
| **Remediation** | 1. Encrypt the token before caching: `Crypt::encryptString($token)`.<br>2. Decrypt on retrieval: `Crypt::decryptString($cached)`.<br>3. Add config `tryoto.cache_encrypt` (default: `true`).<br>4. Add a test verifying encrypted cache round-trip.<br>5. Document that `APP_KEY` must be set (it already must be for Laravel). |
| **Status** | `[ ]` Not started |

---

### [ ] TRY-04: Circuit Breaker for Repeated API Failures

| Field | Detail |
|-------|--------|
| **Location** | `src/app/Services/TryotoService.php:107-130` |
| **Problem** | On 401, the service retries once. On 5xx/timeout/network errors, there is no retry, no circuit breaker, and no fallback. Rapid successive failures can hammer OTO and exhaust rate limits. |
| **Risk** cascading failures, OTO rate-limit blocks, poor user experience during outages. |
| **Remediation** | 1. Add retry with exponential backoff for 5xx and connection errors (2-3 attempts).<br>2. Add a simple circuit breaker: after N consecutive failures, skip API calls for T minutes and throw `TryotoException`.<br>3. Expose config `tryoto.retry_attempts` (default: 3) and `tryoto.circuit_breaker_threshold` (default: 5).<br>4. Log circuit breaker trips via `Log::channel('tryoto')`. |
| **Status** | `[ ]` Not started |

---

## 🟠 HIGH — Fix Within 30 Days

### [ ] TRY-05: Dedicated Logging Channel for Tryoto API Calls

| Field | Detail |
|-------|--------|
| **Location** | `src/app/Services/TryotoService.php`<br>`config/laravel-tryoto.php` |
| **Problem** | No logging of API requests/responses, correlation IDs, or failures. Debugging integration issues requires adding `dd()` or external HTTP logging. |
| **Risk** | Incidents go undetected, no audit trail of shipping operations, hard to troubleshoot failed deliveries. |
| **Remediation** | 1. Add `logging` section to config: `channel` (default: `null` = default Laravel log), `level` (`info`), `log_requests`, `log_responses`.<br>2. Add a `TryotoLogger` helper or use `Log::channel()` in `request()` to log method, path, status, duration, correlation ID.<br>3. Mask sensitive fields (refresh token, customer phone/email) in logs.<br>4. Add correlation ID from `X-Correlation-ID` header or generate one. |
| **Status** | `[ ]` Not started |

---

### [ ] TRY-06: Consistent Error Handling Model

| Field | Detail |
|-------|--------|
| **Location** | `src/app/Services/TryotoService.php:136-139` (`call()`)<br>`README.md` "Error handling" section |
| **Problem** | `call()` returns `null` on JSON decode failure or non-array responses. Non-2xx responses return raw error arrays without exceptions. Callers must manually check `['success'] ?? false`. Inconsistent with `request()` which returns `Response`. |
| **Risk** | Silent failures, null pointer exceptions, missed error conditions. |
| **Remediation** | 1. Add `TryotoApiException` with `status`, `otoErrorCode`, `otoErrorMessage`.<br>2. Option `tryoto.throw_on_error` (default: `false` for backward compat, `true` recommended).<br>3. When `true`, `call()` throws on non-2xx or missing `success => true`.<br>4. Document the error handling model clearly in README. |
| **Status** | `[ ]` Not started |

---

### [ ] TRY-07: Type Safety on Public API Methods

| Field | Detail |
|-------|--------|
| **Location** | `src/app/Services/Concerns/*.php` |
| **Problem** | Many methods lack parameter/return types: `createOrder($body)`, `cancelOrder($orderId)`, `updateOrder($body)`, `holdOrder($orderId, ...)`. |
| **Risk** | Passing wrong types causes runtime API errors, no IDE autocomplete, harder refactoring. |
| **Remediation** | 1. Add parameter types: `string $orderId`, `array $body`, `array $parameters`, `?string $status`.<br>2. Add return types: `array`, `?array`, `Response`.<br>3. Add `@return` and `@param` PHPDoc for complex cases.<br>4. Enable PHPStan at level 5. |
| **Status** | `[ ]` Not started |

---

### [ ] TRY-08: Cache Stampede Protection for Token Exchange

| Field | Detail |
|-------|--------|
| **Location** | `src/app/Services/TryotoService.php:64-94` (`authorize()`) |
| **Problem** | When the token expires, multiple concurrent requests all see a missing cache entry and all call `/rest/v2/refreshToken`. This causes a thundering herd on OTO's auth endpoint. |
| **Risk** | OTO rate-limiting, wasted API calls, slower response times. |
| **Remediation** | 1. Use `Cache::add()` with a short-lived "lock" token, or `Cache::get()` with a callback pattern.<br>2. Only one request refreshes; others wait briefly and retry.<br>3. Add test simulating concurrent token expiry. |
| **Status** | `[ ]` Not started |

---

## 🟡 MEDIUM — Fix Within 90 Days

### [ ] TRY-09: Config Validation on Service Provider Boot

| Field | Detail |
|-------|--------|
| **Location** | `src/TryotoServiceProvider.php:19-28` |
| **Problem** | Missing refresh token, invalid URLs, or misconfigured webhook settings are not detected until the first API call fails. |
| **Risk** | Silent misconfiguration discovered only at runtime in production. |
| **Remediation** | 1. Add `TryotoServiceProvider::validateConfig()` called in `boot()`.<br>2. Check: `tryoto.live.token` or `tryoto.test.token` is set (unless sandbox/live accordingly).<br>3. Check: URLs are valid HTTP(S) URLs.<br>4. Throw `\RuntimeException` with clear message if invalid.<br>5. Add test for missing token. |
| **Status** | `[ ]` Not started |

---

### [ ] TRY-10: Remove Hardcoded Sample Data from Controller

| Field | Detail |
|-------|--------|
| **Location** | `src/app/Http/Controllers/Api/TryOtoController.php:67-160` (`dataSet()`) |
| **Problem** | The controller contains hardcoded sample orders, addresses, products, and dates. This is example code shipped in a library — not suitable for production and confusing to developers. |
| **Risk** | Developers accidentally use sample data in production, orders sent with wrong addresses/amounts. |
| **Remediation** | 1. Move `dataSet()` and `productsParser()` to a separate example class or remove them from the package.<br>2. Keep only thin controller methods that delegate to `TryotoService`.<br>3. Document that the controller is a starting point, to be customized.<br>4. Add README example showing a real controller. |
| **Status** | `[ ]` Not started |

---

### [ ] TRY-11: Rate Limit Respect & Retry-After Handling

| Field | Detail |
|-------|--------|
| **Location** | `src/app/Services/TryotoService.php:107-130` |
| **Problem** | No handling of HTTP 429 (Too Many Requests) or `Retry-After` headers. OTO may rate-limit; the package blindly retries or fails. |
| **Risk** | IP/account rate-limit blocks, failed shipments during high volume. |
| **Remediation** | 1. Detect 429 responses.<br>2. Respect `Retry-After` header before retrying.<br>3. Add exponential backoff jitter.<br>4. Log rate-limit events. |
| **Status** | `[ ]` Not started |

---

### [ ] TRY-12: Webhook Idempotency & Replay Protection

| Field | Detail |
|-------|--------|
| **Location** | `src/app/Http/Controllers/Api/TryOtoController.php:190-217` (`listenWebhook()`) |
| **Problem** | No idempotency key tracking. The same webhook can be processed twice if OTO retries, causing duplicate order status updates or notification spam. |
| **Risk** | Duplicate processing, incorrect order states, double notifications. |
| **Remediation** | 1. Add config `webhook.idempotency_ttl` (default: 24 hours).<br>2. Store processed webhook signatures/orderId+timestamp+status in cache.<br>3. Skip already-processed webhooks silently (return 200).<br>4. Add test for duplicate webhook suppression. |
| **Status** | `[ ]` Not started |

---

### [ ] TRY-13: SDK-Level Timeout Configuration Per Endpoint Group

| Field | Detail |
|-------|--------|
| **Location** | `src/app/Services/TryotoService.php:43-45` |
| **Problem** | Single `timeout` config applies to all endpoints. Label printing or large report exports may need longer; health checks need shorter. |
| **Risk** | Slow endpoints time out, or fast endpoints wait too long on failure. |
| **Remediation** | 1. Add `tryoto.timeouts` config array keyed by endpoint group (default: `30`).<br>2. Allow `request()`/`call()` to accept an optional `$timeout` override.<br>3. Document recommended timeouts per operation type. |
| **Status** | `[ ]` Not started |

---

### [ ] TRY-14: PHPStan & Pint Configuration

| Field | Detail |
|-------|--------|
| **Location** | Repository root |
| **Problem** | No static analysis or code-style configuration. Contributions may introduce type errors or inconsistent style. |
| **Risk** | Harder maintenance, more bugs slipping through CI. |
| **Remediation** | 1. Add `phpstan.neon.dist` (level 5 minimum, path `src`).<br>2. Add `pint.json` (Laravel preset).<br>3. Add `composer lint`, `composer analyse`, `composer check` scripts.<br>4. Add GitHub Action workflow for lint + analyse + test. |
| **Status** | `[ ]` Not started |

---

### [ ] TRY-15: Missing Tests for Edge Cases

| Field | Detail |
|-------|--------|
| **Location** | `tests/` |
| **Problem** | Tests cover happy paths but not: invalid/missing tokens, 5xx errors, 429 rate limiting, cache failure, webhook signature with empty secret, malformed JSON responses, concurrent token refresh. |
| **Risk** | Production crashes in edge cases not caught by CI. |
| **Remediation** | 1. Add test: `call()` returns `null` on invalid JSON.<br>2. Add test: 5xx error with `throw_on_error = true` throws `TryotoApiException`.<br>3. Add test: 429 respects `Retry-After`.<br>4. Add test: config validation throws on missing token.<br>5. Add test: duplicate webhook suppressed.<br>6. Add test: cache stampede (only one refresh call). |
| **Status** | `[ ]` Not started |

---

### [ ] TRY-16: Response DTOs Instead of Raw Arrays

| Field | Detail |
|-------|--------|
| **Location** | `src/app/Services/Concerns/*.php` |
| **Problem** | All methods return raw `array|null` from `call()`. Callers must know the exact OTO response shape. No type safety, no IDE autocomplete, easy to access wrong keys. |
| **Risk** | Runtime key errors, fragile code when API changes. |
| **Remediation** | 1. Create DTO classes for common responses: `Order`, `Shipment`, `TrackingResult`, `DeliveryFee`, `WebhookPayload`.<br>2. Add `callDto()` method that maps JSON to DTO.<br>3. Keep `call()` for backward compatibility.<br>4. Document DTO migration path. |
| **Status** | `[ ]` Not started |

---

### [ ] TRY-17: Health Check Command

| Field | Detail |
|-------|--------|
| **Location** | None (no artisan commands) |
| **Problem** | Operators cannot verify the package is configured correctly (token valid, OTO reachable, webhook URL set) without writing custom code. |
| **Risk** | Misconfigurations discovered only after a shipping failure. |
| **Remediation** | 1. Add `php artisan tryoto:check` command.<br>2. Checks: config valid, token exchange succeeds, healthCheck endpoint responds, webhook config present.<br>3. Exit code 1 on failure for CI/CD integration.<br>4. Add `--watch` mode for continuous monitoring. |
| **Status** | `[ ]` Not started |

---

### [ ] TRY-18: OpenAPI / SDK Generation Support

| Field | Detail |
|-------|--------|
| **Location** | `README.md` |
| **Problem** | No machine-readable API description. Developers cannot generate client code or validate requests against a schema. |
| **Risk** | Manual integration errors, no contract testing. |
| **Remediation** | 1. Add OpenAPI 3.0 spec for wrapped endpoints (or reference OTO's public spec).<br>2. Add PHPUnit test asserting wrapper method → endpoint path mapping matches the spec.<br>3. Document how to use the spec for contract testing. |
| **Status** | `[ ]` Not started |

---

### [ ] TRY-19: Secure Defaults for Webhook Verification

| Field | Detail |
|-------|--------|
| **Location** | `config/laravel-tryoto.php:24`<br>`README.md` "Hardening tips" |
| **Problem** | `verify_signature` defaults to `false`. Webhooks are accepted without signature validation unless the operator explicitly enables it. |
| **Risk** | Attackers can send fake webhook callbacks, marking orders as delivered/shipped. |
| **Remediation** | 1. Change `verify_signature` default to `true` (breaking, but safer).<br>2. Or: log a warning when `false` in production (`APP_ENV=production`).<br>3. Add `tryoto:check` validation that warns if signature verification is off.<br>4. Update README hardening tips to be more prominent. |
| **Status** | `[ ]` Not started |

---

### [ ] TRY-20: Documentation of Production Deployment Checklist

| Field | Detail |
|-------|--------|
| **Location** | `README.md` |
| **Problem** | No dedicated production deployment section covering credential rotation, webhook security, rate limits, monitoring, and backup. |
| **Risk** | Operators miss critical security steps. |
| **Remediation** | 1. Add "Production Checklist" section to README.<br>2. Include: rotate refresh tokens periodically, enable signature verification, protect set-webhook route, configure logging channel, monitor 401/429 rates, set up queue workers for notifications.<br>3. Add link to SECURITY.md. |
| **Status** | `[ ]` Not started |

---

## ✅ Already Implemented (No Action Required)

| Control | Location | Notes |
|---------|----------|-------|
| Token caching with separate sandbox key | `src/app/Services/TryotoService.php:53` | `_sandbox` suffix prevents cross-env reuse |
| 401 auto-refresh + single retry | `src/app/Services/TryotoService.php:124-127` | Expired tokens handled transparently |
| Webhook signature verification | `src/app/Services/Concerns/ManagesWebhooks.php:64-81` | HmacSHA256 with `hash_equals` |
| Webhook authorization key | `src/app/Http/Controllers/Api/TryOtoController.php:195-202` | Constant-time comparison |
| Singleton service binding | `src/TryotoServiceProvider.php:26` | Shared instance, no duplicate token exchanges |
| `try/catch` on notification channels | `src/app/Notifications/TryotoNotifier.php:68-73` | One channel failure doesn't block others |
| Queued notifications | `src/app/Jobs/SendTryotoNotification.php` | Offloads slow channels from webhook request |
| Pest test suite | `tests/` | PHP 8.4/8.5 × Laravel 12/13 CI matrix |
| ArchTest (no dd/dump, traits, exceptions) | `tests/ArchTest.php` | Basic architectural guardrails |

---

## 📊 Security Control Mapping (NIS2 / NIC2 Reference)

| NIS2 Article | Requirement | Related Checklist Items | Status |
|-------------|-------------|------------------------|--------|
| A.5.18 | Access rights | TRY-01, TRY-19 | 🔴 |
| A.5.24 | Incident management | TRY-05, TRY-07 | 🟠 |
| A.5.33 | Protection of records | TRY-12 | 🟡 |
| A.8.2 | Privileged access | TRY-01 | 🔴 |
| A.8.7 | Malware protection | — | N/A |
| A.8.8 | Technical vuln mgmt | TRY-14 | 🟡 |
| A.8.9 | Configuration mgmt | TRY-09, TRY-19 | 🟠 |
| A.8.13 | Information backup | — | N/A |
| A.8.20 | Network security | TRY-11 | 🟡 |
| A.8.21 | Network services | TRY-01, TRY-02 | 🔴 / 🟠 |
| A.8.23 | Web filtering | TRY-19 | 🟡 |
| A.8.24 | Cryptography | TRY-03 | 🔴 |
| A.8.26 | App security requirements | TRY-02, TRY-04, TRY-06 | 🟠 / 🟡 |
| A.8.28 | Audit logging | TRY-05, TRY-12 | 🟠 / 🟡 |

---

## 📈 Progress Tracker

| Category | Total | Done | Remaining |
|----------|-------|------|-----------|
| 🔴 Critical | 4 | 0 | 4 |
| 🟠 High | 4 | 0 | 4 |
| 🟡 Medium | 12 | 0 | 12 |
| **Total** | **20** | **0** | **20** |

---

## 📝 Sign-Off Table

| Item | Completed By | Date | Verified By | Notes |
|------|--------------|------|-------------|-------|
| TRY-01 | | | | |
| TRY-02 | | | | |
| TRY-03 | | | | |
| TRY-04 | | | | |
| TRY-05 | | | | |
| TRY-06 | | | | |
| TRY-07 | | | | |
| TRY-08 | | | | |
| TRY-09 | | | | |
| TRY-10 | | | | |
| TRY-11 | | | | |
| TRY-12 | | | | |
| TRY-13 | | | | |
| TRY-14 | | | | |
| TRY-15 | | | | |
| TRY-16 | | | | |
| TRY-17 | | | | |
| TRY-18 | | | | |
| TRY-19 | | | | |
| TRY-20 | | | | |

---

## 🚀 Suggested Execution Order

1. **Week 1:** TRY-01, TRY-03, TRY-02 (Critical — route protection, token encryption, input validation)
2. **Week 2:** TRY-04, TRY-05, TRY-08 (High — circuit breaker, logging, cache stampede)
3. **Week 3:** TRY-06, TRY-07, TRY-09 (High — error handling, types, config validation)
4. **Week 4:** TRY-10, TRY-11, TRY-12, TRY-19 (Medium — controller cleanup, rate limits, idempotency, webhook defaults)
5. **Week 5+:** TRY-13 to TRY-20 (Medium/Low — per-endpoint timeouts, PHPStan/Pint, edge tests, DTOs, health check, OpenAPI, docs)

---

**Note:** This file is a working checklist only. Do not commit it to version control unless the project maintainer explicitly requests it. All changes should be applied directly to the source code, configuration, migration, route, and test files listed above.