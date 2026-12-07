<?php

namespace App\Office\Http\Controllers\Authorization;

use App\Http\Controllers\Controller;
use App\Office\Models\EntitySetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The entity's own business data: the legal name printed on documents, tax
 * identification, contact details and the debit bank account. The persuasive
 * invoice layout has its own setting page, and the payroll operator is set by
 * Financiero, so both are only shown here.
 */
class EntitySettingController extends Controller
{
    public function edit(): Response
    {
        return Inertia::render('authorization/entity-settings/Edit', [
            'settings' => EntitySetting::current()->only([
                'entity',
                'department',
                'identification_type',
                'identification_number',
                'slogan',
                'address',
                'email',
                'website',
                'phone_number',
                'bank_account',
                'payroll_operator',
            ]),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'entity' => ['nullable', 'string', 'max:255'],
            'department' => ['nullable', 'string', 'max:255'],
            'identification_type' => ['nullable', 'string', 'max:50'],
            'identification_number' => ['nullable', 'string', 'max:50'],
            'slogan' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'website' => ['nullable', 'url', 'max:255'],
            'phone_number' => ['nullable', 'string', 'max:50'],
            'bank_account' => ['nullable', 'string', 'max:50'],
        ]);

        $settings = EntitySetting::current();
        $settings->fill($validated)->save();

        return back()->with('office.success', 'Datos de la entidad actualizados.');
    }
}
