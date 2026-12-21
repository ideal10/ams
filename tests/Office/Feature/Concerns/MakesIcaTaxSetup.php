<?php

namespace Tests\Office\Feature\Concerns;

use App\Office\Calculators\Treasury\IcaTax\ActivityInput;
use App\Office\Calculators\Treasury\IcaTax\DeclarationInput;
use App\Office\Enums\Treasury\IcaTax\ActivityType;
use App\Office\Enums\Treasury\IcaTax\CalculationMode;
use App\Office\Enums\Treasury\IcaTax\FormType;
use App\Office\Enums\Treasury\IcaTax\InterestMode;
use App\Office\Models\Treasury\IcaTax\Concept;
use App\Office\Models\Treasury\IcaTax\Declaration;
use App\Office\Models\Treasury\IcaTax\EconomicActivity;
use App\Office\Models\Treasury\IcaTax\Taxpayer;
use App\Office\Services\Financiero\Bridge\Messages\IcaTaxPosting;
use App\Office\Services\Financiero\Bridge\Messages\TercerosSave;
use App\Office\Services\Treasury\IcaTax\IcaFilingService;
use App\Office\Services\Treasury\IcaTax\LegacyIcaDefaults;
use App\Office\Support\Money\MoneyFactory;
use Carbon\CarbonImmutable;
use Database\Factories\Office\Models\Parties\PartyFactory;
use Database\Factories\Office\Models\Treasury\IcaTax\EconomicActivityFactory;
use Database\Factories\Office\Models\Treasury\IcaTax\TaxpayerFactory;
use Database\Factories\Office\Models\Treasury\IcaTax\YearSettingFactory;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * Financiero's three ICA concepts (minimum 500,000; avisos 15 % for
 * taxpayers with signs; bomberil 2 %), active; one commercial activity at
 * 7 per mil; a legal-person taxpayer with signs.
 */
trait MakesIcaTaxSetup
{
    protected EconomicActivity $activity;

    protected Taxpayer $taxpayer;

    /**
     * A Financiero that takes AMS's ICA and its third parties, and books or
     * undoes what it is sent.
     */
    protected function financieroBooksIca(): void
    {
        $this->financieroSpeaks(capabilities: [IcaTaxPosting::CAPABILITY, TercerosSave::CAPABILITY]);

        Http::fake(['*' => fn (Request $request): PromiseInterface => Http::response([
            'ok' => true,
            'outcome' => ($request['operation'] ?? null) === 'void' ? 'reversed' : 'booked',
            'code' => null,
            'tipo_comp' => 3,
            'numerotipo' => 81,
        ])]);
    }

    protected function setUpIcaTax(int $fiscalYear = 2024): void
    {
        YearSettingFactory::new()->create(['fiscal_year' => $fiscalYear, 'interest_mode' => InterestMode::PERCENTAGE]);
        app(LegacyIcaDefaults::class)->install(2020, '500000', '15', '2', ['industria' => true]);
        Concept::query()->update(['is_active' => true, 'financiero_account_confirmed_at' => now()]);

        $this->activity = EconomicActivityFactory::new()->withRate('7')->create(['code' => '4711', 'name' => 'COMERCIO AL POR MENOR']);
        $this->taxpayer = TaxpayerFactory::new()->create(['party_id' => PartyFactory::new()->legal()->create(['identification_number' => '900123456'])->id]);
        $this->taxpayer->establishments()->create(['name' => 'PRINCIPAL', 'has_signs' => true, 'is_main' => true]);
    }

    /**
     * Income 120 M, 20 M outside the municipality, 5 M returns, 95 M at
     * 7 per mil; 50,000 withheld. Line 20 is 665,000; 21 is 100,000; 23 is
     * 13,000; line 40 is 728,000.
     *
     * @param  array<int, string>  $amounts
     */
    protected function icaInput(array $amounts = [], string $income = '95000000', string $filedOn = '2025-03-01'): DeclarationInput
    {
        $typed = array_replace([8 => '120000000', 9 => '20000000', 11 => '5000000', 27 => '50000'], $amounts);

        return new DeclarationInput(
            CalculationMode::AUTOMATIC,
            app(IcaFilingService::class)->profileFor($this->taxpayer),
            CarbonImmutable::parse($filedOn),
            amounts: array_map(fn (string $amount) => MoneyFactory::fromDecimalString($amount), $typed),
            activities: [new ActivityInput($this->activity->code, $this->activity->name, '7', MoneyFactory::fromDecimalString($income), $this->activity->id)],
        );
    }

    protected function icaDraft(?DeclarationInput $input = null, int $fiscalYear = 2024): Declaration
    {
        return app(IcaFilingService::class)->draft($this->taxpayer, FormType::ANNUAL, $fiscalYear, null, ActivityType::COMMERCIAL, $input ?? $this->icaInput());
    }
}
