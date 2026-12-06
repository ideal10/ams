<?php

namespace App\Private\Services\Financiero\PropertyTax;

use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyOwner;
use App\Private\Models\Treasury\PropertyRecord;
use App\Private\Models\Treasury\PropertyTax\AgreementPayment;
use App\Private\Models\Treasury\PropertyTax\Assessment;
use App\Private\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Private\Models\Treasury\PropertyTax\Exemption;
use App\Private\Models\Treasury\PropertyTax\Forgiveness;
use App\Private\Models\Treasury\PropertyTax\Invoice;
use App\Private\Support\Money\MoneyFactory;
use Illuminate\Support\Collection;
use Money\Money;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * Shapes AMS property tax records into the JSON the Financiero bridge's read
 * routes return. Money is sent as whole-peso strings, as the invoice mirror
 * and the voucher endpoints already do; years use YearAmounts' names.
 *
 * Callers eager-load what they present (see the `*_RELATIONS` constants) so
 * batch routes stay at a fixed number of queries.
 */
class BridgePresenter
{
    /**
     * Relations document() reads; the property is loaded even when trashed.
     *
     * @return array<int|string, mixed>
     */
    public static function documentRelations(): array
    {
        return [
            'property' => fn ($query) => $query->withTrashed(),
            'property.owners',
            'property.records.property_type',
            'property.records.economic_destination',
            'assessments.details',
            'assessments.record',
        ];
    }

    /** Relations property() reads. */
    public const PROPERTY_RELATIONS = [
        'owners',
        'records.property_type',
        'records.economic_destination',
    ];

    public function __construct(protected YearAmounts $year_amounts) {}

    /**
     * An invoice or authorized invoice (they share one consecutive series),
     * with its payer and per-year amounts.
     *
     * @return array<string, mixed>
     */
    public function document(Invoice|AuthorizedInvoice $document): array
    {
        $property = $document->property;
        $years = $document->years ?: $document->assessments->pluck('fiscal_year')->all();
        $latestYear = $years === [] ? (int) now()->year : (int) max($years);
        $payer = $property ? $this->mainOwnerAsOf($property, $latestYear) : null;

        return [
            'document_type' => $document instanceof Invoice ? 'invoice' : 'authorized_invoice',
            'consecutive' => $document->consecutive,
            'state' => $this->state($document),
            'issued_at' => ($document->created_at ?? now())->toDateString(),
            'due_date' => $document->due_date?->toDateString(),
            'paid_at' => $document->paid_at?->toDateTimeString(),
            'annulled_at' => $document->deleted_at?->toDateTimeString(),
            'amount' => MoneyFactory::toWholeUnitDecimalString($document->amount),
            'administrative_charge' => $this->wholeUnits($document->administrative_charge),
            'concept' => 'Años Liquidados: '.implode(' ', $document->assessments->sortBy('fiscal_year')->pluck('fiscal_year')->all()),
            'cadastral_code' => $property?->cadastral_code,
            'property_id' => $property?->id,
            'address' => $property ? $this->recordAsOf($property, $latestYear)?->address : null,
            'payer' => $this->owner($payer, $property, $payer?->fiscal_year),
            'years' => array_map(
                fn (array $year) => YearAmounts::toWholeUnits($year),
                $this->year_amounts->forDocument($document),
            ),
        ];
    }

    /**
     * open, paid or annulled.
     */
    public function state(Invoice|AuthorizedInvoice $document): string
    {
        if ($document->trashed()) {
            return 'annulled';
        }

        return $document->paid_at !== null ? 'paid' : 'open';
    }

    /**
     * A property's identity, its record and main owner for a fiscal year
     * (the latest one by default).
     *
     * @return array<string, mixed>
     */
    public function property(Property $property, ?int $fiscalYear = null): array
    {
        $record = $fiscalYear === null ? $this->latestRecord($property) : $this->recordAsOf($property, $fiscalYear);
        $ownerYear = $fiscalYear ?? $record->fiscal_year ?? (int) now()->year;
        $owner = $this->mainOwnerAsOf($property, $ownerYear);

        return [
            'id' => $property->id,
            'cadastral_code' => $property->cadastral_code,
            'registration_number' => $property->registration_number,
            'is_rural' => str_starts_with($property->cadastral_code, '00'),
            'fiscal_year' => $record?->fiscal_year,
            'address' => $record?->address,
            'appraisal' => $this->wholeUnits($record?->appraisal_value),
            'rate_per_mille' => $record?->rate_per_mille,
            'stratum' => $record?->stratum,
            'hectares' => $record?->hectares,
            'square_meters' => $record?->square_meters,
            'built_area' => $record?->built_area,
            'property_type' => $record?->property_type?->name,
            'economic_destination' => $record?->economic_destination?->name,
            'main_owner' => $this->owner($owner, $property, $owner?->fiscal_year),
        ];
    }

    /**
     * One fiscal year's record and payment state.
     *
     * @return array<string, mixed>
     */
    public function recordYear(PropertyRecord $record): array
    {
        return [
            'fiscal_year' => $record->fiscal_year,
            'appraisal' => $this->wholeUnits($record->appraisal_value),
            'rate_per_mille' => $record->rate_per_mille,
            'address' => $record->address,
            'stratum' => $record->stratum,
            'hectares' => $record->hectares,
            'square_meters' => $record->square_meters,
            'built_area' => $record->built_area,
            'property_type' => $record->property_type?->name,
            'economic_destination' => $record->economic_destination?->name,
            'state' => $record->paid_at !== null ? 'paid' : ($record->settled_at !== null ? 'settled' : 'outstanding'),
            'paid_at' => $record->paid_at?->toDateTimeString(),
            'settled_at' => $record->settled_at?->toDateTimeString(),
            'settled_by' => $record->settled_by_type === null ? null : class_basename(Relation::getMorphedModel($record->settled_by_type) ?? $record->settled_by_type),
        ];
    }

