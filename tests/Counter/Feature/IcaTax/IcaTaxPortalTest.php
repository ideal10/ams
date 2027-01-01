<?php

namespace Tests\Counter\Feature\IcaTax;

use App\Counter\Models\CounterUser;
use App\Office\Enums\Treasury\IcaTax\DeclarationStatus;
use App\Office\Enums\Treasury\IcaTax\FiledVia;
use App\Office\Enums\Treasury\IcaTax\FormLine;
use App\Office\Enums\Treasury\IcaTax\PaymentSlipStatus;
use App\Office\Enums\Treasury\IcaTax\PortalRole;
use App\Office\Enums\Treasury\IcaTax\RegistrationRequestStatus;
use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\IcaTax\AccessCode;
use App\Office\Models\Treasury\IcaTax\Declaration;
use App\Office\Models\Treasury\IcaTax\DeclarationSignature;
use App\Office\Models\Treasury\IcaTax\DueDate;
use App\Office\Models\Treasury\IcaTax\PaymentSlip;
use App\Office\Models\Treasury\IcaTax\RegistrationRequest;
use App\Office\Models\Treasury\IcaTax\Representation;
use App\Office\Models\Treasury\IcaTax\Taxpayer;
use App\Office\Services\Treasury\IcaTax\IcaFilingService;
use App\Office\Services\Treasury\IcaTax\IcaPortal;
use App\Office\Services\Treasury\IcaTax\PaymentSlipService;
use Database\Factories\Counter\Models\CounterUserFactory;
use Database\Factories\Office\Models\OfficeUserFactory;
use Database\Factories\Office\Models\Parties\PartyFactory;
use Database\Factories\Office\Models\Treasury\IcaTax\TaxpayerFactory;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\TestWith;
use Spatie\LaravelPdf\Facades\Pdf;
use Tests\Office\Feature\Concerns\MakesIcaTaxSetup;
use Tests\Office\Feature\Parties\Concerns\FakesFinancieroTerceros;
use Tests\TenantTestCase;

/**
 * The citizen-facing ICA portal: linking a taxpayer with an access code,
 * filing and signing on the Counter, the slip and the PDFs, registration
 * requests and their review at the Office, and the public verification page.
 * Every taxpayer-scoped route answers 404 to a user who does not represent
 * the taxpayer, so ids reveal nothing.
 */
class IcaTaxPortalTest extends TenantTestCase
{
    use FakesFinancieroTerceros;
    use MakesIcaTaxSetup;

    private OfficeUser $staff;

    private CounterUser $citizen;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableTenantFeatures();
        $this->travelTo('2025-03-01 10:00:00');
        $this->financieroBooksIca();

