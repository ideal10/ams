<?php

namespace App\Office\Helpers\Treasury;

class TreasuryLogoHelper
{
    /**
     * Return a base64 data-URI for the tenant's logo image, or null if none exists.
     *
     * Place the file at storage/app/private/logo.{png|jpg|jpeg} within the tenant's storage.
     */
    public static function base64ForTenant(): ?string
    {
        $path = self::pathForTenant();

        if ($path === null) {
            return null;
        }

        $mime = str_ends_with($path, '.png') ? 'image/png' : 'image/jpeg';

        return "data:{$mime};base64,".base64_encode(file_get_contents($path));
    }

    /** The file itself, or null if none exists. */
    public static function pathForTenant(): ?string
    {
        if (! tenant()?->id) {
            return null;
        }

        foreach (['png', 'jpg', 'jpeg'] as $extension) {
            $path = storage_path("app/private/logo.{$extension}");

            if (file_exists($path)) {
                return $path;
            }
        }

        return null;
    }
}
