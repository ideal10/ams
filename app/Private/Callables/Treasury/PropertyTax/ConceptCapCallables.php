<?php

namespace App\Private\Callables\Treasury\PropertyTax;

use App\Private\Calculators\Treasury\PropertyTax\AssessmentCalculationResult;
use App\Private\Calculators\Treasury\PropertyTax\CalculationContext;
use App\Private\Calculators\Treasury\PropertyTax\DetailCalculationResult;
use App\Private\Enums\Treasury\PropertyTax\ConceptCapType;
use App\Private\Models\Treasury\PropertyRecord;
use App\Private\Models\Treasury\PropertyTax\Assessment;
use App\Private\Models\Treasury\PropertyTax\AssessmentDetail;
use App\Private\Models\Treasury\PropertyTax\Concept;
use Money\Money;

class ConceptCapCallables
{
    /**
     * Destinations Law 1995 caps skip when its values list none of their own: what v0.1 exempted.
     * Each cap can carry a different list in its values (`$values[1]`).
     *
     * @var array<int, string>
     */
    public const DEFAULT_EXEMPT_DESTINATIONS = ['R', 'S'];

    /**
     * Ley 1995 de 2019, art. 2 par. 7: the limit only applies to rural properties of less than 100 hectares.
     * Only law1995of2019 honors it; law44of1990 caps large rural properties too.
     * Rural is the property type coded '00' (the first two digits of the cadastral code).
     */
    protected static function isLargeRuralProperty(CalculationContext $context): bool
    {
        $record = $context->record;

        return (float) ($record->hectares ?? 0) >= 100 && $record->property_type?->code === '00';
    }

    /**
     * Economic destination codes a law cap does not apply to, read from the cap's own values
     * (`$values[1]`, e.g. ['R', 'S']) so each cap can be tuned without code changes. A cap saved
     * without that entry keeps the behavior it always had: `$default`.
     *
     * @param  array<int|string, mixed>  $values
     * @param  array<int, string>  $default
     * @return array<int, string>
     */
    public static function exemptDestinationCodes(array $values, array $default = []): array
    {
        return is_array($values[1] ?? null) ? array_values(array_map('strval', $values[1])) : $default;
    }

    /**
     * Resolve the PropertyRecord from a previous assessment (in-memory or persisted).
     */
    protected static function getPrevRecord(CalculationContext $context): ?PropertyRecord
    {
        if ($context->previousAssessment === null) {
            return null;
        }

        if ($context->previousAssessment instanceof AssessmentCalculationResult) {
            return $context->previousAssessment->context->record;
        }

        /** @var Assessment $assessment */
        $assessment = $context->previousAssessment;

        return $assessment->record;
    }

    /**
     * Return true when the property gained new construction (built_area was 0, now positive).
     * The cap should not apply to newly constructed properties.
     */
    protected static function isNewConstruction(CalculationContext $context): bool
    {
        $prevRecord = static::getPrevRecord($context);

        if ($prevRecord === null) {
            return false;
        }

        return ($prevRecord->built_area == 0 || $prevRecord->built_area === null)
            && ($context->record->built_area ?? 0) > 0;
    }

    /**
     * The previous year's detail amount to cap against, matching Liquidacion.php's
     * `do_norma_*()` baseline: net of the concept's own cap/discount/min-value floor,
     * but excluding interest (interest accrues separately and is never folded back
     * into the norma comparison in the legacy implementation).
     */
    protected static function getPrevDetailNetValue(Concept $concept, CalculationContext $context): Money|false
    {
        if ($context->previousAssessment === null) {
            return false;
        }

        /** @var AssessmentDetail|DetailCalculationResult|null $prevDetail */
        $prevDetail = collect($context->previousAssessment->details)
            ->first(fn (AssessmentDetail|DetailCalculationResult $d) => $d->type === $concept->type);

        if ($prevDetail === null) {
            return false;
        }

        return $prevDetail instanceof DetailCalculationResult ? $prevDetail->netValue : $prevDetail->net_amount;
    }

    /**
     * A cap is measured against the previous year's net amount. Without one, or when it was zero, there
     * is nothing to cap against (v0.1 required the baseline to be greater than zero); capping to a zero
     * baseline would zero out the year and carry the zero forward.
     */
    protected static function isUsableBaseline(Money|false $prevDetailNetValue): bool
    {
        return $prevDetailNetValue !== false && $prevDetailNetValue->isPositive();
    }