        $this->staff = OfficeUserFactory::new()->create(['identification_number' => '1010']);
        $this->citizen = CounterUserFactory::new()->create(['identification_number' => '900123456']);
        $this->setUpIcaTax();
    }

    public function test_an_access_code_links_the_taxpayer_once(): void
    {
        $code = app(IcaPortal::class)->issueAccessCode($this->taxpayer, (string) $this->staff->id);
        $this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{5}-[A-HJ-NP-Z2-9]{5}$/', $code);

        $this->actingAs($this->citizen, 'counter')
            ->post(route('counter.ica.link'), ['identification_number' => '900.123.456', 'access_code' => strtolower($code), 'role' => 'legal_representative'])
            ->assertRedirect(route('counter.ica.taxpayers.show', $this->taxpayer));

        $representation = Representation::query()->sole();
        $this->assertSame([PortalRole::LEGAL_REPRESENTATIVE, 'access_code'], [$representation->role, $representation->verified_by_method]);
        $this->assertNotNull(AccessCode::query()->sole()->used_at);

        $other = CounterUserFactory::new()->create();
        $this->actingAs($other, 'counter')
            ->post(route('counter.ica.link'), ['identification_number' => '900123456', 'access_code' => $code, 'role' => 'accountant'], ['X-Inertia' => 'true'])
            ->assertSessionHas('counter.error');
        $this->assertSame(1, Representation::count());
    }

    public function test_the_same_generic_error_answers_unknown_taxpayers_wrong_codes_and_locked_codes(): void
    {
        $code = app(IcaPortal::class)->issueAccessCode($this->taxpayer, (string) $this->staff->id);
        $link = fn (string $identification, string $typed) => $this->actingAs($this->citizen, 'counter')
            ->from(route('counter.ica.index'))
            ->post(route('counter.ica.link'), ['identification_number' => $identification, 'access_code' => $typed, 'role' => 'taxpayer'], ['X-Inertia' => 'true']);

        $link('123', $code)->assertSessionHas('counter.error', __('exceptions.office.ica_tax.access_code_invalid'));
        $this->travel(2)->minutes();

        foreach (range(1, AccessCode::MAX_ATTEMPTS) as $attempt) {
            $this->travel(1)->minutes();
            $link('900123456', 'WRONG-WRONG')->assertSessionHas('counter.error', __('exceptions.office.ica_tax.access_code_invalid'));
        }

        $this->assertSame(AccessCode::MAX_ATTEMPTS, AccessCode::query()->sole()->failed_attempts);
        $this->travel(1)->minutes();
        $link('900123456', $code)->assertSessionHas('counter.error', __('exceptions.office.ica_tax.access_code_invalid'));
        $this->assertSame(0, Representation::count());
    }

    public function test_pages_of_a_taxpayer_the_user_does_not_represent_are_missing(): void
    {
        $declaration = $this->icaDraft();
        app(IcaFilingService::class)->file($declaration, (string) $this->staff->id);
        $slip = app(PaymentSlipService::class)->issue($declaration->refresh(), now()->endOfMonth(), (string) $this->staff->id);

        foreach ([
            ['get', route('counter.ica.taxpayers.show', $this->taxpayer)],
            ['get', route('counter.ica.declarations.create', $this->taxpayer)],
            ['post', route('counter.ica.declarations.store', $this->taxpayer)],
            ['post', route('counter.ica.declarations.preview', $this->taxpayer)],
            ['get', route('counter.ica.declarations.show', $declaration)],
            ['get', route('counter.ica.declarations.edit', $declaration)],
            ['put', route('counter.ica.declarations.update', $declaration)],
            ['post', route('counter.ica.declarations.sign', $declaration)],
            ['post', route('counter.ica.declarations.slips.store', $declaration)],
            ['get', route('counter.ica.declarations.pdf', $declaration)],
            ['get', route('counter.ica.slips.pdf', $slip)],
        ] as [$method, $url]) {
            $this->actingAs($this->citizen, 'counter')->{$method}($url, ...($method === 'get' ? [] : [$this->form()]))->assertNotFound();
        }

        $this->assertSame(1, PaymentSlip::count());
    }

    public function test_a_revoked_representation_loses_access(): void
    {
        $representation = $this->represent();
        app(IcaPortal::class)->revoke($representation, (string) $this->staff->id);

        $this->actingAs($this->citizen, 'counter')->get(route('counter.ica.taxpayers.show', $this->taxpayer))->assertNotFound();
    }

    public function test_office_drafts_stay_hidden_from_the_counter(): void
    {
        $this->represent();
        $officeDraft = $this->icaDraft();

        $this->actingAs($this->citizen, 'counter')->get(route('counter.ica.declarations.show', $officeDraft))->assertNotFound();
        $this->actingAs($this->citizen, 'counter')
            ->get(route('counter.ica.taxpayers.show', $this->taxpayer))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('ica-tax/Taxpayer', false)->has('declarations', 0));
    }

    /** At 23:30 in Bogotá UTC is already in the next month, or the next year. */
    #[TestWith(['2025-06-01 04:30:00', '2025-05-31'])]
    #[TestWith(['2026-01-01 04:30:00', '2025-12-31'])]
    public function test_the_last_evening_of_a_month_is_still_in_it(string $instant, string $day): void
    {
        $this->travelTo($instant);
        $this->represent();
        $this->actingAs($this->citizen, 'counter')
            ->get(route('counter.ica.declarations.create', $this->taxpayer))
            ->assertInertia(fn ($page) => $page->where('maxYear', 2025));
        $this->actingAs($this->citizen, 'counter')->post(route('counter.ica.declarations.store', $this->taxpayer), $this->form())->assertSessionHasNoErrors();
        $draft = Declaration::query()->sole();
        $this->actingAs($this->citizen, 'counter')->post(route('counter.ica.declarations.sign', $draft), ['password' => 'password', 'accept' => '1']);
        $this->actingAs($this->citizen, 'counter')->post(route('counter.ica.declarations.slips.store', $draft))->assertSessionHas('counter.success');

        $this->assertSame([$day, $day], [$draft->refresh()->filed_on->toDateString(), PaymentSlip::query()->sole()->expires_on->toDateString()]);
        $this->actingAs($this->citizen, 'counter')
            ->get(route('counter.ica.declarations.show', $draft))
            ->assertInertia(fn ($page) => $page->where('declaration.signatures.0.signed_at', "{$day} 23:30:00"));
    }

    public function test_a_representative_drafts_signs_and_gets_a_slip_and_pdfs(): void
    {
        $this->represent();

        $this->actingAs($this->citizen, 'counter')
            ->postJson(route('counter.ica.declarations.preview', $this->taxpayer), $this->form())
            ->assertOk()
            ->assertJsonPath('total', '728000.00')
            ->assertJsonPath('activities.0.economic_activity_id', $this->activity->id)
            ->assertJsonPath('activities.0.tax', fn (string $tax) => (float) $tax > 0)
            ->assertJsonStructure(['lines' => [['line', 'label', 'amount']], 'activities' => [['economic_activity_id', 'rate_per_mil', 'tax']]]);

        $this->actingAs($this->citizen, 'counter')
            ->post(route('counter.ica.declarations.store', $this->taxpayer), $this->form())
            ->assertSessionHasNoErrors();
        $draft = Declaration::query()->sole();
        $this->assertSame([DeclarationStatus::DRAFT, FiledVia::COUNTER, $this->citizen->id], [$draft->status, $draft->filed_via, $draft->counter_user_id]);

        $this->actingAs($this->citizen, 'counter')
            ->post(route('counter.ica.declarations.sign', $draft), ['password' => 'not-it', 'accept' => '1'], ['X-Inertia' => 'true'])
            ->assertSessionHas('counter.error', __('exceptions.office.ica_tax.signature_failed'));
        $this->assertSame(DeclarationStatus::DRAFT, $draft->refresh()->status);

        $this->actingAs($this->citizen, 'counter')
            ->post(route('counter.ica.declarations.sign', $draft), ['password' => 'password'])
            ->assertSessionHasErrors('accept');

        $this->actingAs($this->citizen, 'counter')
            ->post(route('counter.ica.declarations.sign', $draft), ['password' => 'password', 'accept' => '1'])
            ->assertRedirect(route('counter.ica.declarations.show', $draft));

        $draft->refresh();
        $this->assertSame(DeclarationStatus::FILED, $draft->status);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{20}$/', $draft->verification_code);
        $signature = DeclarationSignature::query()->sole();
        $this->assertSame(IcaPortal::contentHash($draft), $signature->content_hash);
        $this->assertSame('password', $signature->method);

        $this->actingAs($this->citizen, 'counter')->get(route('counter.ica.declarations.edit', $draft))->assertNotFound();

        $this->actingAs($this->citizen, 'counter')
            ->post(route('counter.ica.declarations.slips.store', $draft))
            ->assertSessionHas('counter.success');
        $slip = PaymentSlip::query()->sole();
        $this->assertSame([PaymentSlipStatus::OPEN, '2025-03-31'], [$slip->status, $slip->expires_on->toDateString()]);

        Pdf::fake();
        $this->actingAs($this->citizen, 'counter')->get(route('counter.ica.declarations.pdf', $draft))->assertOk();
        Pdf::assertRespondedWithPdf(fn ($pdf) => $pdf->contains($this->taxpayer->party->name));
        $this->actingAs($this->citizen, 'counter')->get(route('counter.ica.slips.pdf', $slip))->assertOk();
    }

    public function test_the_counter_cannot_send_staff_only_fields(): void
    {
        $this->represent();

        $this->actingAs($this->citizen, 'counter')
            ->post(route('counter.ica.declarations.store', $this->taxpayer), [
                ...$this->form(),
                'calculation_mode' => 'manual',
                'interest_percentage' => '0',
                'filed_on' => '2024-01-01',
                'taxpayer_id' => TaxpayerFactory::new()->create()->id,
            ])
            ->assertSessionHasErrors(['calculation_mode', 'interest_percentage', 'filed_on', 'taxpayer_id']);

        $this->assertSame(0, Declaration::count());
    }

    public function test_a_withholding_form_is_only_offered_to_agents(): void
    {
        $this->represent();

        $this->actingAs($this->citizen, 'counter')
            ->get(route('counter.ica.declarations.create', $this->taxpayer))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('ica-tax/Form', false)
                ->where('formTypes', fn ($types) => ! collect($types)->contains('value', 'withholding')));
    }

    public function test_the_counter_refuses_inconsistent_income_lines_and_repeated_activities(): void
    {
        $this->represent();
        $url = route('counter.ica.declarations.preview', $this->taxpayer);
        $post = fn (array $changes) => $this->actingAs($this->citizen, 'counter')->postJson($url, array_replace_recursive($this->form(), $changes));

        $post(['amounts' => [9 => '130000000']])
            ->assertJsonValidationErrors(['amounts.9' => 'El renglón 9 no puede ser mayor al renglón 8.']);

        $post(['amounts' => [11 => '100000001']])
            ->assertJsonValidationErrors(['amounts.16' => 'Las deducciones no pueden ser mayores al renglón 10.']);

        $post(['activities' => [1 => ['economic_activity_id' => $this->activity->id, 'income' => '1000']]])
            ->assertJsonValidationErrors(['activities.1.economic_activity_id' => 'La actividad económica está repetida.']);

        $post(['amounts' => [11 => '100000000']])->assertOk();
        $this->assertSame(0, Declaration::count());
    }

    public function test_the_preview_says_when_the_return_is_due(): void
    {
        $this->represent();
        DueDate::query()->create(['form_type' => 'annual', 'fiscal_year' => 2024, 'due_on' => '2025-04-30']);

        $this->actingAs($this->citizen, 'counter')
            ->postJson(route('counter.ica.declarations.preview', $this->taxpayer), $this->form())
            ->assertOk()
            ->assertJsonPath('due_on', '2025-04-30');
    }

    public function test_the_form_sheet_gets_every_line_and_the_taxpayer_data(): void
    {
        $this->represent();

        $this->actingAs($this->citizen, 'counter')
            ->get(route('counter.ica.declarations.create', $this->taxpayer))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('ica-tax/Form', false)
                ->has('sheetLines', 33)
                ->where('sheetLines.0', ['line' => 8, 'label' => FormLine::GROSS_INCOME->label(), 'editable' => true])
                ->where('sheetLines', fn ($lines) => collect($lines)->where('editable', false)->pluck('line')->contains(31)
                    && collect($lines)->firstWhere('line', 10)['editable'] === false
                    && collect($lines)->firstWhere('line', 18)['editable'] === true)
                ->where('taxpayerSheet.identification_number', $this->taxpayer->party->identification_number)
                ->where('taxpayerSheet.name', $this->taxpayer->party->name)
                ->has('taxpayerSheet.establishments'));
    }

    public function test_a_registration_request_is_reviewed_at_the_office(): void
    {
        $party = PartyFactory::new()->linked()->create(['identification_number' => '800555111', 'address' => 'CALLE 1']);

        $this->actingAs($this->citizen, 'counter')
            ->post(route('counter.ica.registration.store'), [
                'identification_number' => '800555111',
                'party' => ['address' => 'OTRA DIRECCION'],
                'regime' => 'ordinary',
                'registered_on' => '2025-02-01',
                'establishment' => ['name' => 'TIENDA'],
                'activities' => [$this->activity->id],
                'role' => 'taxpayer',
                'is_withholding_agent' => true,
            ])
            ->assertSessionHasErrors('is_withholding_agent');

        $this->actingAs($this->citizen, 'counter')
            ->post(route('counter.ica.registration.store'), [
                'identification_number' => '800555111',
                'party' => ['address' => 'OTRA DIRECCION'],
                'regime' => 'ordinary',
                'registered_on' => '2025-02-01',
                'establishment' => ['name' => 'TIENDA'],
                'activities' => [$this->activity->id],
                'role' => 'taxpayer',
            ])
            ->assertRedirect(route('counter.ica.index'));

        $request = RegistrationRequest::query()->sole();
        $this->assertSame([], $request->payload['party'], 'an existing party is never described by the citizen');
        $this->assertSame($party->name, $request->name);

        $this->actingAs($this->citizen, 'counter')
            ->post(route('counter.ica.registration.store'), [
                'identification_number' => '800555111',
                'regime' => 'ordinary',
                'registered_on' => '2025-02-01',
                'establishment' => ['name' => 'TIENDA'],
                'activities' => [$this->activity->id],
                'role' => 'taxpayer',
            ], ['X-Inertia' => 'true'])
            ->assertSessionHas('counter.error', __('exceptions.office.ica_tax.request_pending'));

        $this->actingAs($this->staff, 'office')->get(route('office.treasury.ica_portal.requests'))->assertOk();
        $this->actingAs($this->staff, 'office')
            ->post(route('office.treasury.ica_portal.approve', $request), ['is_withholding_agent' => true])
            ->assertSessionHasNoErrors();

        $taxpayer = Taxpayer::query()->where('party_id', $party->id)->sole();
        $this->assertTrue($taxpayer->is_withholding_agent);
        $this->assertSame('CALLE 1', $party->refresh()->address);
        $this->assertSame(RegistrationRequestStatus::APPROVED, $request->refresh()->status);
        $this->assertSame('registration', Representation::query()->where('taxpayer_id', $taxpayer->id)->sole()->verified_by_method);

        $this->actingAs($this->staff, 'office')
            ->post(route('office.treasury.ica_portal.reject', $request), ['note' => 'Tarde'], ['X-Inertia' => 'true'])
            ->assertSessionHas('office.error', __('exceptions.office.ica_tax.request_reviewed'));
    }

    /**
     * @return array<string, mixed>
     */
    private function newCompanyRegistration(string $regime): array
    {
        return [
            'identification_number' => '900.633.164-0',
            'party' => [
                'identification_type' => 'nit', 'person_type' => 'legal', 'business_name' => 'IDEAL 10 SAS', 'address' => 'CARRERA 20',
                'email' => 'info@ideal10.co', 'mobile_phone' => '3001234567', 'department_code' => '51', 'municipality_code' => '001', 'tax_regime' => $regime,
            ],
            'regime' => 'ordinary',
            'registered_on' => '2025-02-01',
            'establishment' => ['name' => 'SOFTWARE'],
            'activities' => [$this->activity->id],
            'role' => 'taxpayer',
        ];
    }

    public function test_approving_a_new_company_sends_its_nit_without_the_check_digit_and_financieros_regime(): void
    {
        app()->forgetInstance(HttpFactory::class);
        Http::clearResolvedInstance(HttpFactory::class);
        Http::fake(['*terceros-save*' => $this->saved([
            'identification_number' => '900633164', 'document_type' => '31', 'person_type' => 'legal', 'business_name' => 'IDEAL 10 SAS', 'name' => 'IDEAL 10 SAS',
        ], isNew: true)]);

        $this->actingAs($this->citizen, 'counter')
            ->post(route('counter.ica.registration.store'), $this->newCompanyRegistration('49'))
            ->assertRedirect(route('counter.ica.index'));
        $request = RegistrationRequest::query()->sole();
        $this->assertSame('900633164', $request->identification);

        $this->actingAs($this->staff, 'office')
            ->post(route('office.treasury.ica_portal.approve', $request), ['is_withholding_agent' => false, 'is_self_withholder' => false, 'is_large_taxpayer' => false])
            ->assertSessionHasNoErrors();

        Http::assertSent(fn (Request $sent) => str_ends_with($sent->url(), '/api/terceros-save')
            && $sent['identification_number'] === '900633164'
            && $sent['document_type'] === '31'
            && $sent['person_type'] === 'legal'
            && $sent['tax_regime'] === '2');
        $this->assertSame(RegistrationRequestStatus::APPROVED, $request->refresh()->status);
        $this->assertSame('900633164', Taxpayer::query()->whereRelation('party', 'identification_number', '900633164')->sole()->party->identification_number);
    }

    public function test_a_refusal_from_financiero_is_flashed_and_leaves_the_request_pending(): void
    {
        app()->forgetInstance(HttpFactory::class);
        Http::clearResolvedInstance(HttpFactory::class);
        Http::fake(['*terceros-save*' => Http::response(['ok' => false, 'outcome' => null, 'code' => 'data.payload_invalid', 'retryable' => false, 'message' => 'Por favor, completa los campos de Tipo persona, Regimen, Tipo documento y Documento.'], 422)]);

        $this->actingAs($this->citizen, 'counter')->post(route('counter.ica.registration.store'), $this->newCompanyRegistration('2'));
        $request = RegistrationRequest::query()->sole();
        $this->actingAs($this->staff, 'office')
            ->post(route('office.treasury.ica_portal.approve', $request), ['is_withholding_agent' => false], ['X-Inertia' => 'true'])
            ->assertSessionHas('office.error', __('exceptions.office.parties.financiero_rejected', [
                'number' => '900633164',
                'reason' => 'Por favor, completa los campos de Tipo persona, Regimen, Tipo documento y Documento.',
            ]));

        $this->assertSame(RegistrationRequestStatus::PENDING, $request->refresh()->status);
        $this->assertFalse(Taxpayer::query()->whereRelation('party', 'identification_number', '900633164')->exists());
    }

    public function test_a_rejection_needs_a_note(): void
    {
        $request = RegistrationRequest::create([
            'counter_user_id' => $this->citizen->id,
            'identification' => '1',
            'name' => 'X',
            'payload' => ['role' => 'taxpayer'],
            'status' => RegistrationRequestStatus::PENDING,
        ]);

        $this->actingAs($this->staff, 'office')->post(route('office.treasury.ica_portal.reject', $request), [])->assertSessionHasErrors('note');
        $this->actingAs($this->staff, 'office')->post(route('office.treasury.ica_portal.reject', $request), ['note' => 'Sin soportes'])->assertSessionHasNoErrors();

        $this->assertSame(RegistrationRequestStatus::REJECTED, $request->refresh()->status);
    }

    public function test_staff_issue_access_codes_and_revoke_representatives(): void
    {
        $this->actingAs($this->staff, 'office')
            ->post(route('office.treasury.ica_portal.access_codes', $this->taxpayer), ['valid_days' => 7])
            ->assertSessionHas('office.info');
        $first = AccessCode::query()->sole();
        $this->assertTrue($first->expires_at->isSameDay(now()->addDays(7)));

        $this->actingAs($this->staff, 'office')->post(route('office.treasury.ica_portal.access_codes', $this->taxpayer));
        $this->assertFalse($first->refresh()->isUsable(), 'a new code retires the earlier one');

        $representation = $this->represent();
        $this->actingAs($this->staff, 'office')
            ->post(route('office.treasury.ica_portal.revoke', $representation))
            ->assertSessionHasNoErrors();
        $this->assertNotNull($representation->refresh()->revoked_at);
    }

    public function test_the_public_verification_page_masks_the_taxpayer(): void
    {
        $declaration = $this->icaDraft();
        $declaration = app(IcaFilingService::class)->file($declaration, (string) $this->staff->id);

        $this->get(route('counter.ica.verify', ['code' => $declaration->verification_code]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('ica-tax/Verify', false)
                ->where('declaration.number', $declaration->number)
                ->where('declaration.taxpayer_identification', '******456')
                ->where('declaration.is_in_force', true));

        $this->get(route('counter.ica.verify', ['code' => 'not-a-code']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('declaration', null));
    }

    public function test_the_home_page_offers_ica(): void
    {
        $this->get(route('counter.home'))->assertOk()->assertInertia(fn ($page) => $page->where('icaTaxEnabled', true));
    }

    private function represent(): Representation
    {
        return Representation::create([
            'counter_user_id' => $this->citizen->id,
            'taxpayer_id' => $this->taxpayer->id,
            'role' => PortalRole::LEGAL_REPRESENTATIVE,
            'verified_by_method' => 'access_code',
            'approved_by' => (string) $this->staff->id,
            'approved_at' => now(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function form(): array
    {
        return [
            'form_type' => 'annual',
            'fiscal_year' => 2024,
            'activity_type' => 'commercial',
            'calculation_mode' => 'automatic',
            'amounts' => [8 => '120000000', 9 => '20000000', 11 => '5000000', 27 => '50000'],
            'activities' => [['economic_activity_id' => $this->activity->id, 'income' => '95000000']],
        ];
    }
}
