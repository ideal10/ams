<?php

namespace Tests\Office\Feature;

use App\Office\Enums\Authorization\Permission;
use App\Office\Enums\Treasury\Ledger\LedgerConcept;
use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\Ledger\TaxpayerAccount;
use App\Office\Models\Treasury\PropertyTax\Agreement;
use App\Office\Services\Treasury\Ledger\LedgerEntry;
use App\Office\Services\Treasury\Ledger\TreasuryLedger;
use App\Office\Support\Money\MoneyFactory;
use Database\Factories\Office\Models\OfficeUserFactory;
use Database\Factories\Office\Models\Treasury\Ledger\TaxpayerAccountFactory;
use Tests\TenantTestCase;

class TaxpayerAccountControllerTest extends TenantTestCase
{
    private OfficeUser $user;

    private TaxpayerAccount $account;

    protected function setUp(): void
    {
        parent::setUp();

        // Written for the ledger and the posting log; `TenantFeaturesOffTest` covers them off.
        $this->enableTenantFeatures();

        $this->user = OfficeUserFactory::new()->create();
        $this->account = TaxpayerAccountFactory::new()->create(['taxpayer_identification' => '1049000111']);

        $ledger = app(TreasuryLedger::class);
        $source = Agreement::create(['consecutive' => 9, 'total_amount' => 1000, 'years' => [2024], 'agreed_at' => now()]);
        $entries = [
            new LedgerEntry(LedgerConcept::PROPERTY, MoneyFactory::fromDecimalString('800'), 2024),
            new LedgerEntry(LedgerConcept::PROPERTY_INTEREST, MoneyFactory::fromDecimalString('200'), 2024),
        ];
        $charge = $ledger->charge($this->account, $source, $entries);
        $ledger->pay($this->account, $source, MoneyFactory::fromDecimalString('300'), $ledger->outstanding($ledger->ofSource($source)->whereKey($charge->id)));
    }

    public function test_index_lists_accounts_with_their_balance(): void
    {
        TaxpayerAccountFactory::new()->ica()->create(['taxpayer_identification' => '800111222']);

        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.taxpayer_accounts.index', ['identification' => '1049']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('treasury/taxpayer-accounts/Index')
                ->has('accounts.data', 1)
                ->where('accounts.data.0.id', $this->account->id)
                ->where('accounts.data.0.balance', '700.00')
                ->has('taxTypes'));

        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.taxpayer_accounts.index', ['tax_type' => 'ica']))
            ->assertInertia(fn ($page) => $page
                ->has('accounts.data', 1)
                ->where('accounts.data.0.taxpayer_identification', '800111222')
                ->where('accounts.data.0.balance', '0.00'));
    }

    public function test_show_breaks_down_what_is_owed_and_lists_the_transactions(): void
    {
        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.taxpayer_accounts.show', $this->account))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('treasury/taxpayer-accounts/Show')
                ->where('account.balance', '700.00')
                ->where('account.credit_balance', '0.00')
                ->has('outstanding', 1)
                ->where('outstanding.0.fiscal_year', 2024)
                ->where('outstanding.0.amount', '700.00')
                ->has('transactions.data', 2)
                ->where('transactions.data.0.kind', 'payment')
                ->where('transactions.data.0.reversed', false));
    }

    public function test_show_names_the_concept_code_and_period_of_configured_concepts(): void
    {
        $account = TaxpayerAccountFactory::new()->ica()->create();
        $source = Agreement::create(['consecutive' => 10, 'total_amount' => 100, 'years' => [2024], 'agreed_at' => now()]);
        app(TreasuryLedger::class)->charge($account, $source, [
            new LedgerEntry(LedgerConcept::ICA, MoneyFactory::fromDecimalString('100'), 2024, conceptCode: 'P02', period: 3),
        ]);

        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.taxpayer_accounts.show', $account))
            ->assertInertia(fn ($page) => $page
                ->where('outstanding.0.concept_code', 'P02')
                ->where('outstanding.0.period', 3)
                ->where('transactions.data.0.lines.0.concept_code', 'P02')
                ->where('transactions.data.0.lines.0.period', 3));
    }

    public function test_the_accounts_require_the_view_permission(): void
    {
        $this->actingAs(OfficeUserFactory::new()->withoutRoles()->create(), 'office')
            ->get(route('office.treasury.taxpayer_accounts.index'))
            ->assertForbidden();

        $this->actingAs(OfficeUserFactory::new()->withPermissions(Permission::TaxpayerAccountsView)->create(), 'office')
            ->get(route('office.treasury.taxpayer_accounts.show', $this->account))
            ->assertOk();
    }
}
