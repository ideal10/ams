<?php

namespace App\Private\Http\Controllers\Treasury\PropertyTax;

use App\Http\Controllers\Controller;
use App\Private\Enums\Treasury\PropertyTax\PersuasiveInvoiceTemplate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PersuasiveInvoiceTemplateSettingController extends Controller
{
    public function edit(): Response
    {
        return Inertia::render('treasury/settings/persuasive-invoice-template/Edit', [
            'template' => tenant()->persuasive_invoice_template,
            'options' => collect(PersuasiveInvoiceTemplate::cases())->map(fn (PersuasiveInvoiceTemplate $case) => [
                'value' => $case->value,
                'label' => $case->label(),
            ]),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'persuasive_invoice_template' => ['nullable', Rule::enum(PersuasiveInvoiceTemplate::class)],
        ]);

        $tenant = tenant();
        $tenant->persuasive_invoice_template = $validated['persuasive_invoice_template'];
        $tenant->save();

        return back()->with('private.success', 'Plantilla de factura persuasiva actualizada.');
    }
}
