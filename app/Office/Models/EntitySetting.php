<?php

namespace App\Office\Models;

use App\Enums\TenantFeature;
use App\Models\Concerns\AuditsChanges;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Entity Setting
 *
 * The entity's own business data, kept as a single row in its tenant
 * database: the legal name printed on documents (`entity`, which can differ
 * from the display name of the central `entities` row), the department,
 * tax identification, contact details, the debit bank account, the payroll
 * operator and the persuasive invoice layout.
 *
 * The same columns still exist on the central `tenants` row, which stays the
 * copy that is read until the tenant turns on `tenant-settings`
 * ({@see current()}). Every write lands in both: saving this row copies the
 * changed columns to the central row, and `Tenant` copies central edits made
 * from Admin back here. That keeps both copies equal, so the flag can be
 * turned on and off at any time. With the flag on, entity staff edit the
 * settings in Office; with it off, Admin edits them on the tenant form.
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

    /**
     * The columns kept in both the tenant's `entity_settings` row and the
     * central `tenants` row.
     *
     * @var list<string>
     */
    public const COLUMNS = [
        'department',
        'entity',
        'identification_number',
        'identification_type',
        'slogan',
        'address',
        'email',
        'website',
        'phone_number',
        'bank_account',
        'payroll_operator',
        'persuasive_invoice_template',
    ];

    protected $table = 'entity_settings';

    protected $guarded = [];

    /**
     * A copy of the central row's columns, which cannot be saved.
     */
    private bool $readFromCentral = false;

    /**
     * The settings to read: the tenant's own row once `tenant-settings` is on,
     * otherwise the central `tenants` row's columns. Write with {@see write()}.
     */
    public static function current(): self
    {
        if (! tenancy()->initialized || TenantFeature::TenantSettings->active()) {
            return static::stored();
        }

        $settings = (new static)->forceFill(Arr::only(tenant()->getAttributes(), self::COLUMNS));
        $settings->readFromCentral = true;

        return $settings;
    }

    /**
     * The tenant's own settings row, or an unsaved empty one when it has none
     * yet, whatever the flag says.
     */
    public static function stored(): self
    {
        return static::query()->oldest('id')->first() ?? new static;
    }

    /**
     * Saves the values to the tenant's row and, through the `saved` hook, to
     * the central `tenants` row.
     *
     * @param  array<string, mixed>  $values
     */
    public static function write(array $values): self
    {
        return tap(static::stored()->fill($values))->save();
    }

    public function auditLogName(): string
    {
        return 'settings';
    }

    protected static function booted(): void
    {
        static::saving(function (self $settings): void {
            if ($settings->readFromCentral) {
                throw new LogicException('Entity settings read from the central row cannot be saved; use EntitySetting::write().');
            }
        });

        static::saved(function (self $settings): void {
            // Still dirty here: the original is only synced after `saved`.
            $changes = Arr::only($settings->getDirty(), self::COLUMNS);

            if ($changes === [] || ! tenancy()->initialized) {
                return;
            }

            DB::connection(config('tenancy.database.central_connection'))
                ->table('tenants')
                ->where('id', tenant()->getTenantKey())
                ->update($changes);

            tenant()->forceFill($changes)->syncOriginalAttributes(array_keys($changes));
        });
    }
}
