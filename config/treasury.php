<?php

return [
    /*
    |--------------------------------------------------------------------
    | Treasury Currency
    |--------------------------------------------------------------------
    |
    | The ISO 4217 currency code used to represent Treasury / Property Tax
    | monetary amounts across the application.
    |
    */
    'currency' => env('TREASURY_CURRENCY', 'COP'),

    /*
    |--------------------------------------------------------------------
    | Currency Subunits
    |--------------------------------------------------------------------
    |
    | The number of decimal places Treasury amounts are stored and
    | transacted with for each supported currency. This intentionally
    | overrides ISO 4217 subunit definitions (COP is a 0-decimal currency
    | per the standard) to match the app's existing decimal(x,2) database
    | columns.
    |
    */
    'currency_subunits' => [
        'COP' => 2,
    ],
];
