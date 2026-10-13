<?php

namespace App\Private\Models\Treasury;

use App\Contracts\HasPiiFields;
use App\Enums\IdType;
use App\Enums\PiiMaskType;
use App\Models\Concerns\AuditsChanges;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Property Owner
 *
 * @property string $id
 * @property int $fiscal_year
 * @property string $name
 * @property string|null $identification_type
 * @property string $identification_number
 * @property string $order
 * @property bool $is_main Indicates if this owner is the main owner of the property.
 * @property Property $property The property associated with this owner.
 * @property int $property_id The ID of the property associated with this owner.
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class PropertyOwner extends Model implements HasPiiFields
{
    use AuditsChanges, HasFactory, HasUlids, SoftDeletes;

    public function piiFields(): array
    {
        return [
            'name' => PiiMaskType::PARTIAL_START,
            'identification_number' => PiiMaskType::PARTIAL_END,
        ];
    }

    protected $fillable = [
        'fiscal_year',
        'name',
        'identification_type',
        'identification_number',
        'order',
        'is_main',
    ];

    protected function casts(): array
    {
        return [
            'identification_type' => IdType::class,
            'is_main' => 'boolean',
        ];
    }

    #[Scope]
    protected function inYear(Builder $query, int $year): void
    {
        $query->where('fiscal_year', $year);
    }

    /**
     * @param  array<int>  $years
     */
    #[Scope]
    protected function years(Builder $query, array $years): void
    {
        $query->whereIn('fiscal_year', $years);
    }

    #[Scope]
    protected function main(Builder $query): void
    {
        $query->orderByDesc('is_main');
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }
}
