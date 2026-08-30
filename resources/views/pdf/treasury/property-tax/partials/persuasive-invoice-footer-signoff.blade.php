{{--
    Persuasive invoice footer — "coded header" variant: signature block plus
    a Proyectó/Revisó/Aprobó sign-off table, structurally ported from v0.1's
    tenant-specific "factura_persuasiva-1" layout. Name/role cells are left
    blank — AMS has no native reviewer/approver record for this document.

    Parameters:
    - array{art_predial: string|null, art_notificacion: string|null, treasurer_name: string|null} $financiero
    - string|null $signature_data_uri
--}}
@include('pdf.treasury.property-tax.partials.persuasive-invoice-footer-signature', [
    'financiero' => $financiero,
    'signature_data_uri' => $signature_data_uri,
])

<table class="signoff-table">
    <thead>
        <tr class="bg-gray fw-bold text-center">
            <th style="width: 40%;">Nombres y apellidos completos</th>
            <th style="width: 30%;">Cargo</th>
            <th style="width: 30%;">Firma</th>
        </tr>
    </thead>
    <tbody>
        <tr>
            <td><span class="fw-bold">Proyectó:</span></td>
            <td></td>
            <td></td>
        </tr>
        <tr>
            <td><span class="fw-bold">Revisó:</span></td>
            <td></td>
            <td></td>
        </tr>
        <tr>
            <td><span class="fw-bold">Aprobó:</span></td>
            <td></td>
            <td></td>
        </tr>
    </tbody>
</table>
