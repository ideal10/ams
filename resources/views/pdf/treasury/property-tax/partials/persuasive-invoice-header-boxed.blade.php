{{--
    Persuasive invoice header — "boxed" variant (App\Office\Enums\Treasury\PropertyTax\PersuasiveInvoiceTemplate::BOXED).

    Parameters:
    - \App\Office\Models\Treasury\PropertyTax\PersuasiveInvoice $invoice
    - string|null $tenant_logo_data_uri
--}}
<table class="header-table">
    <tr>
        <td class="header-logo-cell">
            @if($tenant_logo_data_uri)
                <img src="{{ $tenant_logo_data_uri }}" height="70" width="70" alt="">
            @endif
        </td>
        <td class="header-entity-cell">
            <p class="fw-bold fs-2 m-0">{{ mb_strtoupper($entitySettings->entity ?? '') }}</p>
            <p class="fw-bold fs-2 m-0">{{ mb_strtoupper(tenant()->name) }}</p>
            <p class="m-0" style="font-size:9pt;">NIT. {{ $entitySettings->identification_number }}</p>
        </td>
        <td class="header-invoice-cell">
            <p class="fw-bold fs-2 m-0">FACTURA DE LIQUIDACIÓN</p>
            <p class="fw-bold fs-2 m-0">OFICIAL No. {{ $invoice->consecutive }} - {{ \App\Office\Support\LocalDate::at($invoice->created_at)->year }}</p>
        </td>
    </tr>
</table>
