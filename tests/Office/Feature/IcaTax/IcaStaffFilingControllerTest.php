<?php

namespace Tests\Office\Feature\IcaTax;

use App\Office\Enums\Authorization\Permission;
use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Enums\Treasury\IcaTax\DeclarationStatus;
use App\Office\Enums\Treasury\IcaTax\PaymentSlipStatus;
use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\IcaTax\Declaration;
use App\Office\Models\Treasury\IcaTax\PaymentSlip;
use App\Office\Navigation\NavigationBuilder;
use Database\Factories\Office\Models\OfficeUserFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Office\Feature\Concerns\MakesIcaTaxSetup;
use Tests\TenantTestCase;

/**
 * Staff filing through the Office pages: a draft from the dense form, filed,
 * a slip issued and paid, each booked in Financiero through
 * api/ica-tax-posting.php; then a void.
 */
class IcaStaffFilingControllerTest extends TenantTestCase
{
    use MakesIcaTaxSetup;

    private OfficeUser $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableTenantFeatures();
        $this->travelTo('2025-03-01 10:00:00');
        $this->financieroBooksIca();

        $this->user = OfficeUserFactory::new()->create(['identification_number' => '1010']);
        $this->setUpIcaTax();
    }

    public function test_a_staff_filing_is_drafted_filed_paid_and_posted(): void
    {
        $this->actingAs($this->user, 'office')
            ->postJson(route('office.treasury.ica_declarations.preview'), $this->form())
            ->assertOk()
            ->assertJsonPath('total', '728000.00');

        $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.ica_declarations.store'), $this->form())
            ->assertSessionHasNoErrors();
        $declaration = Declaration::query()->sole();
        $this->assertSame(DeclarationStatus::DRAFT, $declaration->status);

        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.ica_declarations.edit', $declaration))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('treasury/ica-tax/declarations/Form')->where('declaration.id', $declaration->id));

        $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.ica_declarations.file', $declaration))
            ->assertRedirect(route('office.treasury.ica_declarations.show', $declaration));
        $this->assertSame([DeclarationStatus::FILED, 1], [$declaration->refresh()->status, $declaration->number]);
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/ica-tax-posting') && $request['operation'] === 'accrual' && $request['user_document'] === '1010');

        $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.ica_payment_slips.store', $declaration), ['expires_on' => '2025-03-15'])
            ->assertSessionHasNoErrors();
        $slip = PaymentSlip::query()->sole();

        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.ica_declarations.show', $declaration))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('treasury/ica-tax/declarations/Show')
                ->where('declaration.payment_slips.0.number', $slip->number)
                ->where('outstanding', '728000.00'));

        $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.ica_payment_slips.register_payment', $slip), ['amount' => '728000', 'paid_on' => '2025-03-01', 'reference' => 'BANCO-1'])
            ->assertSessionHasNoErrors();

        $this->assertSame(PaymentSlipStatus::PAID, $slip->refresh()->status);
        $this->assertSame(2, FinancieroPosting::query()->where('status', FinancieroPostingStatus::POSTED)->count());
        Http::assertSent(fn (Request $request) => $request['operation'] === 'receipt'
            && $request['slip']['number'] === $slip->number
            && $request['declaration']['income_code'] !== null
            && $request['user_document'] === '1010');
    }

    public function test_a_filed_declaration_is_corrected_and_voided_from_its_page(): void
    {
        $declaration = $this->icaDraft();
        $this->actingAs($this->user, 'office')->post(route('office.treasury.ica_declarations.file', $declaration));

        $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.ica_declarations.annul', $declaration), [])
            ->assertSessionHasErrors('reason');

        $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.ica_declarations.correct', $declaration))
            ->assertRedirect();
        $correction = Declaration::query()->where('version', 2)->sole();
        $this->assertSame(DeclarationStatus::DRAFT, $correction->status);

        $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.ica_declarations.annul', $declaration), ['reason' => 'Duplicada'])
            ->assertRedirect(route('office.treasury.ica_declarations.show', $declaration));

        $this->assertSame(DeclarationStatus::VOIDED, $declaration->refresh()->status);
        Http::assertSent(fn (Request $request) => $request['operation'] === 'void' && $request['reason'] === 'Duplicada');
    }

    public function test_the_pages_load_and_the_navigation_lists_ica(): void
    {
        foreach (['ica_declarations.index', 'ica_declarations.create', 'ica_taxpayers.index', 'ica_tax_settings.index'] as $name) {
            $this->actingAs($this->user, 'office')->get(route("office.treasury.{$name}"))->assertOk();
        }
        $this->actingAs($this->user, 'office')->get(route('office.treasury.ica_taxpayers.show', $this->taxpayer))->assertOk();

        $group = collect(app(NavigationBuilder::class)->build($this->user, 'office.treasury.invoices.index')['items'])->firstWhere('key', 'ica_tax');
        $this->assertSame(['ica_declarations', 'ica_taxpayers', 'ica_simple_transfers', 'ica_portal', 'ica_reports', 'divider', 'ica_tax_settings'], array_column($group['children'], 'key'));
    }

    public function test_viewing_does_not_allow_filing(): void
    {
        $viewer = OfficeUserFactory::new()->withPermissions(Permission::TreasuryAccess, Permission::IcaDeclarationsView)->create();
        $declaration = $this->icaDraft();

        $this->actingAs($viewer, 'office')->get(route('office.treasury.ica_declarations.show', $declaration))->assertOk();
        $this->actingAs($viewer, 'office')->post(route('office.treasury.ica_declarations.file', $declaration))->assertForbidden();

        $this->assertSame(DeclarationStatus::DRAFT, $declaration->refresh()->status);
        Http::assertNothingSent();
    }

    /**
     * The dense form as the entry page posts it: income 120 M, 20 M outside,
     * 5 M returns, 95 M at 7 per mil, 50,000 withheld.
     *
     * @return array<string, mixed>
     */
    private function form(): array
    {
        return [
            'taxpayer_id' => $this->taxpayer->id,
            'form_type' => 'annual',
            'fiscal_year' => 2024,
            'activity_type' => 'commercial',
            'calculation_mode' => 'automatic',
            'filed_on' => '2025-03-01',
            'amounts' => [8 => '120000000', 9 => '20000000', 11 => '5000000', 27 => '50000'],
            'activities' => [['economic_activity_id' => $this->activity->id, 'income' => '95000000']],
        ];
    }
}
