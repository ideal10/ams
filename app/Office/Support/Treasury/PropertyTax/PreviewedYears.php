<?php

namespace App\Office\Support\Treasury\PropertyTax;

use Illuminate\Http\Request;

/**
 * The fiscal years ticked on a page that previews a document, which asks again
 * for its amounts when they change (`useAmountsPreview` in the frontend).
 */
class PreviewedYears
{
    /**
     * @param  array<int>  $default  the years ticked when the page opens
     * @return array<int>
     */
    public static function from(Request $request, array $default = []): array
    {
        if (! $request->has('preview_years')) {
            return array_values($default);
        }

        return array_map(intval(...), array_values(array_filter(explode(',', (string) $request->input('preview_years')))));
    }
}
