<?php

return [

    'embed_login' => [
        'invalid_token' => 'El enlace de acceso a este módulo no es válido o ya venció. Vuelve a abrir el módulo desde Financiero; si tu sesión expiró, inicia sesión de nuevo.',
    ],

    'treasury' => [
        'property_tax_concept_type' => [
            'property' => 'Predial',
            'fire_department' => 'Bomberil',
            'environmental' => 'Ambiental',
            'street_lighting' => 'Alumbrado',
        ],

        'property_tax_rate_cap_type' => [
            'prev_amount_percentage' => 'Tope de % sobre el monto anterior',
            'prev_amount_percentage_increase' => 'Tope de % de incremento',
            'law44_of_1990' => 'Tope Ley 44 de 1990',
            'law1995_of_2019' => 'Tope Ley 1995 de 2019',
        ],

        'property_tax_rate_setting_divisor' => [
            '100_00' => '%',
            '1000_00' => 'x mil',
        ],

        'property_tax_rate_filter_type' => [
            'stratum_matches' => 'Coincide con el estrato',
            'property_type_matches' => 'Coincide con el tipo de propiedad',
            'economic_destination_matches' => 'Coincide con el destino económico',
            'economic_destination_code_matches' => 'Coincide con el código del destino económico',
            'appraisal_in_fiscal_unit_range' => 'Valor de avalúo en rango de unidad fiscal',
        ],

        'ica_tax_concept_type' => [
            'commercial' => 'Actividades Comerciales',
            'industrial' => 'Actividades Industriales',
            'services' => 'Actividades de Servicios',
            'billboard' => 'Avisos y Tableros',
            'fire_department' => 'Sobretasa Bomberil',
        ],

        'ica_tax_declaration_calculation_mode' => [
            'automatic' => 'Automático',
            'manual' => 'Manual',
        ],
    ],

];
