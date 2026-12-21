<?php

namespace App\Office\Services\Treasury\IcaTax;

use App\Office\Exceptions\Treasury\IcaTax\IcaTaxRefused;
use App\Office\Models\Treasury\IcaTax\SimpleRegimeTransfer;
use App\Office\Models\Treasury\IcaTax\Taxpayer;
use App\Office\Services\Parties\IdentificationNumber;
use App\Office\Support\Money\MoneyFactory;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Money\Money;

/**
 * Records the ICA DIAN transferred for SIMPLE regime taxpayers. A transfer
 * is linked to the registered taxpayer with the same identification, when
 * there is one; the same DIAN reference for the same taxpayer and period is
 * recorded once.
 */
class SimpleRegimeTransfers
{
    public function record(
        string $identification,
        ?string $name,
        int $fiscalYear,
        ?int $period,
        Money $icaAmount,
        Money $signsAmount,
        Money $fireDepartmentAmount,
        CarbonInterface $transferredOn,
        string $dianReference,
        ?string $userId = null,
    ): SimpleRegimeTransfer {
        IcaFilingService::assertAvailable();

        $identification = IdentificationNumber::normalize($identification);
        $exists = SimpleRegimeTransfer::query()
            ->where('identification', $identification)
            ->where('fiscal_year', $fiscalYear)
            ->where(fn (Builder $query) => $period === null ? $query->whereNull('period') : $query->where('period', $period))
            ->where('dian_reference', $dianReference)
            ->exists();

        if ($exists) {
            throw new IcaTaxRefused('exceptions.office.ica_tax.simple_transfer_recorded', ['reference' => $dianReference]);
        }

        $taxpayer = Taxpayer::query()->whereHas('party', fn (Builder $query) => $query->where('identification_number', $identification))->with('party')->first();

        return SimpleRegimeTransfer::create([
            'taxpayer_id' => $taxpayer?->id,
            'identification' => $identification,
            'name' => $name ?? $taxpayer?->party->name,
            'fiscal_year' => $fiscalYear,
            'period' => $period,
            'ica_amount' => $icaAmount,
            'signs_amount' => $signsAmount,
            'fire_department_amount' => $fireDepartmentAmount,
            'total' => $icaAmount->add($signsAmount)->add($fireDepartmentAmount),
            'transferred_on' => $transferredOn,
            'dian_reference' => $dianReference,
            'created_by' => $userId,
        ]);
    }

    /**
     * What DIAN transferred for a taxpayer in a year.
     */
    public function totalFor(Taxpayer $taxpayer, int $fiscalYear): Money
    {
        return $taxpayer->simpleRegimeTransfers()
            ->where('fiscal_year', $fiscalYear)
            ->get(['total'])
            ->reduce(fn (Money $carry, SimpleRegimeTransfer $transfer): Money => $carry->add($transfer->total), MoneyFactory::zero());
    }
}
