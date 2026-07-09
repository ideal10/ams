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
 * @property float $amount
 * @property float|null $administrative_charge
 * @property array<int> $years
 * @property CarbonInterface $due_date
 * @property string|null $barcode_string
 * @property string|null $barcode_bytes
 * @property string|null $ip
 * @property CarbonInterface|null $paid_at
 * @property float|null $prior_years_amount
 * @property int|null $prior_years_from
 * @property int|null $prior_years_to
 * @property float|null $prior_years_predial
 * @property float|null $prior_years_interest
 * @property float|null $prior_years_sobretasa
 * @property float|null $prior_years_descuento
 * @property Collection $assessments
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class PersuasiveInvoice extends Model
{
    use HasFactory, HasUlids, SoftDeletes;

    protected $table = 'property_tax_persuasive_invoices';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'years' => 'array',
            'due_date' => 'datetime',
            'paid_at' => 'datetime',
            'administrative_charge' => 'decimal:2',
            'prior_years_amount' => 'decimal:2',
            'prior_years_predial' => 'decimal:2',
            'prior_years_interest' => 'decimal:2',
            'prior_years_sobretasa' => 'decimal:2',
            'prior_years_descuento' => 'decimal:2',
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
