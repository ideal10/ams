<?php

namespace Tests\Office\Feature\Concerns;

use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyTax\Assessment;
use App\Office\Models\Treasury\PropertyTax\AssessmentDetail;
use App\Office\Models\Treasury\PropertyTax\Statute;
use App\Office\Support\Money\MoneyFactory;
use Database\Factories\Office\Models\Treasury\PropertyRecordFactory;
use Money\Money;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Made-up assessments with everything that makes rounding hard: one to fifteen
 * years, cents, concepts worth nothing, interest discounts as large as the
 * interest, incentives and administrative charges. The seed is fixed, so a
 * failure repeats; `BRIDGE_TEST_SEED` tries another one.
 */
trait GeneratesAssessments
{
    private ?Randomizer $randomizer = null;

    protected function generatorSeed(): int
    {
        return (int) (getenv('BRIDGE_TEST_SEED') ?: 20270102);
    }

    protected function randomizer(): Randomizer
    {
        return $this->randomizer ??= new Randomizer(new Mt19937($this->generatorSeed()));
    }

    /**
     * @return list<array{fiscal_year: int, details: list<array<string, string>>}>
     */
    protected function randomYears(int $maximum = 15): array
    {
        $random = $this->randomizer();
        $count = $random->getInt(1, $maximum);
        $years = [];

        for ($year = 2026 - $count; $year < 2026; $year++) {
            $details = [];

            foreach (['property', 'fire_department', 'environmental', 'street_lighting'] as $type) {
                if ($type !== 'property' && $random->getInt(0, 3) === 0) {
                    continue;
                }

                $value = $this->randomCents(200_000_000);
                $incentive = $type === 'property' && $random->getInt(0, 2) === 0 ? $random->getInt(0, $value) : 0;
                $interest = $type === 'street_lighting' ? 0 : $this->randomCents(90_000_000);
                $discount = match ($random->getInt(0, 3)) {
                    0 => $interest,
                    1 => $random->getInt(0, $interest),
                    default => 0,
                };

                $details[] = ['type' => $type, ...array_map($this->decimal(...), [
                    'value' => $value,
                    'gross_value' => $value,
                    'net_value' => $value - $incentive,
                    'incentive_discount' => $incentive,
                    'interest' => $interest,
                    'interest_discount' => $discount,
                    'total' => $value - $incentive + $interest - $discount,
                ])];
            }

            $years[] = ['fiscal_year' => $year, 'details' => $details];
        }

        return $years;
    }

    protected function randomCharge(): ?Money
    {
        return $this->randomizer()->getInt(0, 1) === 0 ? null : MoneyFactory::fromDecimalString($this->decimal($this->randomCents(3_000_000)));
    }

    /**
     * @param  list<array{fiscal_year: int, details: list<array<string, string>>}>  $years
     * @return list<Assessment> not saved
     */
    protected function assessmentsOf(array $years): array
    {
        return array_map(fn (array $year): Assessment => (new Assessment)
            ->forceFill(['fiscal_year' => $year['fiscal_year'], 'total' => $this->totalOf($year)])
            ->setRelation('record', null)
            ->setRelation('details', collect($year['details'])->map(fn (array $detail) => (new AssessmentDetail)->forceFill($detail))), $years);
    }

    /**
     * @param  list<array{fiscal_year: int, details: list<array<string, string>>}>  $years
     * @return list<Assessment> saved, one record of the property each
     */
    protected function saveAssessmentsOf(Property $property, array $years): array
    {
        $statute = Statute::query()->first() ?? Statute::create(['name' => 'Test statute', 'applies_from_year' => 2000]);

        return array_map(function (array $year) use ($property, $statute): Assessment {
            $record = PropertyRecordFactory::new()->for($property)->create(['fiscal_year' => $year['fiscal_year']]);
            $assessment = Assessment::forceCreate([
                'fiscal_year' => $year['fiscal_year'], 'total_value' => 0, 'total' => $this->totalOf($year), 'record_id' => $record->id, 'statute_id' => $statute->id,
            ]);

            foreach ($year['details'] as $detail) {
                AssessmentDetail::forceCreate([...$detail, 'assessment_id' => $assessment->id]);
            }

            return $assessment;
        }, $years);
    }

    /**
     * One year that owes only property tax.
     *
     * @return array{fiscal_year: int, details: list<array<string, string>>}
     */
    protected function yearOf(int $fiscalYear, string $value): array
    {
        return ['fiscal_year' => $fiscalYear, 'details' => [['type' => 'property', 'value' => $value, 'gross_value' => $value, 'net_value' => $value, 'total' => $value]]];
    }

    /**
     * @param  array{fiscal_year: int, details: list<array<string, string>>}  $year
     */
    protected function totalOf(array $year): string
    {
        return $this->decimal(array_sum(array_map($this->centsOf(...), array_column($year['details'], 'total'))));
    }

    protected function centsOf(?string $decimal): int
    {
        return (int) MoneyFactory::fromDecimalString($decimal ?? '0')->getAmount();
    }

    /** One in four is zero and one in four whole. */
    private function randomCents(int $maximum): int
    {
        return match ($this->randomizer()->getInt(0, 3)) {
            0 => 0,
            1 => $this->randomizer()->getInt(1, intdiv($maximum, 100)) * 100,
            default => $this->randomizer()->getInt(1, $maximum),
        };
    }

    protected function decimal(int $cents): string
    {
        return sprintf('%d.%02d', intdiv($cents, 100), $cents % 100);
    }
}
