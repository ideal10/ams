<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Features forced off
    |--------------------------------------------------------------------------
    |
    | Values of `App\Enums\TenantFeature` turned off for every tenant, whatever
    | was stored for it. A kill switch for a feature that misbehaves after it
    | was turned on.
    |
    */

    'force_off' => array_values(array_filter(array_map('trim', explode(',', (string) env('FEATURES_FORCE_OFF', ''))))),

];
