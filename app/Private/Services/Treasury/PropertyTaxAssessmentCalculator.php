<?php

namespace App\Private\Services\Treasury;

use App\Private\Models\Treasury\PropertyRecord;
use App\Private\Models\Treasury\PropertyTax\Assessment;
use App\Private\Models\Treasury\PropertyTax\AssessmentDetail;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PropertyTaxAssessmentCalculator
{
    protected bool $calculated = false;
    protected Assessment $result;
    /** @var array<PropertyTaxAssessmentDetailCalculator> */
    protected array $detail_calculators = [];

    public function __construct(
        protected PropertyTaxAssessmentCalculatorSettings $settings,
        Assessment $result = new Assessment,
    ) {
        $this->result = $result;
    }

    public static function fromRecord(PropertyRecord $record): static
    {
        return new static(new PropertyTaxAssessmentCalculatorSettings($record));
    }

    public function run(): static
    {
        $this->initialize();
        $this->calculate();
        return $this;
    }

    public function save(): static
    {
        if (! $this->calculated) {
            throw new \RuntimeException('Call run() before save().');
        }

        DB::transaction(function () {
            $this->result->save();
            foreach ($this->detail_calculators as $dc) {
                $dc->save($this->result);
            }
        });

        return $this;
    }

    public function getResult(): Assessment
    {
        if (! $this->calculated) {
            throw new \RuntimeException('Call run() before getResult().');
        }

        return $this->result;
    }

    public function getDetailCalculators(): array
    {
        return $this->detail_calculators;
    }

    protected function initialize(): void
    {
        $this->settings->resolve();
        $this->buildResult();
        $this->createDetailCalculators();
    }

    protected function buildResult(): void
    {
        $record = $this->settings->getRecord();

        $this->result->record_id = $record->id;
        $this->result->fiscal_year = $record->fiscal_year;
        $this->result->statute_id = $this->settings->getStatute()->id;

        $this->result->days_of_delay = $this->settings->isInterestEnabled()
            ? $this->settings->getInterestCalculator()?->getDaysOfDelay()
            : null;

        $this->result->incentive_discount_id = $this->settings->getIncentiveDiscount()?->id;
        $this->result->interest_discount_id = $this->settings->getInterestDiscount()?->id;
        $this->result->total_value = 0.0;
        $this->result->total_incentive_discount = 0.0;
        $this->result->total_interest = 0.0;
        $this->result->total_interest_discount = 0.0;
        $this->result->total = 0.0;

        $this->result->setRelation('record', $record);
        $this->result->setRelation('statute', $this->settings->getStatute());
        $this->result->setRelation('incentive_discount', $this->settings->getIncentiveDiscount());
        $this->result->setRelation('interest_discount', $this->settings->getInterestDiscount());
        $this->result->setRelation('details', new Collection);
    }

    protected function createDetailCalculators(): void
    {
        foreach ($this->settings->getRateSettings() as $rate_setting) {
            $this->detail_calculators[] = new PropertyTaxAssessmentDetailCalculator(
                $rate_setting,
                $this->result,
                $this->settings,
            );
        }
    }

    protected function calculate(): void
    {
        foreach ($this->detail_calculators as $dc) {
            $this->accumulateDetail($dc->calculate()->getResult());
        }

        $this->calculated = true;
    }

    protected function accumulateDetail(AssessmentDetail $detail): void
    {
        $this->result->details->push($detail);
        $this->result->total_value += $detail->value;
        $this->result->total_incentive_discount += $detail->incentive_discount ?? 0.0;
        $this->result->total_interest += $detail->interest ?? 0.0;
        $this->result->total_interest_discount += $detail->interest_discount ?? 0.0;
        $this->result->total += $detail->total;
    }
}
