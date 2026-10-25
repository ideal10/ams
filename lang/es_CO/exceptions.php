<?php

return [

    'private' => [
        'treasury' => [
            'no_applicable_interest_rate' => 'No se encontró una tasa de interés aplicable para el mes :month del año :year.',
            'no_applicable_statute' => 'No se encontró un estatuto aplicable para la vigencia fiscal :fiscal_year.',
            'multiple_applicable_concepts' => "Se encontraron múltiples tarifas aplicables de tipo ':type' para la vigencia fiscal :fiscal_year.",
            'zero_concept_divisor' => "La tarifa de tipo ':type' tiene un divisor igual a cero.",
            'missing_property_concept' => 'La vigencia fiscal :fiscal_year no tiene una tarifa de tipo predial aplicable ni un valor de respaldo (rate_per_mille).',
            'calculation_years_not_ascending' => 'Las vigencias fiscales a calcular deben estar en orden ascendente y sin repetir (:fiscal_year después de :previous_year).',
            'calculation_mixed_properties' => 'Los registros a calcular (vigencia :fiscal_year) pertenecen a predios distintos.',
            'calculation_previous_year_mismatch' => 'La liquidación previa de la vigencia :fiscal_year corresponde a la vigencia :previous_year, no a la inmediatamente anterior.',

            'property_tax' => [
                'debt_below_minimum' => 'Deuda total (:total) inferior al mínimo requerido (:minimum).',
                'debt_above_maximum' => 'Deuda total (:total) superior al máximo permitido (:maximum).',
                'pending_invoice_overlap' => 'Ya existe una factura pendiente de pago (#:consecutive) que incluye una o más de las vigencias solicitadas.',
                'cannot_annul_paid_invoice' => 'No se puede anular una factura que ya fue pagada.',
                'cannot_annul_invoice_with_open_payment' => 'No se puede anular la factura porque tiene un pago electrónico en proceso.',
                'clearance_with_outstanding_debt' => 'No se puede generar el paz y salvo: el predio tiene deuda pendiente (:total).',
                'cash_receipt_invalid' => 'El recibo de caja no existe o se encuentra anulado.',
                'cash_receipt_already_used' => 'El recibo de caja ya está asociado a otro paz y salvo.',
                'cash_receipt_unverifiable' => 'No fue posible verificar el recibo de caja en este momento. Intente nuevamente.',
                'no_pending_debt' => 'El predio no tiene deuda pendiente.',
                'no_fiscal_years_for_invoice' => 'El estado de cuenta no tiene vigencias seleccionadas para facturar.',
                'no_fiscal_years_for_agreement' => 'El estado de cuenta no tiene vigencias seleccionadas para el acuerdo.',
                'agreement_already_active' => 'El predio ya tiene un acuerdo de pago vigente para las vigencias :years. Anule el anterior si debe generar uno nuevo.',
                'reverse_latest_agreement_payment_first' => 'Solo se puede reversar el último abono vigente del acuerdo; reverse primero los abonos posteriores.',
                'installments_total_mismatch' => 'La suma de las cuotas (:installments_total) no coincide con el total del acuerdo (:agreement_total).',
                'notice_years_empty' => 'No se seleccionó ninguna vigencia fiscal para la factura persuasiva.',
                'notice_years_not_consecutive' => 'Las vigencias fiscales seleccionadas deben ser consecutivas.',
                'forgiveness_years_not_prescribed' => 'Las vigencias :years aún no cumplen los cinco años del artículo 817 del Estatuto Tributario y no pueden prescribirse.',
                'years_not_outstanding' => 'Las vigencias :years no tienen deuda pendiente (ya fueron pagadas, prescritas, exoneradas o declaradas exentas).',
                'notice_years_not_latest' => 'Las vigencias fiscales seleccionadas deben iniciar en la vigencia más reciente con deuda pendiente.',
            ],
        ],
    ],

    'generic' => [
        'private' => 'Ocurrió un error inesperado. Intente nuevamente o comuníquese con soporte.',
        'public' => 'No fue posible completar la operación en este momento. Intente más tarde o comuníquese con la oficina de tesorería.',
    ],

];