    /**
     * An agreement payment, the agreement's progress and the years it
     * settled, with their amounts.
     *
     * @return array<string, mixed>
     */
    public function agreementPayment(AgreementPayment $payment): array
    {
        $agreement = $payment->agreement;
        $property = $agreement?->property;
        $settledYears = $payment->settled_years ?? [];
        $agreementYears = $agreement?->years ?: $settledYears;
        // The agreement's payer is its latest year's main owner, whichever years this payment settled.
        $payer = $property ? $this->mainOwnerAsOf($property, $agreementYears === [] ? (int) now()->year : (int) max($agreementYears)) : null;

        return [
            'consecutive' => $payment->consecutive,
            'agreement_consecutive' => $agreement?->consecutive,
            'agreement_installments' => $agreement?->installments->count(),
            'agreement_paid_installments' => $agreement?->installments->whereNotNull('paid_at')->count(),
            'cadastral_code' => $property?->cadastral_code,
            'payer' => $this->owner($payer, $property, $payer?->fiscal_year),
            'amount' => MoneyFactory::toWholeUnitDecimalString($payment->amount),
            'paid_on' => $payment->paid_on?->toDateString(),
            'payment_method' => $payment->payment_method,
            'bank_account' => $payment->bank_account,
            'concept' => $payment->concept,
            'reversed_at' => $payment->reversed_at?->toDateTimeString(),
            'financiero_receipt_ids' => $payment->financiero_receipt_ids ?? [],
            'settled_years' => $agreement === null ? [] : $agreement->assessments
                ->filter(fn (Assessment $assessment) => in_array($assessment->fiscal_year, $settledYears))
                ->sortBy('fiscal_year')
                ->map(fn (Assessment $assessment) => YearAmounts::toWholeUnits($this->year_amounts->forAssessment($assessment)))
                ->values()
                ->all(),
        ];
    }

    /**
     * A forgiveness or an exemption with the amounts it settled per year.
     *
     * @return array<string, mixed>
     */
    public function settlement(Forgiveness|Exemption $settlement): array
    {
        return [
            'kind' => $settlement instanceof Forgiveness ? 'forgiveness' : $settlement->kind->value,
            'consecutive' => $settlement->consecutive,
            'resolution_number' => $settlement->resolution_number,
            'created_at' => $settlement->created_at?->toDateTimeString(),
            'annulled_at' => $settlement->deleted_at?->toDateTimeString(),
            'amount' => $this->wholeUnits($settlement->amount),
            'cadastral_code' => $settlement->property?->cadastral_code,
            'address' => $settlement->property ? $this->latestRecord($settlement->property)?->address : null,
            'years' => $settlement->assessments->sortBy('fiscal_year')
                ->map(fn (Assessment $assessment) => YearAmounts::toWholeUnits($this->year_amounts->forAssessment($assessment)))
                ->values()
                ->all(),
        ];
    }

    /**
     * Debt year: the amounts as calculated now, plus days of delay.
     *
     * @return array<string, mixed>
     */
    public function debtYear(Assessment $assessment): array
    {
        return YearAmounts::toWholeUnits($this->year_amounts->forAssessment($assessment)) + [
            'days_of_delay' => $assessment->days_of_delay,
        ];
    }

    /**
     * The owner a document or record should name for a fiscal year, as
     * PropertyOwner::mainAsOf() resolves it, read from the loaded owners.
     */
    public function mainOwnerAsOf(Property $property, int $fiscalYear): ?PropertyOwner
    {
        /** @var Collection<int, PropertyOwner> $owners */
        $owners = $property->owners;

        $exactMain = $owners->where('fiscal_year', $fiscalYear)->where('is_main', true)->sortBy('order')->first();

        if ($exactMain !== null) {
            return $exactMain;
        }

        $fallbackYear = $owners->where('fiscal_year', '<=', $fiscalYear)->max('fiscal_year');

        return $fallbackYear === null ? null : $owners->where('fiscal_year', $fallbackYear)->sortBy('order')->first();
    }

    public function recordAsOf(Property $property, int $fiscalYear): ?PropertyRecord
    {
        return $property->records
            ->where('fiscal_year', '<=', $fiscalYear)
            ->sortByDesc(fn (PropertyRecord $record) => sprintf('%04d%s', $record->fiscal_year, $record->created_at?->format('YmdHis')))
            ->first() ?? $this->latestRecord($property);
    }

    public function latestRecord(Property $property): ?PropertyRecord
    {
        return $property->records
            ->sortByDesc(fn (PropertyRecord $record) => sprintf('%04d%s', $record->fiscal_year, $record->created_at?->format('YmdHis')))
            ->first();
    }

    /**
     * @return array{identification_number: string|null, name: string|null, order: string|null, owner_total: int}|null
     */
    private function owner(?PropertyOwner $owner, ?Property $property, ?int $fiscalYear): ?array
    {
        if ($owner === null) {
            return null;
        }

        return [
            'identification_number' => $owner->identification_number,
            'name' => $owner->name,
            'order' => $owner->order,
            'owner_total' => $property?->owners->where('fiscal_year', $fiscalYear)->count() ?? 0,
        ];
    }

    private function wholeUnits(?Money $money): ?string
    {
        return $money === null ? null : MoneyFactory::toWholeUnitDecimalString($money);
    }
}
