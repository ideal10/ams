<?php

namespace App\Office\Models\Treasury\PropertyTax;

use App\Models\Concerns\AuditsChanges;
use App\Office\Casts\Treasury\MoneyCast;
use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyTax\Concerns\HasYearAmounts;
use App\Office\Services\Financiero\PropertyTax\YearAmounts;
use App\Office\Support\Money\MoneyFactory;
use App\Traits\HasConsecutive;
use App\Traits\SearchesByProperty;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Money\Money;

/**
 * Property Tax Account Statement
 *
 * @property string $id
 * @property int $consecutive The consecutive number of the account statement
 * @property array<int> $years Years for which the statement was generated
 * @property CarbonInterface|null $valid_before Valid before date for the statement; null on statements imported from v0.1, which had none
 * @property string $ip The IP address from which the statement was generated
 * @property Collection $assessments Property tax assessments associated with this statement
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class AccountStatement extends Model
{
    use AuditsChanges, HasConsecutive, HasFactory, HasUlids, HasYearAmounts, SearchesByProperty, SoftDeletes;

    protected $table = 'property_tax_account_statements';

    protected $guarded = ['id'];

    protected $appends = ['total'];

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

    protected function total(): Attribute
    {
        return Attribute::make(
            get: function (): string {
                if ($this->year_amounts !== null) {
                    return MoneyFactory::toDecimalString(YearAmounts::total($this->year_amounts));
                }

                // A statement from before it kept its amounts adds up to the same: the exact sum rounded up.
                $assessments = $this->relationLoaded('assessments')
                    ? $this->assessments
                    : $this->assessments()->get();

                $total = $assessments->reduce(
                    fn (Money $carry, Assessment $assessment) => $carry->add($assessment->total),
                    MoneyFactory::zero(),
                );

                if ($this->administrative_charge !== null) {
                    $total = $total->add($this->administrative_charge);
                }

                return MoneyFactory::toDecimalString(MoneyFactory::ceilToMajorUnit($total));
            },
        );
    }
}
