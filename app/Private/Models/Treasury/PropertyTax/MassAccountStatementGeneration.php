<?php

namespace App\Private\Models\Treasury\PropertyTax;

use App\Models\Concerns\AuditsChanges;
use App\Private\Models\Treasury\PropertyType;
use App\Traits\InYearRangeScope;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;

/**
 * Property Tax Mass Account Statement Generation
 *
 * @property string $id
 * @property string|null $name
 * @property string $state pending|processing|completed|completed_with_errors|failed
 * @property float|null $minimum_debt
 * @property float|null $maximum_debt
 * @property int|null $from_year
 * @property int|null $to_year
 * @property array|null $property_type_ids
 * @property string|null $path
 * @property int $total_count
 * @property int $processed_count
 * @property array|null $log_entries
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class MassAccountStatementGeneration extends Model
{
    use AuditsChanges, HasFactory, HasUlids, InYearRangeScope, SoftDeletes;

    protected $table = 'property_tax_mass_account_statement_generations';

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $this->applies_from_year_column = 'from_year';
        $this->applies_to_year_column = 'to_year';
    }

    protected $fillable = [
        'name',
        'state',
        'minimum_debt',
        'maximum_debt',
        'from_year',
        'to_year',
        'property_type_ids',
        'path',
        'total_count',
        'processed_count',
        'log_entries',
    ];

    protected function casts(): array
    {
        return [
            'property_type_ids' => 'array',
            'log_entries' => 'array',
        ];
    }

    public function propertyTypes(): Collection
    {
        return collect($this->property_type_ids)
            ->map(fn ($id) => PropertyType::find($id))
            ->filter();
    }

    protected function auditIgnoredOnlyChanges(): array
    {
        return ['state', 'total_count', 'processed_count'];
    }
}
