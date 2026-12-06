<?php

return [

    'tryoto' => [
        'cache_name' => 'oto_api_token',
        'cache_time' => 58, // time in minutes, OTO access tokens are valid for 1 hour
        'cache_encrypt' => env('TRYOTO_CACHE_ENCRYPT', true), // encrypt the cached access token with APP_KEY
        'timeout' => env('TRYOTO_TIMEOUT', 30), // HTTP timeout in seconds
        'timeouts' => [ // per endpoint timeouts in seconds, keyed by path prefix (the longest match wins)
            '/rest/v2/healthCheck' => 10,
            '/rest/v2/print' => 60, // print/{orderId} and printLabel can render documents
        ],
        'sandbox' => env('TRYOTO_SANDBOX', false),

        // false (default): OTO error bodies are returned as arrays, check ['success'] yourself.
        // true: call() and the wrapper methods throw TryotoApiException on a non-2xx status, a
        // body that is not JSON, or "success": false. Recommended for new projects.
        'throw_on_error' => env('TRYOTO_THROW_ON_ERROR', false),

        // Connection errors and 5xx responses are retried with exponential backoff and jitter.
        // POSTs are only retried when the path is listed in safe_post_paths (read-only endpoints)
        // or when the connection was never established, so createOrder & co. are never duplicated.
        'retry' => [
            'attempts' => env('TRYOTO_RETRY_ATTEMPTS', 3), // total tries per request, 1 disables retries
            'base_delay' => 200, // milliseconds, doubled on every attempt
            'max_delay' => 5000, // milliseconds, upper bound for any single wait
            'safe_post_paths' => [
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
            ],
        ],

        // Log OTO API traffic. Failed attempts (connection errors, 5xx) and incidents (retries,
        // rate limits, circuit breaker trips) are logged as warnings while log_errors is on.
        'logging' => [
            'channel' => env('TRYOTO_LOG_CHANNEL'), // null = the default log channel
            'level' => env('TRYOTO_LOG_LEVEL', 'debug'), // level for successful requests
            'log_requests' => env('TRYOTO_LOG_REQUESTS', false), // method, path, status, duration, attempt, correlation id
            'log_payloads' => env('TRYOTO_LOG_PAYLOADS', false), // add query, request and response bodies (masked)
            'log_errors' => env('TRYOTO_LOG_ERRORS', true),
            'mask' => [ // keys whose values are replaced with *** at any depth (case insensitive)
                'authorization', 'refresh_token', 'access_token', 'token', 'secretKey', 'secret_key',
                'authorizationKey', 'authorization_key', 'signature', 'password', 'code',
                'phone', 'mobile', 'email', 'customer', 'address', 'lat', 'lon',
            ],
        ],

        // After `threshold` consecutive failed calls (connection errors or 5xx once retries are
        // exhausted), stop calling OTO for `cooldown` seconds and throw a TryotoException instead.
        'circuit_breaker' => [
            'enabled' => env('TRYOTO_CIRCUIT_BREAKER', true),
            'threshold' => 5,
            'cooldown' => 30, // seconds
        ],
        'test' => [
            'url' => env('TRYOTO_TEST_URL', 'https://staging-api.tryoto.com'),
            'token' => env('TRYOTO_TEST_REFRESH_TOKEN'),
        ],
        'live' => [
            'url' => env('TRYOTO_URL', 'https://api.tryoto.com'),
            'token' => env('TRYOTO_REFRESH_TOKEN'),
        ],

        // Package routes. GET /tryoto/set-webhook registers (or re-points) the OTO webhook, so it must
        // never be reachable by the public: by default it needs an authenticated user who passes the
        // "manage-tryoto-webhooks" gate (define it in your app, e.g. in AppServiceProvider::boot()).
        'routes' => [
            'set_webhook' => [
                'enabled' => env('TRYOTO_SET_WEBHOOK_ROUTE', true), // false removes the route entirely
                'middleware' => ['web', 'auth', 'can:manage-tryoto-webhooks'],
            ],
            'callback' => [
                'middleware' => [], // e.g. ['throttle:120,1']; do not add "web" (CSRF would reject OTO)
            ],
        ],

        // used by setWebhook()/updateWebhook() and to validate incoming webhook calls
        'webhook' => [
            'url' => env('TRYOTO_WEBHOOK_URL'), // defaults to the package's tryoto.callback route
            'type' => env('TRYOTO_WEBHOOK_TYPE', 'orderStatus'), // orderStatus, shipmentError, newOrders, walletTransaction
            'secret_key' => env('TRYOTO_WEBHOOK_SECRET'), // payload signature key (HmacSHA256)
            'verify_signature' => env('TRYOTO_WEBHOOK_VERIFY_SIGNATURE', false), // reject calls whose signature does not match secret_key
            'authorization_key' => env('TRYOTO_WEBHOOK_AUTHORIZATION_KEY'), // expected in the Authorization header
            'timestamp_format' => 'yyyy-MM-dd HH:mm:ss',
            'order_prefix' => '',
            'idempotency_ttl' => env('TRYOTO_WEBHOOK_IDEMPOTENCY_TTL', 1440), // minutes to remember processed payloads, 0 disables
        ],

        // Forward incoming webhook events to chat channels. Every channel is off while its
        // credentials are null, so nothing is sent unless you opt in.
        'notifications' => [
            'locale' => env('TRYOTO_NOTIFICATIONS_LOCALE', 'en'), // message language: en (default) or tr
            'types' => null, // null = all webhook types, or e.g. ['orderStatus', 'shipmentError']
            'statuses' => null, // null = all order statuses, or e.g. ['delivered', 'returned'] (orderStatus only)
            'queue' => env('TRYOTO_NOTIFICATIONS_QUEUE'), // null = send immediately, or a queue name
            'queue_connection' => env('TRYOTO_NOTIFICATIONS_QUEUE_CONNECTION'), // null = default connection

            'slack' => [
                'webhook_url' => env('TRYOTO_SLACK_WEBHOOK_URL'), // Slack incoming webhook URL
                'channel' => env('TRYOTO_SLACK_CHANNEL'), // optional channel override (legacy webhooks only)
                'username' => env('TRYOTO_SLACK_USERNAME'), // optional bot name override (legacy webhooks only)
            ],

            'telegram' => [
                'bot_token' => env('TRYOTO_TELEGRAM_BOT_TOKEN'), // token from @BotFather
                'chat_id' => env('TRYOTO_TELEGRAM_CHAT_ID'), // user, group or channel id
                'thread_id' => env('TRYOTO_TELEGRAM_THREAD_ID'), // optional forum topic id
                'api_url' => env('TRYOTO_TELEGRAM_API_URL', 'https://api.telegram.org'),
            ],

            'mail' => [
                'to' => env('TRYOTO_MAIL_TO'), // comma separated recipients, e.g. "ops@shop.test,owner@shop.test"
                'mailer' => env('TRYOTO_MAIL_MAILER'), // null = the default mailer
                'from_address' => env('TRYOTO_MAIL_FROM_ADDRESS'), // null = mail.from.address
                'from_name' => env('TRYOTO_MAIL_FROM_NAME'), // null = mail.from.name
                'subject_prefix' => env('TRYOTO_MAIL_SUBJECT_PREFIX', '[OTO]'),
            ],
        ],
    ],

];
