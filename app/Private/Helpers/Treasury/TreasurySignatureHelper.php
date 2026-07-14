<?php

namespace App\Private\Helpers\Treasury;

class TreasurySignatureHelper
{
    /**
     * Return a base64 data-URI for the tenant's static signature image, or null if none exists.
     *
     * Place the file at storage/app/private/signature.{png|jpg|jpeg} within the tenant's storage.
     */
    public static function base64ForTenant(): ?string
    {
        $tenantId = tenant()?->id;

        if (! $tenantId) {
            return null;
        }

        $mimes = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg'];

        foreach ($mimes as $ext => $mime) {
            $path = storage_path("app/private/signature.{$ext}");

            if (file_exists($path)) {
                return "data:{$mime};base64,".base64_encode(file_get_contents($path));
            }
        }

        return null;
    }
}
