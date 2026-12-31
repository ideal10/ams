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
 * Property Tax Authorized Invoice
 *
 * An exceptional invoice created by staff by reusing the assessments already
 * listed on an existing `AccountStatement`, outside the normal
 * invoice-generation flow. Own table, but shares its `consecutive` series with
 * `Invoice` (see `HasConsecutive::nextConsecutive()`'s `$siblings` param) so
 * the two never collide on financiero's `idpredial` mirror — references the
 * `AccountStatement` it was authorized from for informational purposes.
 *
 * Only its origin and construction differ from an `Invoice`: everywhere else
 * it behaves as one (Financiero's liquidation mirror, the pending-invoice
 * overlap rule, nightly expiry, payment by `PaymentReceipt`, eCollect or
 * `ElectronicPayment`, and the property invoice listings). `InvoiceSeries`
 * looks up both kinds together.
 *
 * @property string $id
 * @property string|null $property_id
 * @property string|null $account_statement_id
 * @property int $consecutive
 * @property Money $amount
 * @property Money|null $administrative_charge
 * @property array<int> $years
 * @property CarbonInterface $due_date
 * @property string|null $barcode_string
 * @property string|null $barcode_bytes
 * @property string|null $ip
 * @property CarbonInterface|null $paid_at
 * @property Collection $assessments
 * @property CarbonInterface|null $annulled_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class AuthorizedInvoice extends Model
{
    use AuditsChanges, HasConsecutive, HasFactory, HasUlids, HasYearAmounts, IsPayableInvoice, SearchesByProperty;

    protected $table = 'property_tax_authorized_invoices';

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

    public function accountStatement(): BelongsTo
    {
        return $this->belongsTo(AccountStatement::class);
    }

    public function assessments(): MorphToMany
    {
        return $this->morphToMany(
            Assessment::class,
            'document',
            'property_tax_assessments_documents',
        );
    }

    public function auditedAttributes(): array
    {
        return ['annulled_at', 'paid_at'];
    }
}
