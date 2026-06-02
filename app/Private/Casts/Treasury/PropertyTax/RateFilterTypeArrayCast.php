<?php

namespace App\Private\Casts\Treasury\PropertyTax;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use App\Private\Enums\Treasury\PropertyTax\RateFilterType;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

class RateFilterTypeArrayCast implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): array
    {
        $decoded = json_decode($value, true);

        if (! is_array($decoded)) {
            return [];
        }

        return array_map(fn ($val) => RateFilterType::from($val), $decoded);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): string
    {
        if (! is_array($value)) {
            throw new InvalidArgumentException("The value must be an array of RateFilterType enums.");
        }

        return json_encode(array_map(
            fn ($enum) => $enum instanceof RateFilterType ? $enum->value : $enum,
            $value
        ));
    }
}
