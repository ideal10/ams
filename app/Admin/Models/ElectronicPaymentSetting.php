<?php

namespace App\Admin\Models;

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
    use SoftDeletes, TrashedAttribute;

    protected $table = 'electronic_payment_settings';

    protected $fillable = ['tenant_id', 'type', 'is_active', 'settings'];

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
}