    /**
     * Whether Law 44 of 1990 actually capped the previous fiscal year's detail of this concept (it
     * is then recorded among that detail's applied caps). Law 1995 builds on it: it only joins in
     * the year after Law 44 bound, and a year in which Law 44 did not bind starts the sequence over.
     */
    protected static function previousYearBoundLaw44(Concept $concept, CalculationContext $context): bool
    {
        if ($context->previousAssessment === null) {
            return false;
        }

        $prevDetail = collect($context->previousAssessment->details)
            ->first(fn (AssessmentDetail|DetailCalculationResult $d) => $d->type === $concept->type);

        $appliedTypes = match (true) {
            $prevDetail instanceof DetailCalculationResult => array_map(fn ($cap) => $cap->type->value, $prevDetail->appliedCaps),
            $prevDetail instanceof AssessmentDetail => array_column($prevDetail->applied_caps ?? [], 'type'),
            default => [],
        };

        return in_array(ConceptCapType::LAW44_OF_1990->value, $appliedTypes, true);
    }

    /**
     * Cap the value of a detail based on a percentage of the value of the previous detail.
     *
     * @param  array<string|int,float>  $values  The percentage of the amount of the previous detail to use as the cap amount (in $values[0]).
     */
    public static function prevAmountPercentage(Money &$value, array $values, Concept $concept, CalculationContext $context): bool
    {
        $prevDetailNetValue = static::getPrevDetailNetValue($concept, $context);

        if (empty($values) || ! is_numeric($values[0]) || ! static::isUsableBaseline($prevDetailNetValue)) {
            return false;
        }

        $capAmount = $prevDetailNetValue->multiply((string) $values[0], Money::ROUND_HALF_UP)->divide(100, Money::ROUND_HALF_UP);

        $value = $value->greaterThan($capAmount) ? $capAmount : $value;

        return $value->equals($capAmount);
    }

    /**
     * Cap the value of a detail based on a percentage of the value of the previous detail, plus the amount of the previous detail.
     *
     * @param  array<float>  $values  The percentage of the amount of the previous detail to use as the cap amount (in $values[0]).
     */
    public static function prevAmountPercentageIncrease(Money &$value, array $values, Concept $concept, CalculationContext $context): bool
    {
        $prevDetailNetValue = static::getPrevDetailNetValue($concept, $context);

        if (empty($values) || ! is_numeric($values[0]) || ! static::isUsableBaseline($prevDetailNetValue)) {
            return false;
        }

        $capAmount = $prevDetailNetValue->add(
            $prevDetailNetValue->multiply((string) $values[0], Money::ROUND_HALF_UP)->divide(100, Money::ROUND_HALF_UP)
        );

        $value = $value->greaterThan($capAmount) ? $capAmount : $value;

        return $value->equals($capAmount);
    }

    /**
     * Law 44 of 1990 rate cap.
     *
     * Caps the assessed value to the previous year's total plus a percentage increase.
     * Skipped when: no prior assessment exists, the property's economic destination is listed in
     * `$values[1]` (none by default), or the property is newly constructed (built_area changed from
     * zero to positive between years). Unlike law1995of2019, it also caps rural properties of 100
     * hectares or more.
     *
     * @param  array<int, float|array<int, string>>  $values  $values[0] is the allowed percentage increase (e.g. 80 for 80%); optional $values[1] lists exempt economic destination codes.
     */
    public static function law44of1990(Money &$value, array $values, Concept $concept, CalculationContext $context): bool
    {
        if ($context->previousAssessment === null) {
            return false;
        }

        if (in_array($context->record->economic_destination_code, static::exemptDestinationCodes($values), true)) {
            return false;
        }

        if (static::isNewConstruction($context)) {
            return false;
        }

        $prevDetailNetValue = static::getPrevDetailNetValue($concept, $context);

        if (empty($values) || ! is_numeric($values[0]) || ! static::isUsableBaseline($prevDetailNetValue)) {
            return false;
        }

        $capAmount = $prevDetailNetValue->add(
            $prevDetailNetValue->multiply((string) $values[0], Money::ROUND_HALF_UP)->divide(100, Money::ROUND_HALF_UP)
        );

        $value = $value->greaterThan($capAmount) ? $capAmount : $value;

        return $value->equals($capAmount);
    }

