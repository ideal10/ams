<?php

namespace App\Office\Models\Treasury\PropertyTax;

use App\Models\Concerns\AuditsChanges;
use App\Office\Models\Treasury\PropertyType;
use App\Traits\InYearRangeScope;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;

/**
 * Property Tax Persuasive Invoice Generation
 *
 * Represents one mass-generation run that creates PersuasiveInvoice documents.
 * Named without "Mass" prefix so that a future MassInvoiceGeneration for regular
 * invoices can coexist without naming conflict.
 *
 * @property string $id
 * @property string|null $name
 * @property int $from_consecutive Starting consecutive number for this generation's invoices
 * @property string $state pending|processing|completed|completed_with_errors|failed
 * @property float|null $minimum_debt
 * @property float|null $maximum_debt
 * @property int|null $from_year
 * @property int|null $to_year
 * @property array|null $property_type_ids
 * @property string|null $folder Storage-relative folder (local disk) containing all generated files for this run
 * @property int $total_count
 * @property int $processed_count
 * @property string|null $documents_state null until the user starts PDF generation, then pending|processing|completed|completed_with_errors|failed
 * @property int $documents_processed_count
 * @property array|null $log_entries
 * @property string|null $exception
 * @property string|null $documents_exception
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class PersuasiveInvoiceGeneration extends Model
{
    use AuditsChanges, HasFactory, HasUlids, InYearRangeScope, SoftDeletes;

    protected $table = 'property_tax_persuasive_invoice_generations';

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $this->applies_from_year_column = 'from_year';
        $this->applies_to_year_column = 'to_year';
    }

    protected $fillable = [
        'name',
        'from_consecutive',
        'state',
        'minimum_debt',
        'maximum_debt',
        'from_year',
        'to_year',
        'property_type_ids',
        'folder',
        'total_count',
        'processed_count',
        'documents_state',
        'documents_processed_count',
        'log_entries',
        'exception',
        'documents_exception',
    ];

    protected function casts(): array
    {
        return [
            'property_type_ids' => 'array',
            'log_entries' => 'array',
            'from_consecutive' => 'integer',
        ];
    }

    /**
     * Whether the generation finished and its PDFs can be started now.
     */
    public function canGenerateDocuments(): bool
    {
        return in_array($this->state, ['completed', 'completed_with_errors'], true)
            && ! in_array($this->documents_state, ['pending', 'processing'], true)
            && $this->persuasiveInvoices()->notAnnulled()->exists();
    }

    public function persuasiveInvoices(): HasMany
    {
        return $this->hasMany(PersuasiveInvoice::class, 'persuasive_invoice_generation_id');
    }

    public function propertyTypes(): Collection
    {
        return collect($this->property_type_ids)
            ->map(fn ($id) => PropertyType::find($id))
            ->filter();
    }

    protected function auditIgnoredOnlyChanges(): array
    {
        return ['state', 'total_count', 'processed_count', 'documents_state', 'documents_processed_count'];
    }
}
