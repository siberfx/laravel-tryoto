<?php

namespace Siberfx\LaravelTryoto\Tests\Fixtures;

use Illuminate\Contracts\Cache\Store;

/**
 * A minimal in-memory cache store that does not implement LockProvider.
 */
class StoreWithoutLocks implements Store
{
    /** @var array<string, mixed> */
    private array $items = [];

    public function get($key)
    {
        return $this->items[$key] ?? null;
    }

    public function many(array $keys)
    {
        return array_map(fn ($key) => $this->get($key), array_combine($keys, $keys));
    }

    public function put($key, $value, $seconds)
    {
        $this->items[$key] = $value;

        return true;
    }

    public function putMany(array $values, $seconds)
    {
        foreach ($values as $key => $value) {
            $this->put($key, $value, $seconds);
        }

        return true;
    }

    public function increment($key, $value = 1)
    {
        return $this->items[$key] = ($this->items[$key] ?? 0) + $value;
    }

    public function decrement($key, $value = 1)
    {
        return $this->increment($key, -$value);
    }

    public function forever($key, $value)
    {
        return $this->put($key, $value, 0);
    }

    public function touch($key, $seconds)
    {
        return isset($this->items[$key]);
    }

    public function forget($key)
    {
        unset($this->items[$key]);

        return true;
    }

    public function flush()
    {
        $this->items = [];

        return true;
    }

    public function getPrefix()
    {
        return '';
    }
}
