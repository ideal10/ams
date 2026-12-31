<?php

namespace App\Office\Models\Treasury\PropertyTax;

use App\Models\Concerns\AuditsChanges;
use App\Office\Casts\Treasury\MoneyCast;
use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyTax\Concerns\HasYearAmounts;
use App\Office\Models\Treasury\PropertyTax\Concerns\IsPayableInvoice;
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
 * Property Tax Invoice
 *
 * @property string $id
 * @property int $consecutive The consecutive number of the invoice, shared with `AuthorizedInvoice`'s series
 * @property Money $amount The total amount of the invoice
 * @property array<int> $years Years for which the invoice was generated
 * @property CarbonInterface $due_date Due date for the invoice
 * @property string $barcode_string
 * @property string $barcode_bytes
 * @property Collection $assessments Property tax assessments associated with this invoice
 * @property CarbonInterface|null $annulled_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class Invoice extends Model
{
    use AuditsChanges, HasConsecutive, HasFactory, HasUlids, HasYearAmounts, IsPayableInvoice, SearchesByProperty;

    protected $table = 'property_tax_invoices';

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
