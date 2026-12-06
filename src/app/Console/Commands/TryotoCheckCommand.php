<?php

namespace Siberfx\LaravelTryoto\app\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Sleep;
use Siberfx\LaravelTryoto\app\Exceptions\TryotoException;
use Siberfx\LaravelTryoto\app\Services\TryotoService;
use Siberfx\LaravelTryoto\TryotoServiceProvider;
use Throwable;

/**
 * Verifies the OTO integration end to end: configuration, token exchange, API health and
 * webhook settings. Exits with 1 when a check fails, so it can gate deployments or feed a
 * monitor; warnings don't fail the run.
 */
class TryotoCheckCommand extends Command
{
    public const string OK = 'ok';
    public const string WARN = 'warn';
    public const string FAIL = 'fail';

    protected $signature = 'tryoto:check
        {--fresh : Exchange the refresh token even when a token is cached}
        {--watch : Repeat the checks until stopped}
        {--interval=60 : Seconds between runs with --watch}
        {--max-runs=0 : Stop --watch after this many runs (0 = never)}';

    protected $description = 'Check the OTO configuration, credentials, API health and webhook settings';

    public function handle(): int
    {
        $interval = max(1, (int) $this->option('interval'));
        $maxRuns = max(0, (int) $this->option('max-runs'));
        $run = 0;

        do {
            $run++;

            if ($this->option('watch')) {
                $this->line(sprintf('<comment>[%s] run %d</comment>', now()->toDateTimeString(), $run));
            }

            $exitCode = $this->runChecks();

            if (!$this->option('watch') || ($maxRuns > 0 && $run >= $maxRuns)) {
                return $exitCode;
            }

            Sleep::for($interval)->seconds();
        } while (true);
    }

    /**
     * Run every check once, print the results and return the exit code.
     */
    protected function runChecks(): int
    {
        // a fresh client each run, so --watch notices token and config changes
        app()->forgetInstance(TryotoService::class);

        $results = $this->checks();

        $this->table(['Check', 'Status', 'Details'], array_map(static fn (array $result) => [
            $result[0],
            match ($result[1]) {
                self::OK => '<info>OK</info>',
                self::WARN => '<comment>WARN</comment>',
                default => '<error>FAIL</error>',
            },
            $result[2],
        ], $results));

        $failed = count(array_filter($results, static fn (array $result) => $result[1] === self::FAIL));
        $warnings = count(array_filter($results, static fn (array $result) => $result[1] === self::WARN));

        if ($failed > 0) {
            $this->error("{$failed} check(s) failed, {$warnings} warning(s).");

            return self::FAILURE;
        }

        $warnings > 0
            ? $this->warn("All checks passed with {$warnings} warning(s).")
            : $this->info('All checks passed.');

        return self::SUCCESS;
    }

    /**
     * @return list<array{0: string, 1: string, 2: string}>
     */
    protected function checks(): array
    {
        $errors = TryotoServiceProvider::configErrors();

        if ($errors !== []) {
            return array_merge(
                array_map(static fn (string $error) => ['Configuration', self::FAIL, $error], $errors),
                [['Token exchange', self::FAIL, 'skipped: fix the configuration first']],
                [['API health', self::FAIL, 'skipped: fix the configuration first']],
                $this->webhookChecks(null),
            );
        }

        $config = (array) config('laravel-tryoto.tryoto');
        $environment = !empty($config['sandbox']) ? 'sandbox (' . $config['test']['url'] . ')' : 'live (' . $config['live']['url'] . ')';
        $results = [['Configuration', self::OK, "valid, {$environment}"]];

        $service = app(TryotoService::class);

        try {
            $service->authorize(fresh: (bool) $this->option('fresh'));
            $results[] = ['Token exchange', self::OK, $this->option('fresh') ? 'new access token obtained' : 'access token available'];
        } catch (Throwable $exception) {
            $results[] = ['Token exchange', self::FAIL, $exception->getMessage()];

            return array_merge($results, [['API health', self::FAIL, 'skipped: no access token']], $this->webhookChecks(null));
        }

        try {
            $started = hrtime(true);
            $response = $service->request('GET', '/rest/v2/healthCheck');
            $ms = (int) round((hrtime(true) - $started) / 1e6);

            $results[] = $response->successful()
                ? ['API health', self::OK, "HTTP {$response->status()} in {$ms} ms"]
                : ['API health', self::FAIL, "HTTP {$response->status()}: " . ($response->json('otoErrorMessage') ?? $response->json('message') ?? 'unexpected response')];
        } catch (TryotoException $exception) {
            $results[] = ['API health', self::FAIL, $exception->getMessage()];
        }

        return array_merge($results, $this->webhookChecks($service));
    }

    /**
     * @return list<array{0: string, 1: string, 2: string}>
     */
    protected function webhookChecks(?TryotoService $service): array
    {
        $webhook = (array) config('laravel-tryoto.tryoto.webhook', []);
        $results = [];

        $url = ($webhook['url'] ?? null) ?: (Route::has('tryoto.callback') ? route('tryoto.callback') : null);

        if ($url === null) {
            $results[] = ['Webhook URL', self::FAIL, 'TRYOTO_WEBHOOK_URL is empty and the tryoto.callback route is missing'];
        } elseif (!str_starts_with($url, 'https://')) {
            $results[] = ['Webhook URL', self::WARN, "{$url} is not HTTPS: OTO payloads contain customer data"];
        } else {
            $results[] = ['Webhook URL', self::OK, $url];
        }

        $results[] = trim((string) ($webhook['authorization_key'] ?? '')) === ''
            ? ['Webhook authorization', self::WARN, 'TRYOTO_WEBHOOK_AUTHORIZATION_KEY is empty: the callback accepts calls from anyone']
            : ['Webhook authorization', self::OK, 'Authorization header required'];

        $results[] = match (true) {
            !filter_var($webhook['verify_signature'] ?? false, FILTER_VALIDATE_BOOLEAN) => [
                'Webhook signature',
                self::WARN,
                (app()->isProduction() ? 'verification is off IN PRODUCTION' : 'verification is off')
                    . ': set TRYOTO_WEBHOOK_SECRET and TRYOTO_WEBHOOK_VERIFY_SIGNATURE=true',
            ],
            trim((string) ($webhook['secret_key'] ?? '')) === '' => ['Webhook signature', self::FAIL, 'verification is on but TRYOTO_WEBHOOK_SECRET is empty'],
            default => ['Webhook signature', self::OK, 'HmacSHA256 signatures verified'],
        };

        if ($service !== null && $url !== null) {
            $results[] = $this->registrationCheck($service, $url);
        }

        return $results;
    }

    /**
     * @return array{0: string, 1: string, 2: string}
     */
    protected function registrationCheck(TryotoService $service, string $url): array
    {
        try {
            $response = $service->request('GET', '/rest/v2/webhook');
        } catch (TryotoException $exception) {
            return ['Webhook registration', self::WARN, 'could not list webhooks: ' . $exception->getMessage()];
        }

        if (!$response->successful()) {
            return ['Webhook registration', self::WARN, "could not list webhooks (HTTP {$response->status()})"];
        }

        // the URL may come back with escaped slashes ("https:\/\/...")
        $body = $response->body();
        $registered = str_contains($body, $url) || str_contains($body, str_replace('/', '\/', $url));

        return $registered
            ? ['Webhook registration', self::OK, 'registered with OTO']
            : ['Webhook registration', self::WARN, "{$url} is not registered with OTO: call \$oto->setWebhook()"];
    }
}
