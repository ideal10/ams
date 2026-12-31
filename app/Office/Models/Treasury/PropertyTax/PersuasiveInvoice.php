<?php

namespace App\Office\Models\Treasury\PropertyTax;

use App\Models\Concerns\AuditsChanges;
use App\Office\Casts\Treasury\MoneyCast;
use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyTax\Concerns\HasAnnulment;
use App\Office\Models\Treasury\PropertyTax\Concerns\HasYearAmounts;
use App\Traits\HasConsecutive;
use App\Traits\SearchesByProperty;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Money\Money;

/**
 * Property Tax Persuasive Invoice
 *
 * Generated in bulk by GenerateMassPersuasiveInvoices. Separate from regular
 * user-created invoices: own table, own consecutive counter (no overlap check
 * against regular invoices), and a distinct PDF template.
 *
 * @property string $id
 * @property string|null $property_id
 * @property string $persuasive_invoice_generation_id
 * @property int $consecutive
 * @property Money $amount
 * @property Money|null $administrative_charge
 * @property array<int> $years
 * @property CarbonInterface|null $due_date Null on notices imported from v0.1, which never recorded one.
 * @property string|null $barcode_string
 * @property string|null $barcode_bytes
 * @property string|null $ip
 * @property CarbonInterface|null $paid_at
 * @property Money|null $prior_years_amount
 * @property int|null $prior_years_from
 * @property int|null $prior_years_to
 * @property Money|null $prior_years_predial
 * @property Money|null $prior_years_interest
 * @property Money|null $prior_years_sobretasa
 * @property Money|null $prior_years_descuento
 * @property Collection $assessments
 * @property CarbonInterface|null $annulled_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class PersuasiveInvoice extends Model
{
    use AuditsChanges, HasAnnulment, HasConsecutive, HasFactory, HasUlids, HasYearAmounts, SearchesByProperty;

    protected $table = 'property_tax_persuasive_invoices';

    protected $guarded = [];

    /**
     * The raw GS1-128 string holds FNC1 control bytes that are not valid UTF-8,
     * so serializing it breaks JSON responses (Inertia props, API payloads).
     *
     * @var list<string>
     */
    protected $hidden = ['barcode_bytes'];

    protected function casts(): array
    {
        return [
            'years' => 'array',
            'due_date' => 'datetime',
            'paid_at' => 'datetime',
            'amount' => MoneyCast::class,
            'administrative_charge' => MoneyCast::class,
            'prior_years_amount' => MoneyCast::class,
            'prior_years_predial' => MoneyCast::class,
            'prior_years_interest' => MoneyCast::class,
            'prior_years_sobretasa' => MoneyCast::class,
            'prior_years_descuento' => MoneyCast::class,
        ];
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function generation(): BelongsTo
    {
        return $this->belongsTo(PersuasiveInvoiceGeneration::class, 'persuasive_invoice_generation_id');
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
