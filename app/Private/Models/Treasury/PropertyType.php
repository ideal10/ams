<?php

namespace App\Private\Models\Treasury;

use App\Models\Concerns\AuditsChanges;
use App\Private\Models\Treasury\PropertyTax\Concept;
use App\Traits\HasActiveState;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Property Type
 *
 * @property int $id
 * @property bool $is_active
 * @property string $name
 * @property string $code
 * @property Collection $concepts
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class PropertyType extends Model
{
    use AuditsChanges, HasActiveState, HasFactory;

    protected $fillable = ['name', 'code'];

    #[Scope]
    protected function ofCode(Builder $query, string $code): void
    {
        $query->where('code', $code);
    }

    public function concepts(): HasMany
    {
        return $this->hasMany(Concept::class);
    }
}
