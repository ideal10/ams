<?php

namespace Tests\Office\Feature\IcaTax;

use App\Enums\TenantFeature;
use App\Office\Exceptions\Treasury\IcaTax\IcaTaxRefused;
use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\IcaTax\Declaration;
use App\Office\Models\Treasury\IcaTax\RegistrationRequest;
use App\Office\Models\Treasury\IcaTax\Taxpayer;
use App\Office\Navigation\NavigationBuilder;
use App\Office\Services\Treasury\IcaTax\EcollectIcaSlipLookup;
use App\Office\Services\Treasury\IcaTax\IcaFilingService;
use Database\Factories\Counter\Models\CounterUserFactory;
use Database\Factories\Office\Models\OfficeUserFactory;
use Illuminate\Support\Facades\Http;
use Tests\Office\Feature\Concerns\MakesIcaTaxSetup;
use Tests\TenantTestCase;

/**
 * With `ica-tax` off (the default) ICA stays in Financiero as before: its
 * AMS pages answer 404 and are not in the navigation, nothing is registered
 * or filed, no ICA posting is queued, and Financiero is never called, even
 * with every other feature on.
 */
class IcaTaxFlagsOffTest extends TenantTestCase
{
    use MakesIcaTaxSetup;

    private OfficeUser $user;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        $this->user = OfficeUserFactory::new()->create(['identification_number' => '1010']);
    }

    public function test_every_ica_page_is_missing_and_out_of_the_navigation(): void
    {
        $this->enableAllButIcaTax();
        $this->setUpIcaTax();

        foreach ([
            ['get', route('office.treasury.ica_taxpayers.index')],
            ['get', route('office.treasury.ica_taxpayers.lookup', ['identification_number' => '900123456'])],
            ['get', route('office.treasury.ica_taxpayers.show', $this->taxpayer)],
            ['post', route('office.treasury.ica_taxpayers.store')],
            ['get', route('office.treasury.ica_declarations.index')],
            ['get', route('office.treasury.ica_declarations.create')],
            ['post', route('office.treasury.ica_declarations.store')],
            ['post', route('office.treasury.ica_declarations.preview')],
            ['get', route('office.treasury.ica_tax_settings.index')],
            ['post', route('office.treasury.ica_tax_settings.legacy_defaults.install')],
            ['get', route('office.treasury.ica_simple_transfers.index')],
            ['post', route('office.treasury.ica_simple_transfers.store')],
            ['get', route('office.treasury.ica_portal.requests')],
            ['post', route('office.treasury.ica_portal.access_codes', $this->taxpayer)],
            ['get', route('office.treasury.ica_reports.index')],
            ['get', route('office.treasury.ica_reports.non_filers')],
            ['get', route('office.treasury.ica_reports.late_payers')],
            ['get', route('office.treasury.ica_reports.income_by_activity')],
        ] as [$method, $url]) {
            $this->actingAs($this->user, 'office')->{$method}($url)->assertNotFound();
        }

        $keys = array_column(app(NavigationBuilder::class)->build($this->user, 'office.treasury.invoices.index')['items'], 'key');
        $this->assertNotContains('ica_tax', $keys);
        Http::assertNothingSent();
    }

    public function test_the_counter_portal_is_missing_and_ecollect_keeps_reading_financiero(): void
    {
        $this->enableAllButIcaTax();
        $this->setUpIcaTax();
        $citizen = CounterUserFactory::new()->create();

        foreach ([
            ['get', route('counter.ica.index')],
            ['post', route('counter.ica.link')],
            ['get', route('counter.ica.registration.create')],
            ['post', route('counter.ica.registration.store')],
            ['get', route('counter.ica.taxpayers.show', $this->taxpayer)],
            ['get', route('counter.ica.declarations.create', $this->taxpayer)],
            ['post', route('counter.ica.declarations.store', $this->taxpayer)],
            ['get', route('counter.ica.verify', ['code' => str_repeat('a', 20)])],
        ] as [$method, $url]) {
            $this->actingAs($citizen, 'counter')->{$method}($url)->assertNotFound();
        }

        $this->get(route('counter.home'))->assertOk()->assertInertia(fn ($page) => $page->where('icaTaxEnabled', false));
        $this->assertFalse(EcollectIcaSlipLookup::applies(), 'the ICA service code still resolves Financiero liquidations');
        $this->assertSame(0, RegistrationRequest::count());
        Http::assertNothingSent();
    }

    public function test_the_filing_service_refuses_and_nothing_is_written_or_sent(): void
    {
        $this->enableAllButIcaTax();
        $this->setUpIcaTax();

        try {
            $this->icaDraft();
            $this->fail('Expected the draft to be refused.');
        } catch (IcaTaxRefused $refused) {
            $this->assertSame('exceptions.office.ica_tax.feature_off', $refused->translationKey());
        }

        $this->assertSame(0, Declaration::count());
        $this->assertSame(0, FinancieroPosting::count());
        Http::assertNothingSent();
    }

    public function test_with_every_flag_off_ica_refuses_before_needing_anything_else(): void
    {
        $this->expectExceptionObject(new IcaTaxRefused('exceptions.office.ica_tax.feature_off'));

        IcaFilingService::assertAvailable();
    }

    public function test_on_but_without_its_dependencies_ica_names_the_missing_feature(): void
    {
        $this->enableTenantFeatures(TenantFeature::IcaTax);

        try {
            IcaFilingService::assertAvailable();
            $this->fail('Expected ICA to need parties.');
        } catch (IcaTaxRefused $refused) {
            $this->assertSame('exceptions.office.ica_tax.needs_feature', $refused->translationKey());
            $this->assertSame(['feature' => TenantFeature::Parties->label()], $refused->params());
        }

        $this->assertSame(0, Taxpayer::count());
        Http::assertNothingSent();
    }

    private function enableAllButIcaTax(): void
    {
        $this->enableTenantFeatures(...array_values(array_filter(TenantFeature::cases(), fn (TenantFeature $feature): bool => $feature !== TenantFeature::IcaTax)));
    }
}
