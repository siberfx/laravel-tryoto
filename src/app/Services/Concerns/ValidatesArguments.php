<?php

namespace Siberfx\LaravelTryoto\app\Services\Concerns;

use InvalidArgumentException;

/**
 * Argument checks for the endpoint wrappers. They run before any request is sent, so a missing
 * order id or body field fails fast with a clear message instead of a cryptic OTO error.
 */
trait ValidatesArguments
{
    /**
     * Require a non-empty string or number such as an order id, phone or sku.
     *
     * @throws InvalidArgumentException
     */
    protected static function requireValue(mixed $value, string $name, string $method): void
    {
        if (is_string($value)) {
            $value = trim($value);
        }

        if ($value === null || $value === '') {
            throw new InvalidArgumentException("{$method}(): {$name} must not be empty.");
        }

        if (!is_string($value) && !is_int($value) && !is_float($value)) {
            throw new InvalidArgumentException("{$method}(): {$name} must be a string or a number.");
        }
    }


    /**
     * Require a non-empty list whose values are all non-empty scalars (order ids, skus, ...).
     *
     * @param  mixed  $values  an array, or a comma separated string
     *
     * @throws InvalidArgumentException
     */
    protected static function requireList(mixed $values, string $name, string $method): void
    {
        if (is_string($values) || is_int($values)) {
            $values = array_filter(array_map('trim', explode(',', (string) $values)), static fn (string $value) => $value !== '');
        }

        if (!is_array($values) || $values === []) {
            throw new InvalidArgumentException("{$method}(): {$name} must contain at least one value.");
        }

        foreach ($values as $value) {
            self::requireValue($value, $name, $method);
        }
    }


    /**
     * Require keys to be present in a request body with a non-empty value (0 and false are accepted).
     *
     * @param  array<string, mixed>  $body
     * @param  list<string>  $keys
     *
     * @throws InvalidArgumentException
     */
    protected static function requireKeys(array $body, array $keys, string $method): void
    {
        $missing = array_values(array_filter($keys, static function (string $key) use ($body): bool {
            $value = $body[$key] ?? null;

            return $value === null || (is_string($value) && trim($value) === '') || $value === [];
        }));

        if ($missing !== []) {
            throw new InvalidArgumentException("{$method}(): missing required field(s): " . implode(', ', $missing) . '.');
        }
    }


    /**
     * Require a non-empty array (a request body or a list of items).
     *
     * @param  array<array-key, mixed>  $values
     *
     * @throws InvalidArgumentException
     */
    protected static function requireFilled(array $values, string $name, string $method): void
    {
        if ($values === []) {
            throw new InvalidArgumentException("{$method}(): {$name} must not be empty.");
        }
    }


    /**
     * Require at least one of the given keys to be present with a non-empty value.
     *
     * @param  array<string, mixed>  $body
     * @param  list<string>  $keys
     *
     * @throws InvalidArgumentException
     */
    protected static function requireAnyKey(array $body, array $keys, string $method): void
    {
        foreach ($keys as $key) {
            $value = $body[$key] ?? null;

            if ($value !== null && $value !== '' && $value !== []) {
                return;
            }
        }

        throw new InvalidArgumentException("{$method}(): one of " . implode(', ', $keys) . ' is required.');
    }


    /**
     * @throws InvalidArgumentException
     */
    protected static function requirePositive(mixed $value, string $name, string $method): void
    {
        if (!is_numeric($value) || $value <= 0) {
            throw new InvalidArgumentException("{$method}(): {$name} must be a number greater than 0.");
        }
    }
}
