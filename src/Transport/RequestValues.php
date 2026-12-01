<?php

declare(strict_types=1);

namespace Sloyka\Http\Transport;

/*
 * A single source of request data with typed conversion and defaults.
 */
class RequestValues
{
    /**
     * @param array<array-key, mixed>|\Closure(): array<array-key, mixed> $values
     */
    public function __construct(private array|\Closure $values)
    {
    }

    /**
     * @return array<array-key, mixed>
     */
    public function all(): array
    {
        if ($this->values instanceof \Closure) {
            $this->values = ($this->values)();
        }

        return $this->values;
    }

    public function input(?string $key = null, mixed $default = null): mixed
    {
        $values = $this->all();

        return $key === null ? $values : (array_key_exists($key, $values) ? $values[$key] : $default);
    }

    public function string(string $key, string $default = ''): string
    {
        $value = $this->input($key);

        return is_scalar($value) ? (string) $value : $default;
    }

    public function str(string $key, string $default = ''): string
    {
        return $this->string($key, $default);
    }

    public function int(string $key, int $default = 0): int
    {
        return self::toInteger($this->input($key)) ?? $default;
    }

    public function integer(string $key, int $default = 0): int
    {
        return $this->int($key, $default);
    }

    public function float(string $key, float $default = 0.0): float
    {
        $value = $this->input($key);
        if (!is_int($value) && !is_float($value) && !(is_string($value) && is_numeric($value))) {
            return $default;
        }
        $number = (float) $value;

        return is_finite($number) ? $number : $default;
    }

    public function boolean(string $key, bool $default = false): bool
    {
        return match ($this->input($key, $default)) {
            true, 1, '1', 'true', 'on', 'yes' => true,
            false, 0, '0', 'false', 'off', 'no' => false,
            default => $default,
        };
    }

    public function bool(string $key, bool $default = false): bool
    {
        return $this->boolean($key, $default);
    }

    /**
     * @param array<array-key, mixed> $default
     *
     * @return array<array-key, mixed>
     */
    public function array(string $key, array $default = []): array
    {
        $value = $this->input($key, $default);

        return is_array($value) ? $value : $default;
    }

    /**
     * @template T of \BackedEnum
     *
     * @param class-string<T> $enum
     *
     * @return T|null
     */
    public function enum(string $key, string $enum): ?\BackedEnum
    {
        $raw = $this->input($key);
        $type = new \ReflectionEnum($enum)->getBackingType();
        $value = $type?->getName() === 'int' ? self::toInteger($raw, allowFraction: false) : (is_string($raw) ? $raw : null);

        return $value === null ? null : $enum::tryFrom($value);
    }

    private static function toInteger(mixed $value, bool $allowFraction = true): ?int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value)) {
            $value = trim($value);
            if (preg_match('/^([+-]?)([0-9]+)$/D', $value, $parts) === 1) {
                $digits = ltrim($parts[2], '0');
                $number = filter_var($parts[1] . ($digits === '' ? '0' : $digits), FILTER_VALIDATE_INT);

                return is_int($number) ? $number : null;
            }
            if (!$allowFraction || !is_numeric($value)) {
                return null;
            }
            $value = (float) $value;
        }

        return $allowFraction && is_float($value) && $value >= (float) PHP_INT_MIN && $value < (float) PHP_INT_MAX
            ? (int) $value
            : null;
    }
}
