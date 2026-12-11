<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ReordersRecords;
use App\Http\Requests\StoreSupportPhoneRequest;
use App\Http\Requests\UpdateSupportPhoneRequest;
use App\Site\Models\SupportPhone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Contenido → Teléfonos de contacto: the Site's WhatsApp and phone numbers.
 */
class SupportPhoneController extends Controller
{
    use ReordersRecords;

    public function index(): Response
    {
        return Inertia::render('support-phones/Index', [
            'phones' => SupportPhone::ordered()->get()->map(fn (SupportPhone $phone): array => [
                'id' => $phone->id,
                'number' => $phone->formattedNumber(),
                'isWhatsapp' => $phone->isWhatsapp(),
                'active' => $phone->active,
            ]),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('support-phones/Form', ['phone' => null]);
    }

    public function store(StoreSupportPhoneRequest $request): RedirectResponse
    {
        $data = $request->safe()->only(['number', 'type']);
        $data['active'] = $request->boolean('active', true);

        SupportPhone::create($data);

        return to_route('admin.support-phones.index')->with('admin.status', __('Número creado.'));
    }

    public function edit(SupportPhone $supportPhone): Response
    {
        return Inertia::render('support-phones/Form', [
            'phone' => [
                'id' => $supportPhone->id,
                'number' => $supportPhone->formattedNumber(),
                'type' => $supportPhone->type,
                'active' => $supportPhone->active,
            ],
        ]);
    }

    public function update(UpdateSupportPhoneRequest $request, SupportPhone $supportPhone): RedirectResponse
    {
        $data = $request->safe()->only(['number', 'type']);
        $data['active'] = $request->boolean('active', true);

        $supportPhone->update($data);

        return to_route('admin.support-phones.index')->with('admin.status', __('Número actualizado.'));
    }

    public function destroy(SupportPhone $supportPhone): RedirectResponse
    {
        $supportPhone->delete();

        return to_route('admin.support-phones.index')->with('admin.status', __('Número eliminado.'));
    }

    public function toggle(SupportPhone $supportPhone): RedirectResponse
    {
        $supportPhone->update(['active' => ! $supportPhone->active]);

        return to_route('admin.support-phones.index');
    }

    public function reorder(Request $request): RedirectResponse
    {
        $this->saveManualOrder($request, SupportPhone::class);

        return to_route('admin.support-phones.index');
    }
}
