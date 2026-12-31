<?php

namespace Tests\Office\Feature;

use App\Enums\TenantFeature;
use App\Office\Enums\Authorization\Permission;
use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Enums\Treasury\TransactionStatus;
use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\Ledger\LedgerEvent;
use App\Office\Models\Treasury\Ledger\Transaction;
use App\Office\Models\Treasury\PropertyTax\AccountStatement;
use App\Office\Models\Treasury\PropertyTax\Agreement;
use App\Office\Models\Treasury\PropertyTax\AgreementInstallment;
use App\Office\Models\Treasury\PropertyTax\AgreementPayment;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use Database\Factories\Office\Models\OfficeUserFactory;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use Illuminate\Support\Facades\Http;
use Tests\Office\Feature\Concerns\MakesYearAmounts;
use Tests\TenantTestCase;

/**
 * With every `TenantFeature` off (the default) no ledger is written and its
 * screens do not exist, while payments are booked in Financiero all the same.
 */
class TenantFeaturesOffTest extends TenantTestCase
{
    use MakesYearAmounts;

    private OfficeUser $user;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake(['*' => Http::response(['ok' => true, 'id_recibos' => [5], 'numerotipo' => 77, 'already_reversed' => false])]);

        $this->user = OfficeUserFactory::new()->create(['identification_number' => '1010']);
    }

    public function test_every_feature_is_off_by_default(): void
    {
        foreach (TenantFeature::cases() as $feature) {
            $this->assertFalse($feature->active(), $feature->value);
        }
    }

    public function test_payments_are_booked_without_writing_the_ledger(): void
    {
        $electronic = $this->electronicPayment();
        $electronic->updateStatus(TransactionStatus::SUCCEEDED);
        [$agreement, $installment] = $this->agreement();
        $abono = AgreementPayment::record($agreement, [$installment->id => 400]);

        foreach ([$electronic, $abono] as $payment) {
            $this->assertSame(FinancieroPostingStatus::POSTED, FinancieroPosting::where('postable_id', $payment->id)->sole()->status);
        }

        $this->assertSame(0, LedgerEvent::count());
        $this->assertSame(0, Transaction::count());
    }

    public function test_the_ledger_screens_do_not_exist(): void
    {
        $user = OfficeUserFactory::new()->withPermissions(Permission::TaxpayerAccountsView)->create();

        $this->actingAs($user, 'office')->get(route('office.treasury.taxpayer_accounts.index'))->assertNotFound();
    }

    public function test_the_agreement_page_shows_no_ledger_progress(): void
    {
        [$agreement, $installment] = $this->agreement();
        AgreementPayment::record($agreement, [$installment->id => 400], syncToFinanciero: false);

        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.properties.agreements.show', [$agreement->property, $agreement]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('progress', null)->has('postings', 1));
    }

    public function test_the_ledger_commands_skip_the_tenant(): void
    {
        foreach (['treasury:backfill-agreement-ledger', 'treasury:repair-ledger'] as $command) {
            $this->artisan($command, ['--tenant' => $this->tenant->id])
                ->expectsOutputToContain('skipped')
                ->assertExitCode(0);
        }
    }

    public function test_a_feature_forced_off_stays_off_whatever_was_stored(): void
    {
        $this->enableTenantFeatures();
        config(['features.force_off' => [TenantFeature::TreasuryLedger->value]]);

        $this->assertFalse(TenantFeature::TreasuryLedger->active());
        $this->assertTrue(TenantFeature::TenantSettings->active());
    }

    public function test_the_command_switches_a_feature_for_a_tenant(): void
    {
        $this->artisan('tenants:feature', ['feature' => 'treasury-ledger', '--tenant' => [$this->tenant->id], '--on' => true])->assertExitCode(0);
        $this->assertTrue(TenantFeature::TreasuryLedger->active($this->tenant));

        $this->artisan('tenants:feature', ['feature' => 'treasury-ledger', '--tenant' => [$this->tenant->id], '--off' => true])->assertExitCode(0);
        $this->assertFalse(TenantFeature::TreasuryLedger->active($this->tenant));

        $this->artisan('tenants:feature', ['feature' => 'nope'])->assertExitCode(1);
        $this->artisan('tenants:feature', ['feature' => 'treasury-ledger'])->assertExitCode(1);
    }

    private function electronicPayment(): ElectronicPayment
    {
        $invoice = Invoice::create(['property_id' => PropertyFactory::new()->create()->id, 'consecutive' => 1, 'amount' => 1000, 'year_amounts' => $this->yearAmounts(1000), 'years' => [2024], 'due_date' => now()->addMonth()]);

        return ElectronicPayment::create(['status' => 'created', 'provider' => 'ecollect', 'amount' => 1000, 'currency' => 'COP', 'payable_id' => $invoice->id, 'payable_type' => $invoice->getMorphClass()]);
    }

    /**
     * @return array{Agreement, AgreementInstallment}
     */
    private function agreement(): array
    {
        $property = PropertyFactory::new()->create();
        $statement = AccountStatement::create(['property_id' => $property->id, 'consecutive' => 1, 'years' => [2024], 'valid_before' => now()->addDays(30)]);
        $agreement = Agreement::create([
            'property_id' => $property->id,
            'account_statement_id' => $statement->id,
            'consecutive' => 1,
            'total_amount' => 1000,
            'year_amounts' => $this->yearAmounts(1000),
            'years' => [2024],
            'agreed_at' => now(),
        ]);

        return [$agreement, $agreement->installments()->create(['number' => 1, 'due_date' => now()->addMonth(), 'amount' => 1000])];
    }
}
