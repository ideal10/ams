{{--
    Persuasive invoice header — "coded header" variant
    (App\Office\Enums\Treasury\PropertyTax\PersuasiveInvoiceTemplate::CODED_HEADER).

    Structurally ported from v0.1's tenant-specific "factura_persuasiva-1"
    layout: a 2-row document-control header box next to the logo/entity
    block. The document-control code/version/date cells are left blank —
    AMS has no native document-control-code concept to fill them with.

    Parameters:
    - \App\Office\Models\Treasury\PropertyTax\PersuasiveInvoice $invoice
    - string|null $tenant_logo_data_uri
--}}
<table class="header-table header-table-coded">
    <tr>
        <td rowspan="2" class="header-logo-cell">
            @if($tenant_logo_data_uri)
                <img src="{{ $tenant_logo_data_uri }}" height="70" width="70" alt="">
            @endif
        </td>
        <td rowspan="2" class="header-entity-cell">
            <p class="fw-bold fs-2 m-0">{{ mb_strtoupper($entitySettings->entity ?? '') }}</p>
            <p class="fw-bold fs-2 m-0">{{ mb_strtoupper(tenant()->name) }}</p>
            <p class="m-0" style="font-size:9pt;">NIT. {{ $entitySettings->identification_number }}</p>
        </td>
        <td class="header-code-cell fw-bold">SECRETARÍA DE HACIENDA</td>
        <td class="header-code-cell"></td>
        <td class="header-code-cell"></td>
    </tr>
    <tr>
        <td class="header-code-cell fw-bold">SISTEMA DE FACTURACIÓN PREDIAL</td>
        <td class="header-code-cell"></td>
        <td class="header-code-cell"></td>
    </tr>
</table>
<table class="title-table">
    <tr>
        <td>FACTURA DE LIQUIDACIÓN OFICIAL No. {{ $invoice->consecutive }} - {{ \App\Office\Support\LocalDate::at($invoice->created_at)->year }}</td>
    </tr>
</table>
