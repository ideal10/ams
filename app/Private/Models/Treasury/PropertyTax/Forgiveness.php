<?php

namespace App\Private\Models\Treasury\PropertyTax;

use App\Models\Concerns\AuditsChanges;
use App\Private\Casts\Treasury\MoneyCast;
use App\Private\Models\PrivateUser;
use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyTax\Concerns\SettlesPropertyRecords;
use App\Traits\HasConsecutive;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Money\Money;

/**
 * Property Tax Forgiveness (prescripción)
 *
 * Ends the debt of the selected fiscal years because the municipality's right to
 * collect them prescribed (Estatuto Tributario art. 817). Authorized by an uploaded
 * proof document; the forgiven years are the property records it settles.
 *
 * @property string $id
 * @property string|null $property_id
 * @property array<int>|null $years Fiscal years forgiven
 * @property Money|null $amount Total amount forgiven, the sum of its assessments
 * @property string|null $resolution_number Only on rows imported by migrate:dfu, which carry no proof document
 * @property int|null $consecutive
 * @property string|null $document_path Storage path of the proof document
 * @property string|null $document_filename Original filename of the proof document
 * @property string|null $ip The IP address from which the forgiveness was requested.
 * @property string|null $created_by
 * @property PrivateUser|null $creator
 * @property int|null $financiero_voucher_number
 * @property CarbonInterface|null $financiero_synced_at
 * @property string|null $financiero_sync_error
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class Forgiveness extends Model
{
    use AuditsChanges, HasConsecutive, HasFactory, HasUlids, SettlesPropertyRecords, SoftDeletes;

    protected $table = 'property_tax_forgiveness';

    protected $guarded = ['ip'];

    protected function casts(): array
    {
        return [
            'years' => 'array',
            'amount' => MoneyCast::class,
            'financiero_synced_at' => 'datetime',
        ];
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * Voucher sync bookkeeping changes on every retry and is not a business change.
     *
     * @return list<string>
     */
    protected function auditIgnoredOnlyChanges(): array
    {
        return ['financiero_voucher_number', 'financiero_synced_at', 'financiero_sync_error', 'updated_at'];
    }
}
