<?php

namespace App\Organization\Casts\Treasury\PropertyTaxSettings;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use App\Organization\Enums\Treasury\PropertyTaxSettings\PropertyTaxRateFilterType;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

class PropertyTaxRateFilterTypeArrayCast implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): array
    {
        $decoded = json_decode($value, true);

        if (! is_array($decoded)) {
            return [];
        }

        return array_map(fn ($val) => PropertyTaxRateFilterType::from($val), $decoded);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): string
    {
        if (! is_array($value)) {
            throw new InvalidArgumentException("The value must be an array of PropertyTaxRateFilterType enums.");
        }

        return json_encode(array_map(
            fn ($enum) => $enum instanceof PropertyTaxRateFilterType ? $enum->value : $enum,
            $value
        ));
    }
}
