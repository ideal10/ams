<?php

use App\Private\Enums\Authorization\RoleName;

return [
    /*
    |--------------------------------------------------------------------
    | Embed Default Role
    |--------------------------------------------------------------------
    |
    | Role given to staff users that are created on the fly the first time
    | they open an embedded page from Financiero. Users that already exist
    | keep the roles they have. Defaults to the super admin role, which
    | matches how embedded users behaved before roles existed; set it to a
    | narrower built-in role (or a custom role name) to restrict them.
    |
    */
    'embed_default_role' => env('PRIVATE_EMBED_DEFAULT_ROLE', RoleName::SuperAdmin->value),
];
