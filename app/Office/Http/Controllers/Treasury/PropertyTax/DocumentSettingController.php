<?php

namespace App\Office\Http\Controllers\Treasury\PropertyTax;

use App\Http\Controllers\Controller;
use App\Office\Enums\Treasury\PropertyTax\PersuasiveInvoiceGenerationMode;
use App\Office\Models\EntitySetting;
use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyOwner;
use App\Office\Models\Treasury\PropertyRecord;
use App\Office\Models\Treasury\PropertyTax\DocumentSetting;
use App\Office\Models\Treasury\PropertyTax\PersuasiveInvoice;
use App\Office\Support\LocalDate;
use App\Office\Support\Money\MoneyFactory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\LaravelPdf\Facades\Pdf;

/**
 * The tenant's property tax document settings: signers, the legal texts
 * persuasive invoices cite, how persuasive invoices are issued and the invoice
 * barcode prefix and entity code.
 */
class DocumentSettingController extends Controller
{
    public function edit(): Response
    {
        $settings = DocumentSetting::current();

        return Inertia::render('treasury/settings/document-settings/Edit', [
            'settings' => [
                ...$settings->only([
                    'treasurer_name',
                    'treasurer_title',
                    'treasurer_title_article',
                    'issuer_uses_treasurer_title',
                    'clearance_signer_name',
                    'clearance_signer_title',
                    'legal_basis_text',
                    'appeal_text',
                    'notification_text',
                    'barcode_prefix',
                    'barcode_code',
                ]),
                'persuasive_invoice_generation_mode' => $settings->persuasiveInvoiceGenerationMode()->value,
            ],
            'generation_modes' => PersuasiveInvoiceGenerationMode::options(),
            'labels' => DocumentSetting::PERSUASIVE_INVOICE_TEXT_LABELS,
            'preview_context' => DocumentSetting::PERSUASIVE_INVOICE_TEXT_CONTEXT,
            'treasurer_title_label' => DocumentSetting::TREASURER_TITLE_LABEL,
            'treasurer_title_articles' => DocumentSetting::TREASURER_TITLE_ARTICLES,
            'tenant_entity' => EntitySetting::current()->entity,
            'tenant_name' => tenant()->name,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            ...$this->persuasiveInvoiceRules(),
            'clearance_signer_name' => ['nullable', 'string', 'max:255'],
            'clearance_signer_title' => ['nullable', 'string', 'max:255'],
            'barcode_prefix' => ['nullable', 'required_with:barcode_code', 'digits_between:1,20'],
            'barcode_code' => ['nullable', 'required_with:barcode_prefix', 'digits_between:1,30'],
            'persuasive_invoice_generation_mode' => ['sometimes', 'required', Rule::enum(PersuasiveInvoiceGenerationMode::class)],
        ]);

        DocumentSetting::current()->fill($validated)->save();

        return back()->with('office.success', 'Parámetros de documentos prediales actualizados.');
    }

    /**
     * A persuasive invoice for a made-up taxpayer, rendered with the given,
     * unsaved, settings the invoice prints (treasurer, opening line and legal
     * texts). Nothing is read from or stored for any taxpayer.
     */
    public function preview(Request $request): HttpResponse
    {
        $rules = $this->persuasiveInvoiceRules();
        $validated = $request->validate($rules);

        $documentSettings = DocumentSetting::current()->fill([
            ...array_fill_keys(array_keys($rules), null),
            ...$validated,
            'issuer_uses_treasurer_title' => $request->boolean('issuer_uses_treasurer_title'),
        ]);

        return Pdf::view('pdf.treasury.property-tax.PersuasiveInvoice', [
            ...$this->sampleInvoiceData(),
            'documentSettings' => $documentSettings,
        ])
            ->driver('dompdf')
            ->name('vista-previa-factura-persuasiva.pdf')
            ->toResponse($request);
    }

    /**
     * Rules of the settings the persuasive invoice prints.
     *
     * @return array<string, list<mixed>>
     */
    private function persuasiveInvoiceRules(): array
    {
        return [
            'treasurer_name' => ['nullable', 'string', 'max:255'],
            'treasurer_title' => ['nullable', 'string', 'max:255'],
            'treasurer_title_article' => ['sometimes', 'required', Rule::in(DocumentSetting::TREASURER_TITLE_ARTICLES)],
            'issuer_uses_treasurer_title' => ['boolean'],
            ...$this->legalTextRules(),
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    private function legalTextRules(): array
    {
        return array_fill_keys(
            array_keys(DocumentSetting::PERSUASIVE_INVOICE_TEXT_LABELS),
            ['nullable', 'string', 'max:1000'],
        );
    }

    /**
     * Made-up invoice, property, record and owner, never read from or written
     * to the database, so the preview shows no taxpayer's data.
     *
     * @return array<string, mixed>
     */
    private function sampleInvoiceData(): array
    {
        $property = (new Property)->forceFill([
            'cadastral_code' => '010000000000000000000000000000',
            'registration_number' => '000-00000',
        ]);
        $record = (new PropertyRecord)->forceFill([
            'fiscal_year' => LocalDate::at()->year,
            'address' => 'CALLE 1 # 1-01 (EJEMPLO)',
            'hectares' => 0,
            'square_meters' => 120,
            'built_area' => 90,
        ]);
        $owner = (new PropertyOwner)->forceFill([
            'fiscal_year' => LocalDate::at()->year,
            'name' => 'CONTRIBUYENTE DE EJEMPLO',
            'identification_number' => '0000000000',
            'is_main' => true,
        ]);
        $invoice = (new PersuasiveInvoice)->forceFill([
            'consecutive' => 0,
            'amount' => MoneyFactory::fromDecimalString('1250000'),
            'years' => [LocalDate::at()->year],
            'due_date' => now(),
            'created_at' => now(),
        ])
            ->setRelation('assessments', collect())
            ->setRelation('generation', null)
            ->setRelation('property', $property);

        return [
            'invoice' => $invoice,
            'property' => $property,
            'latest_record' => $record,
            'main_owner' => $owner,
            'owners' => collect([$owner]),
        ];
    }
}
