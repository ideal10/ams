<?php

namespace App\Office\Models\Treasury\PropertyTax\Concerns;

use App\Office\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Office\Services\Financiero\PropertyTax\YearAmounts;
use Illuminate\Database\Eloquent\Model;

/**
 * A document with the amounts it charges per fiscal year, in whole pesos, as
 * they were when it was issued (`year_amounts`). Left out of the serialized
 * document, which most lists only need the total of; use `yearAmounts()`.
 *
 * @property list<array<string, int|string|null>>|null $year_amounts null on a document from before they were kept
 *
 * @mixin Model
 */
trait HasYearAmounts
{
    protected function initializeHasYearAmounts(): void
    {
        $this->mergeCasts(['year_amounts' => 'array']);
        $this->mergeHidden(['year_amounts']);
    }

    /**
     * The amounts per fiscal year, oldest first. For a document from before
     * they were kept they come from its assessments, the same ones every time.
     *
     * @return list<array<string, int|string|null>>
     *
     * @throws PropertyTaxCalculationException when it has none and its assessments give none that can be booked
     */
    public function yearAmounts(): array
    {
        return $this->year_amounts ?? app(YearAmounts::class)->allocate($this->assessments, $this->administrative_charge);
    }

    /**
     * Serializes the document with its amounts per fiscal year.
     */
    public function exposeYearAmounts(): static
    {
        return $this->setAttribute('year_amounts', $this->printedYearAmounts())->makeVisible('year_amounts');
    }

    /**
     * The amounts per fiscal year to show it with, even when it is one from
     * before they were kept that can no longer be charged or booked.
     *
     * @return list<array<string, int|string|null>>
     */
    public function printedYearAmounts(): array
    {
        try {
            return $this->yearAmounts();
        } catch (PropertyTaxCalculationException) {
            return app(YearAmounts::class)->roundedAlone($this->assessments, $this->administrative_charge);
        }
    }
}
