<?php

namespace App\Office\Http\Controllers\Treasury\PropertyTax;

use App\Http\Controllers\Controller;
use App\Office\Enums\Treasury\PropertyTax\PersuasiveInvoiceTemplate;
use App\Office\Models\EntitySetting;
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
            'template' => EntitySetting::current()->persuasive_invoice_template,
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

        $settings = EntitySetting::current();
        $settings->persuasive_invoice_template = $validated['persuasive_invoice_template'];
        $settings->save();

        return back()->with('office.success', 'Plantilla de factura persuasiva actualizada.');
    }
}
