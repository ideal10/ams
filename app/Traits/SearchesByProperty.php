<?php

namespace App\Traits;

use App\Private\Models\Treasury\Property;
use Illuminate\Database\Eloquent\Builder;

/**
 * One free-text search over a property and the people and records around it.
 *
 * On Property itself it matches the id, registration number, cadastral code, record address and
 * (optionally) owner name / identification number. On a document with a `property` relation and a
 * `consecutive` it matches the consecutive, or the same property rules through that relation.
 * The whole search is grouped, so chaining it with other constraints never leaks through an `orWhere`.
 *
 * Citizen-facing searches pass `$includeOwners = false` so they cannot be used to look people up.
 */
trait SearchesByProperty
{
    public function scopeSearch(Builder $query, ?string $term, bool $includeOwners = true): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        return $query->where(function (Builder $query) use ($term, $includeOwners) {
            if ($this instanceof Property) {
                $this->matchProperty($query, $term, $includeOwners);

                return;
            }

            $query->where('consecutive', 'like', "%{$term}%")
                ->orWhereHas('property', fn (Builder $property) => $property
                    ->withTrashed()
                    ->search($term, $includeOwners));
        });
    }

    protected function matchProperty(Builder $query, string $term, bool $includeOwners): void
    {
        $query->where('id', $term)
            ->orWhere('registration_number', 'like', "%{$term}%")
            ->orWhere('cadastral_code', 'like', "%{$term}%")
            ->orWhereHas('records', fn (Builder $records) => $records->where('address', 'like', "%{$term}%"));

        if ($includeOwners) {
            $query->orWhereHas('owners', fn (Builder $owners) => $owners
                ->where('identification_number', 'like', "%{$term}%")
                ->orWhere('name', 'like', "%{$term}%"));
        }
    }
}
