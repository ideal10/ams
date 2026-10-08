<?php

namespace App\Private\Models\Treasury\PropertyTax;

use App\Private\Casts\Treasury\MoneyCast;
use App\Private\Models\Treasury\Property;
use App\Traits\HasConsecutive;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Money\Money;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Property Tax Forgiveness
 *
 * This model represents a tax forgiveness record for property taxes.
 * It is used to manage and track tax forgiveness applications and their statuses.
 *
 * @property string $id
 * @property string|null $property_id
 * @property string $reason The reason for the tax forgiveness.
 * @property array<int>|null $years Fiscal years forgiven
 * @property Money|null $amount Total amount forgiven
 * @property string|null $resolution_number The resolution/act number authorizing the forgiveness
 * @property int|null $consecutive
 * @property string|null $document_path Storage path of the audit-proof document
 * @property string|null $document_filename Original filename of the audit-proof document
 * @property string|null $ip The IP address from which the forgiveness was requested.
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class Forgiveness extends Model
{
    use HasConsecutive, HasFactory, HasUlids, LogsActivity, SoftDeletes;

    protected $table = 'property_tax_forgiveness';

    protected $guarded = ['ip'];

    protected function casts(): array
    {
        return [
            'years' => 'array',
            'amount' => MoneyCast::class,
        ];
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['reason', 'amount', 'resolution_number'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }
}
