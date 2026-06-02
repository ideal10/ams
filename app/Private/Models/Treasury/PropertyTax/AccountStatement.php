<?php

namespace App\Private\Models\Treasury\PropertyTax;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Property Tax Account Statement
 *
 * @property string $id
 * @property array<int> $years Years for which the statement was generated.
 * @property \Illuminate\Support\Carbon $valid_before Valid before date for the statement.
 * @property string $ip The IP address from which the statement was generated.
 * @property \Illuminate\Support\Collection<\App\Private\Models\Treasury\PropertyTax\Assessment> $assessments Property tax assessments associated with this statement.
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class AccountStatement extends Model
{
    use HasUlids, HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return ['years' => 'array', 'valid_before' => 'datetime'];
    }

    public function assessments(): MorphMany
    {
        return $this->morphMany(Assessment::class, 'assessable');
    }
}
