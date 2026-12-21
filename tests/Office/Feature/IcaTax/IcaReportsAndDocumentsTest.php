<?php

namespace Tests\Office\Feature\IcaTax;

use App\Office\Enums\Authorization\Permission;
use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\IcaTax\PaymentSlip;
use App\Office\Services\Treasury\IcaTax\IcaFilingService;
use App\Office\Services\Treasury\IcaTax\PaymentSlipService;
use Database\Factories\Office\Models\OfficeUserFactory;
use Database\Factories\Office\Models\Parties\PartyFactory;
use Database\Factories\Office\Models\Treasury\IcaTax\TaxpayerFactory;
use Spatie\LaravelPdf\Facades\Pdf;
use Spatie\LaravelPdf\PdfBuilder;
use Tests\Office\Feature\Concerns\MakesIcaTaxSetup;
use Tests\TenantTestCase;

/**
 * The ICA reports (non-filers, returns that still owe, income by activity)
 * and the declaration and slip PDFs, in the kit and in the classic look.
 */
class IcaReportsAndDocumentsTest extends TenantTestCase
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

    public function test_the_reports_list_non_filers_late_payers_and_income_by_activity(): void
    {
        $declaration = app(IcaFilingService::class)->file($this->icaDraft(), (string) $this->user->id);
        $silent = TaxpayerFactory::new()->create([
            'party_id' => PartyFactory::new()->create(['identification_number' => '700700700'])->id,
            'registered_on' => '2023-05-01',
        ]);

        $this->actingAs($this->user, 'office')->get(route('office.treasury.ica_reports.index'))->assertOk();

        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.ica_reports.non_filers', ['year' => 2024]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('treasury/ica-tax/reports/Index')
                ->where('report', 'non_filers')
                ->where('rows', fn ($rows) => collect($rows)->pluck('id')->all() === [$silent->id]));

        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.ica_reports.late_payers', ['year' => 2024]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('rows.0.id', $declaration->id)->where('rows.0.owed', '728000.00'));

        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.ica_reports.income_by_activity', ['year' => 2024]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('rows.0.code', '4711')->where('rows.0.taxpayers', 1)->where('rows.0.income', '95000000.00'));

        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.ica_reports.non_filers', ['year' => 1990]))
            ->assertSessionHasErrors('year');
    }

    public function test_reports_need_their_permission(): void
    {
        $viewer = OfficeUserFactory::new()->withPermissions(Permission::TreasuryAccess, Permission::IcaDeclarationsView)->create();

        $this->actingAs($viewer, 'office')->get(route('office.treasury.ica_reports.index'))->assertForbidden();
    }

    public function test_the_declaration_and_slip_pdfs_render(): void
    {
        $declaration = app(IcaFilingService::class)->file($this->icaDraft(), (string) $this->user->id);
        $slip = app(PaymentSlipService::class)->issue($declaration, now()->addDays(10), (string) $this->user->id);

        Pdf::fake();

        $this->actingAs($this->user, 'office')->get(route('office.treasury.ica_declarations.download', $declaration))->assertOk();
        Pdf::assertRespondedWithPdf(fn (PdfBuilder $pdf) => $pdf->contains('Liquidación privada'));

        $this->actingAs($this->user, 'office')->get(route('office.treasury.ica_payment_slips.download', $slip))->assertOk();
        Pdf::assertRespondedWithPdf(fn (PdfBuilder $pdf) => $pdf->contains((string) $slip->number) && $pdf->contains('$728.000'));
    }

    public function test_an_imported_receipt_without_a_number_has_no_pdf(): void
    {
        $declaration = app(IcaFilingService::class)->file($this->icaDraft(), (string) $this->user->id);
        $slip = app(PaymentSlipService::class)->issue($declaration, now()->addDays(10), (string) $this->user->id);
        PaymentSlip::query()->whereKey($slip->id)->update(['number' => null]);

        $this->actingAs($this->user, 'office')->get(route('office.treasury.ica_payment_slips.download', $slip))->assertNotFound();
    }
}
