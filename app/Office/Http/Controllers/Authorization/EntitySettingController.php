<?php

namespace App\Office\Http\Controllers\Authorization;

use App\Http\Controllers\Controller;
use App\Office\Helpers\Treasury\TreasuryLogoHelper;
use App\Office\Helpers\Treasury\TreasurySignatureHelper;
use App\Office\Models\EntitySetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The entity's own business data: the legal name printed on documents, tax
 * identification, contact details, the debit bank account and the payroll
 * operator, plus the PDF letterhead logo and signature images. Financiero can
 * also set the payroll operator through its API, which accepts the same
 * values. The persuasive invoice layout has its own setting page.
 */
class EntitySettingController extends Controller
{
    /**
     * Upload fields and the file name each one is stored under.
     *
     * @var array<string, string>
     */
    private const IMAGE_FILES = [
        'logo_file' => 'logo',
        'signature_file' => 'signature',
    ];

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
            'logo' => TreasuryLogoHelper::base64ForTenant(),
            'signature' => TreasurySignatureHelper::base64ForTenant(),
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
            'payroll_operator' => ['nullable', 'string', 'max:255'],
            'logo_file' => ['nullable', 'file', 'mimes:png,jpg,jpeg'],
            'signature_file' => ['nullable', 'file', 'mimes:png,jpg,jpeg'],
        ]);

        $settings = EntitySetting::current();
        $settings->fill(collect($validated)->except(array_keys(self::IMAGE_FILES))->all())->save();

        $this->storeUploadedImages($request, $settings);

        return back()->with('office.success', 'Datos de la entidad actualizados.');
    }

    /**
     * Save the optional logo and signature uploads and record which ones were
     * replaced, since a file change does not touch any audited column.
     */
    private function storeUploadedImages(Request $request, EntitySetting $settings): void
    {
        $replaced = [];

        foreach (self::IMAGE_FILES as $field => $name) {
            if ($request->hasFile($field)) {
                $this->storeImage($request->file($field), $name);
                $replaced[] = $name;
            }
        }

        if ($replaced === []) {
            return;
        }

        activity($settings->auditLogName())
            ->performedOn($settings)
            ->event('updated')
            ->withProperties(['images_replaced' => $replaced])
            ->log('updated');
    }

    /**
     * Store the image where TreasuryLogoHelper / TreasurySignatureHelper read
     * it: `private/{name}.{png|jpg}` on the tenant's local disk. Replaces any
     * previous one.
     */
    private function storeImage(UploadedFile $file, string $name): void
    {
        $disk = Storage::disk('local');

        foreach (['png', 'jpg', 'jpeg'] as $extension) {
            $disk->delete("private/{$name}.{$extension}");
        }

        $disk->putFileAs('private', $file, "{$name}.".$file->guessExtension());
    }
}
