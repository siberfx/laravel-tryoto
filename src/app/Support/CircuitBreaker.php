<?php

namespace Siberfx\LaravelTryoto\app\Support;

use Illuminate\Support\Facades\Cache;
use Siberfx\LaravelTryoto\app\Exceptions\TryotoException;

/**
 * Cache-backed circuit breaker shared by every PHP process using the same cache store.
 *
 * After `threshold` consecutive failures (connection errors or 5xx responses once retries are
 * exhausted) the circuit opens for `cooldown` seconds and calls fail fast with a
 * TryotoException instead of hammering OTO. When the cooldown ends the next call is let
 * through: a success closes the circuit, another failure opens it again immediately.
 */
class CircuitBreaker
{
    public function __construct(
        private readonly string $name,
        private readonly int $threshold = 5,
        private readonly int $cooldown = 30,
        private readonly bool $enabled = true,
    ) {
    }

    /**
     * @throws TryotoException when the circuit is open
     */
    public function ensureClosed(): void
    {
        $openUntil = $this->openUntil();

        if ($openUntil !== null) {
            throw TryotoException::circuitOpen($openUntil);
        }
    }

    /**
     * Unix time until which calls are blocked, or null when the circuit is closed.
     */
    public function openUntil(): ?int
    {
        if (!$this->enabled) {
            return null;
        }

        $openUntil = (int) Cache::get($this->key('open_until'), 0);

        return $openUntil > time() ? $openUntil : null;
    }

    /**
     * @return bool true when this failure opened the circuit
     */
    public function recordFailure(): bool
    {
        if (!$this->enabled) {
            return false;
        }

        // add() first: some stores (database) can't increment a missing key
        Cache::add($this->key('failures'), 0, 3600);
        $failures = (int) Cache::increment($this->key('failures'));

        if ($failures < max(1, $this->threshold)) {
            return false;
        }

        Cache::put($this->key('open_until'), time() + $this->cooldown, max(1, $this->cooldown));

        return true;
    }

    public function recordSuccess(): void
    {
        if ($this->enabled && Cache::has($this->key('failures'))) {
            Cache::forget($this->key('failures'));
            Cache::forget($this->key('open_until'));
        }
    }

    public function failures(): int
    {
        return (int) Cache::get($this->key('failures'), 0);
    }

    public function threshold(): int
    {
        return $this->threshold;
    }

    public function cooldown(): int
    {
        return $this->cooldown;
    }

    private function key(string $suffix): string
    {
        return "{$this->name}_circuit_{$suffix}";
    }
}
