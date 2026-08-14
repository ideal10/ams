<?php

namespace App\Private\Http\Controllers\Treasury\PropertyTax\Concerns;

use App\Private\Models\Treasury\FiscalUnitRange;
use App\Private\Models\Treasury\PropertyTax\EconomicDestination;
use App\Private\Models\Treasury\PropertyType;
use Illuminate\Database\Eloquent\Collection;

trait HasPropertyTaxLookups
{
    /**
     * @return array{propertyTypes: Collection, economicDestinations: Collection, fiscalUnitRanges: Collection}
     */
    protected function propertyTaxLookups(): array
    {
        return [
            'propertyTypes' => PropertyType::orderBy('name')->get(['id', 'name', 'code']),
            'economicDestinations' => EconomicDestination::orderBy('name')->get(['id', 'name']),
            'fiscalUnitRanges' => FiscalUnitRange::orderBy('name')->get(['id', 'name']),
        ];
    }
}
