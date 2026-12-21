<?php

namespace Tests\Office\Feature\IcaTax;

use App\Office\Models\OfficeUser;
use App\Office\Models\Parties\Party;
use App\Office\Models\Treasury\IcaTax\EconomicActivity;
use App\Office\Models\Treasury\IcaTax\Taxpayer;
use Database\Factories\Office\Models\OfficeUserFactory;
use Database\Factories\Office\Models\Parties\PartyFactory;
use Database\Factories\Office\Models\Treasury\IcaTax\EconomicActivityFactory;
use Database\Factories\Office\Models\Treasury\IcaTax\TaxpayerFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Office\Feature\Parties\Concerns\FakesFinancieroTerceros;
use Tests\TenantTestCase;

/**
 * Registering an ICA taxpayer writes its party through PartyWriter, so
 * Financiero's terceros gets what its rules require (names, address,
 * department and municipality, e-mail, regime).
 */
class IcaTaxpayerRegistrationTest extends TenantTestCase
{
    use FakesFinancieroTerceros;

    private OfficeUser $user;

    private EconomicActivity $activity;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableTenantFeatures();
        $this->financieroSharesTerceros();
        $this->travelTo('2025-03-01 10:00:00');

        $this->user = OfficeUserFactory::new()->create(['identification_number' => '1010']);
        $this->activity = EconomicActivityFactory::new()->withRate('7')->create(['code' => '4711']);
    }

    public function test_a_new_party_needs_what_financiero_requires_and_nothing_is_sent_without_it(): void
    {
        Http::fake();

        $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.ica_taxpayers.store'), $this->registration(['party' => ['person_type' => 'legal']]))
            ->assertSessionHasErrors([
                'party.identification_type', 'party.business_name', 'party.address', 'party.email',
                'party.department_code', 'party.municipality_code', 'party.tax_regime',
            ]);

        $this->assertSame(0, Taxpayer::count());
        Http::assertNothingSent();
    }

    public function test_a_new_party_is_created_in_financiero_and_registered(): void
    {
        Http::fake(['*terceros-save*' => $this->saved($this->company(), isNew: true)]);

        $response = $this->actingAs($this->user, 'office')->post(route('office.treasury.ica_taxpayers.store'), $this->registration());

        $taxpayer = Taxpayer::query()->with('party', 'establishments.activities')->sole();
        $response->assertRedirect(route('office.treasury.ica_taxpayers.show', $taxpayer));

        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/api/terceros-save')
            && $request['identification_number'] === '900123456'
            && $request['document_type'] === '31'
            && $request['person_type'] === 'legal'
            && $request['business_name'] === 'ACME SAS'
            && $request['address'] === 'CALLE 10 # 5-20'
            && $request['email'] === 'contabilidad@acme.co'
            && $request['department_code'] === '41'
            && $request['municipality_code'] === '001'
            && $request['tax_regime'] === '2'
            && $request['is_taxpayer'] === true
            && $request['user_document'] === '1010');

        $this->assertTrue($taxpayer->party->isLinkedToFinanciero());
        $this->assertSame(['900123456', 'ACME SAS', 'contabilidad@acme.co'], [$taxpayer->party->identification_number, $taxpayer->party->name, $taxpayer->party->email]);
        $this->assertSame('PRINCIPAL', $taxpayer->establishments->sole()->name);
        $this->assertSame([$this->activity->id], $taxpayer->establishments->sole()->activities->pluck('economic_activity_id')->all());
    }

    public function test_a_linked_party_is_registered_without_writing_to_financiero(): void
    {
        Http::fake();
        $party = PartyFactory::new()->legal()->linked()->create(['identification_number' => '900123456']);

        $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.ica_taxpayers.store'), $this->registration(['identification_number' => '900.123.456', 'party' => []]))
            ->assertSessionHasNoErrors();

        $this->assertSame($party->id, Taxpayer::query()->sole()->party_id);
        Http::assertNothingSent();
    }

    public function test_a_party_already_registered_is_refused(): void
    {
        Http::fake();
        $taxpayer = TaxpayerFactory::new()->create(['party_id' => PartyFactory::new()->legal()->linked()->create(['identification_number' => '900123456'])->id]);

        $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.ica_taxpayers.store'), $this->registration(['party' => []]))
            ->assertSessionHasErrors('identification_number');

        $this->assertSame([$taxpayer->id], Taxpayer::query()->pluck('id')->all());
        Http::assertNothingSent();
    }

    public function test_a_refusal_from_financiero_registers_nothing(): void
    {
        Http::fake(['*terceros-save*' => Http::response(['ok' => false, 'outcome' => null, 'code' => 'data.payload_invalid', 'retryable' => false, 'message' => 'El campo E-mail es obligatorio.'], 422)]);

        $this->actingAs($this->user, 'office')
            ->withHeader('X-Inertia', 'true')
            ->from(route('office.treasury.ica_taxpayers.index'))
            ->post(route('office.treasury.ica_taxpayers.store'), $this->registration())
            ->assertRedirect(route('office.treasury.ica_taxpayers.index'))
            ->assertSessionHas('office.error');

        $this->assertSame([0, 0], [Taxpayer::count(), Party::count()]);
    }

    public function test_lookup_brings_financieros_copy_or_the_registered_taxpayer(): void
    {
        Http::fake(['*terceros-records*' => Http::response(['items' => [$this->company()]])]);

        $this->actingAs($this->user, 'office')
            ->getJson(route('office.treasury.ica_taxpayers.lookup', ['identification_number' => '900.123.456']))
            ->assertOk()
            ->assertJson([
                'identification_number' => '900123456',
                'source' => 'financiero',
                'registered_taxpayer_id' => null,
                'party' => ['identification_type' => 'nit', 'person_type' => 'legal', 'business_name' => 'ACME SAS', 'email' => 'contabilidad@acme.co', 'tax_regime' => '2'],
            ]);

        $taxpayer = TaxpayerFactory::new()->create(['party_id' => PartyFactory::new()->legal()->linked()->create(['identification_number' => '800100200'])->id]);

        $this->actingAs($this->user, 'office')
            ->getJson(route('office.treasury.ica_taxpayers.lookup', ['identification_number' => '800100200']))
            ->assertOk()
            ->assertJson(['source' => 'ams', 'registered_taxpayer_id' => $taxpayer->id]);
    }

    public function test_without_shared_third_parties_registration_is_blocked_before_calling_financiero(): void
    {
        Http::fake();
        $this->financieroSpeaks(capabilities: []);

        $this->actingAs($this->user, 'office')
            ->withHeader('X-Inertia', 'true')
            ->from(route('office.treasury.ica_taxpayers.index'))
            ->post(route('office.treasury.ica_taxpayers.store'), $this->registration())
            ->assertSessionHas('office.error', __('exceptions.office.parties.financiero_without_terceros'));

        $this->actingAs($this->user, 'office')
            ->getJson(route('office.treasury.ica_taxpayers.lookup', ['identification_number' => '900123456']))
            ->assertOk()
            ->assertJson(['source' => null, 'party' => null]);

        $this->assertSame(0, Taxpayer::count());
        Http::assertNothingSent();
    }

    /**
     * @return array<string, mixed>
     */
    private function company(): array
    {
        return $this->tercero([
            'financiero_id' => 77,
            'identification_number' => '900123456',
            'document_type' => '31',
            'verification_digit' => '8',
            'person_type' => 'legal',
            'first_name' => '',
            'first_surname' => '',
            'business_name' => 'ACME SAS',
            'name' => 'ACME SAS',
            'address' => 'CALLE 10 # 5-20',
            'email' => 'contabilidad@acme.co',
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function registration(array $overrides = []): array
    {
        return [
            'identification_number' => '900123456',
            'party' => [
                'identification_type' => 'nit',
                'person_type' => 'legal',
                'business_name' => 'ACME SAS',
                'address' => 'CALLE 10 # 5-20',
                'email' => 'contabilidad@acme.co',
                'department_code' => '41',
                'municipality_code' => '001',
                'tax_regime' => '2',
            ],
            'regime' => 'ordinary',
            'registered_on' => '2025-02-01',
            'establishment' => ['name' => 'PRINCIPAL', 'address' => 'CALLE 10 # 5-20', 'has_signs' => true],
            'activities' => [$this->activity->id],
            ...$overrides,
        ];
    }
}
