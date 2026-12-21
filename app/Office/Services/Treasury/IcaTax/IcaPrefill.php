<?php

namespace App\Office\Services\Treasury\IcaTax;

use App\Office\Enums\Treasury\IcaTax\FormLine;
use App\Office\Enums\Treasury\IcaTax\FormType;
use App\Office\Models\Treasury\IcaTax\Declaration;
use App\Office\Models\Treasury\IcaTax\DeclarationLine;
use App\Office\Models\Treasury\IcaTax\Taxpayer;
use App\Office\Models\Treasury\IcaTax\WithholdingDetail;
use App\Office\Support\Money\MoneyFactory;
use Illuminate\Database\Eloquent\Builder;
use Money\Money;

/**
 * What AMS already knows for an annual return's credits (plan, "Filing and
 * payment"):
 *
 * - line 27: what withholding agents declared they withheld from the
 *   taxpayer in the year, on their returns in force;
 * - line 28: the taxpayer's own self-withholding returns in force for the
 *   year (their line 25);
 * - line 29: the advance for this year declared on last year's return in
 *   force (its line 30);
 * - line 32: the balance in favor of last year's return in force (its line
 *   34).
 *
 * The filing service puts these on a draft's blank lines and keeps them, so
 * a line the taxpayer or staff typed differently is flagged.
 */
class IcaPrefill
{
    /**
     * @return array<int, Money> by line number; zero amounts included
     */
    public function amounts(Taxpayer $taxpayer, int $fiscalYear): array
    {
        $taxpayer->loadMissing('party');
        $previous = $this->inForce($taxpayer, FormType::ANNUAL, $fiscalYear - 1)->first();

        return [
            FormLine::WITHHOLDINGS->value => $this->withheldFrom($taxpayer, $fiscalYear),
            FormLine::SELF_WITHHOLDINGS->value => $this->sumOfLine($this->inForce($taxpayer, FormType::SELF_WITHHOLDING, $fiscalYear)->pluck('id')->all(), FormLine::TOTAL_TAX),
            FormLine::PRIOR_ADVANCE->value => $previous === null ? MoneyFactory::zero() : $this->sumOfLine([$previous->id], FormLine::NEXT_ADVANCE),
            FormLine::PRIOR_FAVOR_BALANCE->value => $previous?->favor_balance ?? MoneyFactory::zero(),
        ];
    }

    private function withheldFrom(Taxpayer $taxpayer, int $fiscalYear): Money
    {
        return WithholdingDetail::query()
            ->where(fn (Builder $query) => $query->where('party_id', $taxpayer->party_id)->orWhere('identification', $taxpayer->party->identification_number))
            ->whereHas('declaration', fn (Builder $query) => $query
                ->where('form_type', FormType::WITHHOLDING)
                ->where('fiscal_year', $fiscalYear)
                ->whereNotNull('in_force_key'))
            ->get(['amount'])
            ->reduce(fn (Money $carry, WithholdingDetail $row): Money => $carry->add($row->amount), MoneyFactory::zero());
    }

    /**
     * @param  list<string>  $declarationIds
     */
    private function sumOfLine(array $declarationIds, FormLine $line): Money
    {
        if ($declarationIds === []) {
            return MoneyFactory::zero();
        }

        return DeclarationLine::query()
            ->whereIn('declaration_id', $declarationIds)
            ->where('line', $line->value)
            ->get()
            ->reduce(fn (Money $carry, DeclarationLine $row): Money => $carry->add($row->amount), MoneyFactory::zero());
    }

    /**
     * @return Builder<Declaration>
     */
    private function inForce(Taxpayer $taxpayer, FormType $formType, int $fiscalYear): Builder
    {
        return Declaration::query()
            ->where('taxpayer_id', $taxpayer->id)
            ->where('form_type', $formType)
            ->where('fiscal_year', $fiscalYear)
            ->whereNotNull('in_force_key');
    }
}
