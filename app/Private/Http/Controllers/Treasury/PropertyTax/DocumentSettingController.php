<?php

namespace App\Private\Http\Controllers\Treasury\PropertyTax;

use App\Http\Controllers\Controller;
use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyOwner;
use App\Private\Models\Treasury\PropertyRecord;
use App\Private\Models\Treasury\PropertyTax\DocumentSetting;
use App\Private\Models\Treasury\PropertyTax\PersuasiveInvoice;
use App\Private\Support\Money\MoneyFactory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\LaravelPdf\Facades\Pdf;

/**
 * The tenant's property tax document settings: signers, the legal texts
 * persuasive invoices cite and the invoice barcode prefix and entity code.
 */
class DocumentSettingController extends Controller
{
    public function edit(): Response
    {
        return Inertia::render('treasury/settings/document-settings/Edit', [
            'settings' => DocumentSetting::current()->only([
                'treasurer_name',
                'treasurer_title',
                'clearance_signer_name',
                'clearance_signer_title',
                'legal_basis_text',
                'appeal_text',
                'notification_text',
                'barcode_prefix',
                'barcode_code',
            ]),
            'labels' => DocumentSetting::PERSUASIVE_INVOICE_TEXT_LABELS,
            'preview_context' => DocumentSetting::PERSUASIVE_INVOICE_TEXT_CONTEXT,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'treasurer_name' => ['nullable', 'string', 'max:255'],
            'treasurer_title' => ['nullable', 'string', 'max:255'],
            'clearance_signer_name' => ['nullable', 'string', 'max:255'],
            'clearance_signer_title' => ['nullable', 'string', 'max:255'],
            ...$this->legalTextRules(),
            'barcode_prefix' => ['nullable', 'required_with:barcode_code', 'digits_between:1,20'],
            'barcode_code' => ['nullable', 'required_with:barcode_prefix', 'digits_between:1,30'],
        ]);

        DocumentSetting::current()->fill($validated)->save();

        return back()->with('private.success', 'Parámetros de documentos prediales actualizados.');
    }

    /**
     * A persuasive invoice for a made-up taxpayer, rendered with the given,
     * unsaved, legal texts. Nothing is read from or stored for any taxpayer.
     */
    public function preview(Request $request): HttpResponse
    {
        $validated = $request->validate($this->legalTextRules());

        $documentSettings = DocumentSetting::current()->fill([
            'legal_basis_text' => $validated['legal_basis_text'] ?? null,
            'appeal_text' => $validated['appeal_text'] ?? null,
            'notification_text' => $validated['notification_text'] ?? null,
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
            'fiscal_year' => now()->year,
            'address' => 'CALLE 1 # 1-01 (EJEMPLO)',
            'hectares' => 0,
            'square_meters' => 120,
            'built_area' => 90,
        ]);
        $owner = (new PropertyOwner)->forceFill([
            'fiscal_year' => now()->year,
            'name' => 'CONTRIBUYENTE DE EJEMPLO',
            'identification_number' => '0000000000',
            'is_main' => true,
        ]);
        $invoice = (new PersuasiveInvoice)->forceFill([
            'consecutive' => 0,
            'amount' => MoneyFactory::fromDecimalString('1250000'),
            'years' => [now()->year],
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
