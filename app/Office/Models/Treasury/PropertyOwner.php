<?php

namespace App\Office\Models\Treasury;

use App\Contracts\HasPiiFields;
use App\Enums\IdType;
use App\Enums\PiiMaskType;
use App\Models\Concerns\AuditsChanges;
use App\Office\Enums\Parties\PartyLinkIssue;
use App\Office\Models\Parties\Party;
use App\Office\Services\Treasury\Financiero\FinancieroPostingRecorder;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Log;

/**
 * Property Owner
 *
 * @property string $id
 * @property int $fiscal_year
 * @property string $name
 * @property string|null $identification_type
 * @property string $identification_number
 * @property string $order
 * @property bool $is_main Indicates if this owner is the main owner of the property.
 * @property Property $property The property associated with this owner.
 * @property int $property_id The ID of the property associated with this owner.
 * @property string|null $party_id The party this yearly owner copy is (`parties`), set by `parties:backfill-property-owners`.
 * @property PartyLinkIssue|null $party_link_issue Why the backfill left it without a party, for review.
 * @property Party|null $party
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class PropertyOwner extends Model implements HasPiiFields
{
    use AuditsChanges, HasFactory, HasUlids, SoftDeletes;

    /**
     * Financiero refuses an invoice whose property has nobody to pay it, so it
     * is sent again when an owner is saved.
     */
    protected static function booted(): void
    {
        static::saved(fn (self $owner) => app(FinancieroPostingRecorder::class)->syncRefusedForNoPayer($owner->property_id));
    }

    public function piiFields(): array
    {
        return [
            'name' => PiiMaskType::PARTIAL_START,
            'identification_number' => PiiMaskType::PARTIAL_END,
        ];
    }

    protected $fillable = [
        'fiscal_year',
        'name',
        'identification_type',
        'identification_number',
        'order',
        'is_main',
    ];

    protected function casts(): array
    {
        return [
            'identification_type' => IdType::class,
            'is_main' => 'boolean',
            'party_link_issue' => PartyLinkIssue::class,
        ];
    }

    #[Scope]
    protected function inYear(Builder $query, int $year): void
    {
        $query->where('fiscal_year', $year);
    }

    /**
     * @param  array<int>  $years
     */
    #[Scope]
    protected function years(Builder $query, array $years): void
    {
        $query->whereIn('fiscal_year', $years);
    }

    /**
     * Newest vigencia first; within a vigencia by owner order, then newest row first.
     */
    #[Scope]
    protected function newestFirst(Builder $query): void
    {
        $query->orderByDesc('fiscal_year')
            ->orderByDesc('order')
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    #[Scope]
    protected function main(Builder $query): void
    {
        $query->orderByDesc('is_main');
    }

    /**
     * Resolves to the single owner that should be treated as "the" payer for
     * a given fiscal year: the exact `is_main` owner for that year when one
     * exists, otherwise the lowest-`order` owner of the closest earlier
     * fiscal year with any owner at all (never a later year than
     * `$fiscalYear`). Logs a warning whenever the fallback fires, since it
     * means the exact year has no designated main owner.
     */
    #[Scope]
    protected function mainAsOf(Builder $query, int $fiscalYear): void
    {
        $hasExactMain = (clone $query)
            ->where('fiscal_year', $fiscalYear)
            ->where('is_main', true)
            ->exists();

        if ($hasExactMain) {
            $query->where('fiscal_year', $fiscalYear)->where('is_main', true)->orderBy('order');

            return;
        }

        $fallbackYear = (clone $query)->where('fiscal_year', '<=', $fiscalYear)->max('fiscal_year');

        if ($fallbackYear === null) {
            $query->whereRaw('0 = 1');

            return;
        }

        Log::warning('No main property owner for the requested fiscal year; falling back to the closest earlier year.', [
            'property_id' => (clone $query)->where('fiscal_year', $fallbackYear)->value('property_id'),
            'requested_fiscal_year' => $fiscalYear,
            'fallback_fiscal_year' => $fallbackYear,
        ]);

        $query->where('fiscal_year', $fallbackYear)->orderBy('order');
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }
}
