<?php

namespace Siberfx\LaravelTryoto\app\Data;

use ArrayAccess;
use ArrayIterator;
use Countable;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Contracts\Support\Jsonable;
use Illuminate\Support\Arr;
use IteratorAggregate;
use JsonSerializable;
use LogicException;
use Traversable;

/**
 * Read-only wrapper around a decoded OTO response.
 *
 * It behaves like the array it wraps ($data['status'], foreach, count, json_encode) and adds
 * dot-notation access ($data->get('deliveryCompany.0.price')) and typed accessors in the
 * subclasses. Unknown fields are kept, so nothing OTO adds later is lost.
 *
 * @implements ArrayAccess<array-key, mixed>
 * @implements Arrayable<array-key, mixed>
 * @implements IteratorAggregate<array-key, mixed>
 */
class Data implements Arrayable, ArrayAccess, Countable, IteratorAggregate, Jsonable, JsonSerializable
{
    /**
     * @param  array<array-key, mixed>  $attributes
     */
    final public function __construct(protected readonly array $attributes = [])
    {
    }

    /**
     * @param  array<array-key, mixed>  $attributes
     */
    public static function from(array $attributes): static
    {
        return new static($attributes);
    }

    /**
     * Read a value with dot notation, e.g. get('customer.city') or get('items.0.sku').
     */
    public function get(string $key, mixed $default = null): mixed
    {
        return data_get($this->attributes, $key, $default);
    }

    public function has(string $key): bool
    {
        return Arr::has($this->attributes, $key);
    }

    /**
     * OTO's "success" flag; responses without one count as successful.
     */
    public function successful(): bool
    {
        return ($this->attributes['success'] ?? true) !== false;
    }

    /**
     * @return array<array-key, mixed>
     */
    public function toArray(): array
    {
        return $this->attributes;
    }

    /**
     * @param  int  $options
     */
    public function toJson($options = 0): string
    {
        return (string) json_encode($this->jsonSerialize(), $options);
    }

    /**
     * @return array<array-key, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->attributes;
    }

    public function count(): int
    {
        return count($this->attributes);
    }

    /**
     * @return Traversable<array-key, mixed>
     */
    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->attributes);
    }

    public function offsetExists(mixed $offset): bool
    {
        return isset($this->attributes[$offset]);
    }

    public function offsetGet(mixed $offset): mixed
    {
        return $this->attributes[$offset] ?? null;
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        throw new LogicException(static::class . ' is read-only.');
    }

    public function offsetUnset(mixed $offset): void
    {
        throw new LogicException(static::class . ' is read-only.');
    }

    public function __get(string $key): mixed
    {
        return $this->attributes[$key] ?? null;
    }

    public function __isset(string $key): bool
    {
        return isset($this->attributes[$key]);
    }

    protected function string(string $key): ?string
    {
        $value = $this->get($key);

        return is_scalar($value) && $value !== '' ? (string) $value : null;
    }
}
