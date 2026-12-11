<?php

namespace App;

use App\Http\Middleware\SetUserLocale;
use Illuminate\Support\Facades\File;

/**
 * The JSON translations (lang/{locale}.json) the Admin's `__()` helper in Vue
 * uses (resources/js/admin/lib/i18n.ts). A regional locale without its own
 * file ("es_CO") uses its language's ("es"). Read once per locale and
 * process.
 */
class AdminTranslations
{
    /** @var array<string, array<string, string>> */
    private static array $cache = [];

    /**
     * @return array<string, string>
     */
    public static function for(string $locale): array
    {
        return self::$cache[$locale] ??= self::load($locale)
            ?? self::load(SetUserLocale::language($locale))
            ?? [];
    }

    /**
     * @return array<string, string>|null
     */
    private static function load(string $locale): ?array
    {
        $path = lang_path("{$locale}.json");

        return File::exists($path) ? (json_decode(File::get($path), true) ?: []) : null;
    }
}