    /**
     * Law 1995 of 2019 rate cap.
     *
     * Extension of law44of1990. Same cap arithmetic and guards, plus it skips rural properties of 100
     * hectares or more (Ley 1995 art. 2 par. 7) (the exempt destinations default to
     * 'R' and 'S', as v0.1 had them, unless `$values[1]` lists others), but it only applies in the year
     * after Law 44 actually bound: the first year a cap binds only Law 44 applies, the next consecutive
     * year both do, and a year in which Law 44 did not bind starts the sequence over. A statute with
     * `applies_backlog` skips this "year after Law 44 bound" requirement entirely, applying the cap
     * unconditionally (subject to the other guards) to catch up years that were never capped.
     * law44of1990 has priority and must be applied first via a lower priority value on the ConceptCap.
     *
     * @param  array<float>  $values  $values[0] is the allowed percentage increase (e.g. 80 for 80%).
     */
    public static function law1995of2019(Money &$value, array $values, Concept $concept, CalculationContext $context): bool
    {
        if ($context->previousAssessment === null) {
            return false;
        }

        if (in_array($context->record->economic_destination_code, static::exemptDestinationCodes($values, self::DEFAULT_EXEMPT_DESTINATIONS), true)) {
            return false;
        }

        if (! $context->statute->applies_backlog && ! static::previousYearBoundLaw44($concept, $context)) {
            return false;
        }

        if (static::isNewConstruction($context) || static::isLargeRuralProperty($context)) {
            return false;
        }

        $prevDetailNetValue = static::getPrevDetailNetValue($concept, $context);

        if (empty($values) || ! is_numeric($values[0]) || ! static::isUsableBaseline($prevDetailNetValue)) {
            return false;
        }

        $capAmount = $prevDetailNetValue->add(
            $prevDetailNetValue->multiply((string) $values[0], Money::ROUND_HALF_UP)->divide(100, Money::ROUND_HALF_UP)
        );

        $value = $value->greaterThan($capAmount) ? $capAmount : $value;

        return $value->equals($capAmount);
    }

    /**
     * Every named guard condition a cap type's callable checks, each evaluated through this
     * class's own guard helpers so it cannot drift from the real callables. Conditions are
     * reported independently (not short-circuited), so a caller — e.g. the settings debug tool —
     * can show the full pass/fail breakdown instead of only the first one that failed.
     *
     * @param  array<int, mixed>  $values  The cap's own values, as passed to its callable.
     * @return array<int, array{key: string, label: string, passed: bool}>
     */
    public static function conditions(ConceptCapType $type, array $values, Concept $concept, CalculationContext $context): array
    {
        $isLawCap = in_array($type, [ConceptCapType::LAW44_OF_1990, ConceptCapType::LAW1995_OF_2019], true);
        $isLaw1995 = $type === ConceptCapType::LAW1995_OF_2019;

        $conditions = [
            ['key' => 'has_previous_assessment', 'label' => 'Existe liquidación del año anterior', 'passed' => $context->previousAssessment !== null],
        ];

        if ($isLawCap) {
            $default = $isLaw1995 ? self::DEFAULT_EXEMPT_DESTINATIONS : [];
            $conditions[] = [
                'key' => 'not_exempt_destination',
                'label' => 'El destino económico no está exento',
                'passed' => ! in_array($context->record->economic_destination_code, static::exemptDestinationCodes($values, $default), true),
            ];
        }

        if ($isLaw1995) {
            $conditions[] = [
                'key' => 'previous_year_bound_law44',
                'label' => 'La Ley 44 limitó el año anterior (o el estatuto aplica rezago)',
                'passed' => $context->statute->applies_backlog || static::previousYearBoundLaw44($concept, $context),
            ];
        }

        if ($isLawCap) {
            $conditions[] = [
                'key' => 'not_new_construction',
                'label' => 'El predio no es de nueva construcción',
                'passed' => ! static::isNewConstruction($context),
            ];
        }

        if ($isLaw1995) {
            $conditions[] = [
                'key' => 'not_large_rural_property',
                'label' => 'No es un predio rural de 100 hectáreas o más',
                'passed' => ! static::isLargeRuralProperty($context),
            ];
        }

        $conditions[] = [
            'key' => 'has_valid_percentage',
            'label' => 'El tope tiene un porcentaje configurado',
            'passed' => ! empty($values) && is_numeric($values[0] ?? null),
        ];

        $conditions[] = [
            'key' => 'has_usable_baseline',
            'label' => 'El monto del año anterior es mayor que cero',
            'passed' => static::isUsableBaseline(static::getPrevDetailNetValue($concept, $context)),
        ];

        return $conditions;
    }
}
