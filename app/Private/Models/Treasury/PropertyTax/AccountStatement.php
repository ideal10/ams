<?php

namespace App\Private\Models\Treasury\PropertyTax;

use App\Private\Casts\Treasury\MoneyCast;
use App\Private\Models\Treasury\Property;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Property Tax Account Statement
 *
 * @property string $id
 * @property int $consecutive The consecutive number of the account statement
 * @property array<int> $years Years for which the statement was generated
 * @property CarbonInterface $valid_before Valid before date for the statement
 * @property string $ip The IP address from which the statement was generated
 * @property Collection $assessments Property tax assessments associated with this statement
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class AccountStatement extends Model
{
    use HasFactory, HasUlids, SoftDeletes;

    protected $table = 'property_tax_account_statements';

    protected $guarded = ['ip'];

    protected function casts(): array
    {
        return [
            'years' => 'array',
            'valid_before' => 'datetime',
            'administrative_charge' => MoneyCast::class,
        ];
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function massGeneration(): BelongsTo
    {
        return $this->belongsTo(MassAccountStatementGeneration::class, 'mass_account_statement_generation_id');
    }

    public function assessments(): MorphToMany
    {
        return $this->morphToMany(
            Assessment::class,
            'document',
            'property_tax_assessments_documents',
        );
    }

    public function authorizedInvoices(): HasMany
    {
        return $this->hasMany(AuthorizedInvoice::class);
    }

    public function agreements(): HasMany
    {
        return $this->hasMany(Agreement::class);
    }
}
