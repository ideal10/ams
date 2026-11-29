<?php

namespace App\Private\Models\Treasury\PropertyTax;

use App\Models\Concerns\AuditsChanges;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Property Tax Document Settings
 *
 * The tenant's property tax document settings, kept as a single row: the
 * treasurer (name and title) who signs persuasive invoices and legal notifications, the
 * clearance certificate signer, the statute articles those documents cite,
 * and the bank barcode prefix (`codini`) and entity code (`codigo`) printed
 * on invoices. Every column is optional: documents leave out what is not set,
 * and invoices carry no barcode until both barcode values are.
 *
 * @property int $id
 * @property string|null $treasurer_name
 * @property string|null $treasurer_title
 * @property string|null $clearance_signer_name
 * @property string|null $clearance_signer_title
 * @property string|null $property_tax_article
 * @property string|null $notification_article
 * @property string|null $barcode_prefix
 * @property string|null $barcode_code
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class DocumentSetting extends Model
{
    use AuditsChanges, HasFactory;

    protected $table = 'property_tax_document_settings';

    protected $guarded = [];

    /**
     * The tenant's settings row, or an unsaved empty one when the tenant has
     * none yet.
     */
    public static function current(): self
    {
        return static::query()->oldest('id')->first() ?? new static;
    }

    /**
     * Whether invoices can carry a barcode.
     */
    public function hasBarcode(): bool
    {
        return filled($this->barcode_prefix) && filled($this->barcode_code);
    }
}
