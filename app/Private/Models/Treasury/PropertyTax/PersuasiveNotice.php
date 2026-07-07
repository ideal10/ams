<?php

namespace App\Private\Models\Treasury\PropertyTax;

use App\Private\Models\Treasury\Property;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Property Tax Persuasive Collection Notice
 *
 * Formal pre-coercive collection letter (cobro persuasivo) generated for a
 * delinquent property. Replaces v0.1 facturas_persuasivas.
 *
 * @property string $id
 * @property int $consecutive Own consecutive sequence, independent from invoices
 * @property float $amount
 * @property float|null $administrative_charge
 * @property array<int> $years Fiscal years included in the notice
 * @property float|null $prior_years_amount Aggregated outstanding debt of years older than $years (already notified in a previous notice)
 * @property int|null $prior_years_from First fiscal year covered by the prior-years aggregate
 * @property int|null $prior_years_to Last fiscal year covered by the prior-years aggregate
 * @property CarbonInterface $notice_date Official (possibly backdated) notice date
 * @property string|null $ip
 * @property Collection $assessments
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class PersuasiveNotice extends Model
{
    use HasFactory, HasUlids, SoftDeletes;

    protected $table = 'property_tax_persuasive_notices';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'years' => 'array',
            'notice_date' => 'date',
            'administrative_charge' => 'decimal:2',
            'prior_years_amount' => 'decimal:2',
        ];
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function assessments(): MorphToMany
    {
        return $this->morphToMany(
            Assessment::class,
            'document',
            'property_tax_assessments_documents',
        );
    }
}
