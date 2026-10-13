<?php

return [

    'embed_login' => [
        'invalid_token' => 'El enlace de acceso a este módulo no es válido o ya venció. Vuelve a abrir el módulo desde Financiero; si tu sesión expiró, inicia sesión de nuevo.',
    ],

    'navigation' => [
        'home' => 'Inicio',
        'invoices' => 'Facturas Liquidación',
        'account_statements' => 'Estados de Cuenta',
        'clearance_certificates' => 'Paz y Salvos',
        'persuasive_invoices' => 'Facturas Persuasivas',
        'agreements' => 'Acuerdos de Pago',
        'authorized_invoices' => 'Facturas Autorizadas',
        'processes' => 'Procesos',
        'persuasive_invoice_generations' => 'Facturación Masiva',
        'mass_account_statement_generations' => 'Cartera',
        'property_data_imports' => 'Importación de Predios',
        'notifications' => 'Notificaciones',
        'settings' => 'Parametrización',
        'statutes' => 'Estatutos',
        'concepts' => 'Tarifas',
        'concept_rate_filters' => 'Filtros de Tarifa',
        'concept_caps' => 'Topes de Tarifa',
        'economic_destinations' => 'Destinos Económicos',
        'property_types' => 'Tipos de Predio',
        'incentive_discounts' => 'Descuentos Incentivos',
        'interest_discounts' => 'Descuentos de Interés',
        'interest_rates' => 'Tasas de Interés',
        'fiscal_units' => 'Unidades Fiscales',
        'persuasive_invoice_template' => 'Plantilla Factura Persuasiva',
        'properties' => 'Predios',
        'payroll_sheets' => 'Planillas de Nómina',
        'administration' => 'Administración',
        'roles' => 'Roles',
        'users' => 'Usuarios',
        'activity_log' => 'Auditoría',
    ],

    'authorization' => [
        'actions' => [
            'access' => 'Acceder a',
            'view' => 'Ver',
            'create' => 'Crear',
            'update' => 'Editar',
            'delete' => 'Eliminar',
            'manage' => 'Administrar',
            'download' => 'Descargar',
            'annul' => 'Anular',
            'regenerate' => 'Regenerar',
            'register_payment' => 'Registrar pago de',
            'reverse_payment' => 'Reversar pago de',
            'assign_roles' => 'Asignar roles a',
        ],

        'resources' => [
            'module' => 'Tesorería',
            'fiscal_units' => 'Unidades fiscales',
            'interest_rates' => 'Tasas de interés',
            'property_types' => 'Tipos de predio',
            'properties' => 'Predios',
            'property_data_imports' => 'Importaciones de predios',
            'invoices' => 'Facturas de liquidación',
            'account_statements' => 'Estados de cuenta',
            'clearance_certificates' => 'Paz y salvos',
            'agreements' => 'Acuerdos de pago',
            'authorized_invoices' => 'Facturas autorizadas',
            'forgiveness' => 'Condonaciones',
            'persuasive_invoices' => 'Facturas persuasivas',
            'persuasive_invoice_generations' => 'Generaciones de facturas persuasivas',
            'mass_account_statement_generations' => 'Generaciones masivas de estados de cuenta',
            'notifications' => 'Notificaciones',
            'assessments' => 'Liquidaciones',
            'statutes' => 'Estatutos',
            'concepts' => 'Conceptos y tarifas',
            'concept_rate_filters' => 'Filtros de tarifa',
            'concept_caps' => 'Topes de tarifa',
            'incentive_discounts' => 'Descuentos por incentivo',
            'interest_discounts' => 'Descuentos de interés',
            'economic_destinations' => 'Destinos económicos',
            'persuasive_invoice_template' => 'Plantilla de factura persuasiva',
            'payroll_sheets' => 'Planillas de nómina',
            'roles' => 'Roles',
            'users' => 'Usuarios',
            'activity_log' => 'Registro de auditoría',
        ],

        'modules' => [
            'treasury' => 'Tesorería',
            'human_resources' => 'Recursos humanos',
            'authorization' => 'Administración',
            'audit' => 'Auditoría',
        ],

        'roles' => [
            'super_admin' => 'Superadministrador',
            'treasurer' => 'Tesorero',
            'billing_clerk' => 'Auxiliar de facturación',
            'auditor' => 'Auditor',
            'human_resources' => 'Recursos humanos',
        ],
    ],

    'treasury' => [
        'property_tax_rate_setting_type' => [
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
    ],

];
