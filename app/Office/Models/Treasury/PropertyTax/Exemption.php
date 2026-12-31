<?php

namespace App\Office\Models\Treasury\PropertyTax;

use App\Models\Concerns\AuditsChanges;
use App\Office\Casts\Treasury\MoneyCast;
use App\Office\Enums\Treasury\PropertyTax\ExemptionKind;
use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyTax\Concerns\HasAnnulment;
use App\Office\Models\Treasury\PropertyTax\Concerns\HasYearAmounts;
use App\Office\Models\Treasury\PropertyTax\Concerns\SettlesPropertyRecords;
use App\Traits\SearchesByProperty;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Money\Money;

/**
 * Property Tax Exemption (exoneración / exento)
 *
 * Ends the debt of the selected fiscal years by administrative act. Authorized by
 * an uploaded proof document; the exempted years are the property records it
 * settles, and its amounts come from the assessments it is linked to.
 *
 * @property string $id
 * @property ExemptionKind $kind
 * @property string|null $property_id
 * @property int $consecutive Numbered per kind
 * @property Money|null $amount Total amount exempted, the sum of its assessments
 * @property string|null $resolution_number Only on rows imported by migrate:dfu, which carry no proof document
 * @property string|null $document_path Storage path of the proof document
 * @property string|null $document_filename Original filename of the proof document
 * @property string|null $ip
 * @property string|null $created_by
 * @property OfficeUser|null $creator
 * @property int|null $financiero_voucher_number
 * @property CarbonInterface|null $financiero_synced_at
 * @property string|null $financiero_sync_error
 * @property array<int> $years Fiscal years exempted
 * @property CarbonInterface|null $annulled_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class Exemption extends Model
{
    use AuditsChanges, HasAnnulment, HasFactory, HasUlids, HasYearAmounts, SearchesByProperty, SettlesPropertyRecords;

    protected $table = 'property_tax_exemptions';

    protected $guarded = ['id'];

    protected $appends = ['years'];

    protected function casts(): array
    {
        return [
            'kind' => ExemptionKind::class,
            'amount' => MoneyCast::class,
            'financiero_synced_at' => 'datetime',
        ];
    }

    /**
     * Annulled rows are counted too, so an annulled exemption keeps its number.
     * The row lock only holds inside a transaction.
     */
    public static function nextConsecutiveFor(ExemptionKind $kind): int
    {
        return ((int) static::query()->where('kind', $kind)->lockForUpdate()->max('consecutive')) + 1;
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * The fiscal years it covers: from its assessments, or, for rows imported
     * without assessments, from the records it settled.
     */
    protected function years(): Attribute
    {
        return Attribute::get(function (): array {
            $years = $this->relationLoaded('assessments')
                ? $this->assessments->pluck('fiscal_year')
                : $this->assessments()->pluck('fiscal_year');

            if ($years->isEmpty()) {
                $years = $this->settled_records()->pluck('fiscal_year');
            }

            return $years->map(fn ($year): int => (int) $year)->unique()->sort()->values()->all();
        });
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
