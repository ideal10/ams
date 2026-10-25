<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        @include('pdf.treasury.partials.styles')
    </head>
    <body>
        @include('pdf.treasury.property-tax.partials.settlement-document-content', [
            'document' => $forgiveness,
            'years' => $forgiveness->years ?? [],
            'title' => 'Prescripción de impuesto predial',
            'number_label' => 'No. Prescripción',
            'amount_label' => 'Total prescrito',
            'property' => $property,
            'latest_record' => $latest_record,
            'main_owner' => $main_owner,
        ])
    </body>
</html>
