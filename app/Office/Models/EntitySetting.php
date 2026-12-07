<?php

namespace App\Office\Models;

use App\Models\Concerns\AuditsChanges;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Entity Setting
 *
 * The entity's own business data, kept as a single row in its tenant
 * database: the legal name printed on documents (`entity`, which can differ
 * from the display name of the central `entities` row), the department,
 * tax identification, contact details, the debit bank account, the payroll
 * operator and the persuasive invoice layout. Entity staff edit it in Office;
 * Admin only seeds the row when it creates the entity's tenant.
 *
 * @property int $id
 * @property string|null $department
 * @property string|null $entity Legal name printed on documents
 * @property string|null $identification_number
 * @property string|null $identification_type
 * @property string|null $slogan
 * @property string|null $address
 * @property string|null $email
 * @property string|null $website
 * @property string|null $phone_number
 * @property string|null $bank_account
 * @property string|null $payroll_operator The external payroll operator used by this entity (e.g. SOI, Asopagos, Aportes en Línea)
 * @property string|null $persuasive_invoice_template The selected App\Office\Enums\Treasury\PropertyTax\PersuasiveInvoiceTemplate case for the persuasive invoice PDF layout
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class EntitySetting extends Model
{
    use AuditsChanges, HasFactory;

    /**
     * Identity and contact fields that are safe to show citizens in Counter.
     * The bank account, payroll operator and document layout stay in Office.
     *
     * @var list<string>
     */
    public const PUBLIC_ATTRIBUTES = [
        'department',
        'entity',
        'identification_number',
        'identification_type',
        'slogan',
        'address',
        'email',
        'website',
        'phone_number',
    ];

    protected $table = 'entity_settings';

    protected $guarded = [];

    /**
     * The entity's settings row, or an unsaved empty one when the tenant has
     * none yet.
     */
    public static function current(): self
    {
        return static::query()->oldest('id')->first() ?? new static;
    }

    public function auditLogName(): string
    {
        return 'settings';
    }
}
