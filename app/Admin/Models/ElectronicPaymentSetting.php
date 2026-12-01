<?php

namespace App\Admin\Models;

use App\Models\Concerns\AuditsChanges;
use App\Models\Tenant;
use App\Traits\TrashedAttribute;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Electronic Payment Setting
 *
 * @property int $id
 * @property string|null $tenant_id
 * @property string $type The type of the payment service (e.g., 'ecollect')
 * @property bool $is_active Whether this setting is available for use
 * @property bool $test_mode Indicates if the settings are for test mode
 * @property array $settings
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class ElectronicPaymentSetting extends Model
{
    use AuditsChanges, SoftDeletes, TrashedAttribute;

    /**
     * The service codes eCollect assigns to the ERP Agent requests: they tell
     * the property tax, the ICA, the Financiero agreement installment and the
     * Financiero other collections (`otros recaudos`) documents apart. All but
     * the ICA one are also the `8020` segment of their invoice barcodes. Each
     * can be overridden per setting (`property_tax_service_code`,
     * `ica_service_code`, `agreement_installment_service_code`,
     * `other_collections_service_code`).
     */
    public const DEFAULT_PROPERTY_TAX_SERVICE_CODE = '01';

    public const DEFAULT_ICA_SERVICE_CODE = '02';

    public const DEFAULT_AGREEMENT_INSTALLMENT_SERVICE_CODE = '04';

    public const DEFAULT_OTHER_COLLECTIONS_SERVICE_CODE = '03';

    protected $table = 'electronic_payment_settings';

    protected $fillable = ['tenant_id', 'type', 'is_active', 'settings'];

    public function propertyTaxServiceCode(): string
    {
        return filled($this->property_tax_service_code) ? (string) $this->property_tax_service_code : self::DEFAULT_PROPERTY_TAX_SERVICE_CODE;
    }

    public function icaServiceCode(): string
    {
        return filled($this->ica_service_code) ? (string) $this->ica_service_code : self::DEFAULT_ICA_SERVICE_CODE;
    }

    public function agreementInstallmentServiceCode(): string
    {
        return filled($this->agreement_installment_service_code)
            ? (string) $this->agreement_installment_service_code
            : self::DEFAULT_AGREEMENT_INSTALLMENT_SERVICE_CODE;
    }

    public function otherCollectionsServiceCode(): string
    {
        return filled($this->other_collections_service_code)
            ? (string) $this->other_collections_service_code
            : self::DEFAULT_OTHER_COLLECTIONS_SERVICE_CODE;
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    protected function casts(): array
    {
        return [
            'settings' => 'array',
            'is_active' => 'boolean',
            'deleted_at' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'tenant_id' => 'string',
        ];
    }

    public function getAttribute($key)
    {
        $value = parent::getAttribute($key);

        if ($value !== null || \array_key_exists($key, $this->attributes)) {
            return $value;
        }

        return $this->settings[$key] ?? null;
    }

    public function setAttribute($key, $value)
    {
        $isRealColumn = $this->isFillable($key)
            || \array_key_exists($key, $this->attributes)
            || \array_key_exists($key, $this->casts());

        if (! $isRealColumn) {
            $settings = $this->settings ?? [];
            $settings[$key] = $value;
            $this->attributes['settings'] = json_encode($settings);

            return $this;
        }

        return parent::setAttribute($key, $value);
    }

    /**
     * Gateway credentials live in `settings` and are never audited as
     * values: an update that touches them is recorded as its own activity
     * carrying only the names of the keys that changed.
     */
    protected static function booted(): void
    {
        static::updated(function (self $setting): void {
            if (! $setting->wasChanged('settings')) {
                return;
            }

            $old = json_decode($setting->getRawOriginal('settings') ?? '[]', true) ?: [];
            $new = $setting->settings ?? [];

            activity($setting->auditLogName())
                ->performedOn($setting)
                ->event('updated')
                ->withProperties(['settings_changed_keys' => array_values(array_unique(array_merge(
                    array_keys(array_diff_assoc($new, $old)),
                    array_keys(array_diff_assoc($old, $new)),
                )))])
                ->log('updated');
        });
    }
}
