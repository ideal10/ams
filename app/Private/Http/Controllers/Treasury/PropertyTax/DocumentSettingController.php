<?php

namespace App\Private\Http\Controllers\Treasury\PropertyTax;

use App\Http\Controllers\Controller;
use App\Private\Models\Treasury\PropertyTax\DocumentSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The tenant's property tax document settings: signers, the statute articles
 * documents cite and the invoice barcode prefix and entity code.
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
                'property_tax_article',
                'notification_article',
                'barcode_prefix',
                'barcode_code',
            ]),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'treasurer_name' => ['nullable', 'string', 'max:255'],
            'treasurer_title' => ['nullable', 'string', 'max:255'],
            'clearance_signer_name' => ['nullable', 'string', 'max:255'],
            'clearance_signer_title' => ['nullable', 'string', 'max:255'],
            'property_tax_article' => ['nullable', 'string', 'max:255'],
            'notification_article' => ['nullable', 'string', 'max:255'],
            'barcode_prefix' => ['nullable', 'required_with:barcode_code', 'digits_between:1,20'],
            'barcode_code' => ['nullable', 'required_with:barcode_prefix', 'digits_between:1,30'],
        ]);

        DocumentSetting::current()->fill($validated)->save();

        return back()->with('private.success', 'Parámetros de documentos prediales actualizados.');
    }
}
