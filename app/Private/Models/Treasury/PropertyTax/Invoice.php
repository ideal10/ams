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
 * Property Tax Invoice
 *
 * @property string $id
 * @property int $consecutive The consecutive number of the invoice
 * @property int $amount The total amount of the invoice
 * @property array<int> $years Years for which the invoice was generated
 * @property CarbonInterface $due_date Due date for the invoice
 * @property string $barcode_string
 * @property string $barcode_bytes
 * @property Collection $assessments Property tax assessments associated with this invoice
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class Invoice extends Model
{
    use HasFactory, HasUlids, SoftDeletes;

    protected $table = 'property_tax_invoices';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'years' => 'array',
            'due_date' => 'datetime',
            'paid_at' => 'datetime',
            'administrative_charge' => 'decimal:2',
        ];
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function massGeneration(): BelongsTo
    {
        return $this->belongsTo(PersuasiveInvoiceGeneration::class, 'mass_invoice_generation_id');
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
