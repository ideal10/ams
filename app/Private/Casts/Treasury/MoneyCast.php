<?php

namespace App\Private\Casts\Treasury;

use App\Private\Support\Money\MoneyFactory;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Database\Eloquent\SerializesCastableAttributes;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Money\Money;

/**
 * Casts a `decimal(x, 2)` money column to a `Money\Money` instance,
 * preserving the decimal-string storage format on write.
 */
class MoneyCast implements CastsAttributes, SerializesCastableAttributes
{
    /**
     * Whether `serialize()` rounds up to whole currency units, as every value
     * handed to an external service must be.
     */
    private static bool $serializesWholeUnits = false;

    /**
     * Runs the callback with every serialized money attribute rounded up to a
     * whole currency unit (the standard external-service rounding), then
     * restores the previous behavior.
     *
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public static function withWholeUnitSerialization(callable $callback): mixed
    {
        $previous = self::$serializesWholeUnits;
        self::$serializesWholeUnits = true;

        try {
            return $callback();
        } finally {
            self::$serializesWholeUnits = $previous;
        }
    }

    public function get(Model $model, string $key, mixed $value, array $attributes): ?Money
    {
        if ($value === null) {
            return null;
        }

        return MoneyFactory::fromDecimalString((string) $value);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        if ($value instanceof Money) {
            return MoneyFactory::toDecimalString($value);
        }

        if (is_string($value) || is_int($value) || is_float($value)) {
            return MoneyFactory::toDecimalString(MoneyFactory::fromDecimalString((string) $value));
        }

        throw new InvalidArgumentException('The value must be a Money instance, string, int, or float.');
    }

    /**
     * Used specifically for `toArray()`/`toJson()` (API responses, Inertia
     * props) instead of `get()`, so JSON consumers see a plain decimal
     * string rather than `Money::jsonSerialize()`'s raw subunit shape.
     */
    public function serialize(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if (! $value instanceof Money) {
            return $value;
        }

        return self::$serializesWholeUnits
            ? MoneyFactory::toWholeUnitDecimalString($value)
            : MoneyFactory::toDecimalString($value);
    }
}
