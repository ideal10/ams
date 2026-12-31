<?php

namespace App\Office\Models\Treasury\PropertyTax;

use App\Models\Concerns\AuditsChanges;
use App\Office\Casts\Treasury\MoneyCast;
use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyTax\Concerns\HasAnnulment;
use App\Office\Models\Treasury\PropertyTax\Concerns\HasYearAmounts;
use App\Office\Models\Treasury\PropertyTax\Concerns\SettlesPropertyRecords;
use App\Traits\HasConsecutive;
use App\Traits\SearchesByProperty;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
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
 * @property OfficeUser|null $creator
 * @property int|null $financiero_voucher_number
 * @property CarbonInterface|null $financiero_synced_at
 * @property string|null $financiero_sync_error
 * @property CarbonInterface|null $annulled_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class Forgiveness extends Model
{
    use AuditsChanges, HasAnnulment, HasConsecutive, HasFactory, HasUlids, HasYearAmounts, SearchesByProperty, SettlesPropertyRecords;

    protected $table = 'property_tax_forgiveness';

    protected $guarded = ['id'];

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
