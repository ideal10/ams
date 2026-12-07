{{--
    Persuasive invoice page header — "IPU billing system" variant
    (App\Office\Enums\Treasury\PropertyTax\PersuasiveInvoiceTemplate::IPU_BILLING_SYSTEM).

    A fixed element repeated on every page. The emblem artwork and the
    document-control codes are part of the municipality's approved format
    (ASJA-DA-F-02), so they are static here rather than tenant data.

    Parameters:
    - string|null $header_left_data_uri
    - string|null $header_right_data_uri
--}}
<div class="ipu ipu-page-header">
    {{-- Nested tables instead of a rowspan: dompdf spreads a rowspan cell's height evenly over its rows. --}}
    <table class="ipu-header-table">
        <tr>
            <td class="ipu-header-logo">
                @if($header_left_data_uri)
                    <img src="{{ $header_left_data_uri }}" width="159" height="97" alt="">
                @endif
            </td>
            <td class="ipu-header-nested">
                <table class="ipu-header-table">
                    <tr>
                        <td class="ipu-header-entity">
                            {{ mb_strtoupper(tenant()->name) }}<br>
                            {{ mb_strtoupper($entitySettings->department ?? '') }}<br>
                            <span class="ipu-header-nit">NIT. {{ $entitySettings->identification_number }}</span>
                        </td>
                        <td colspan="2">
                            @if($header_right_data_uri)
                                <img src="{{ $header_right_data_uri }}" width="134" height="58" alt="">
                            @endif
                        </td>
                    </tr>
                    <tr class="ipu-header-row">
                        <td>SECRETARIA FINANCIERA</td>
                        <td class="ipu-header-code" style="width: 16%;">ASJA-DA-F-02</td>
                        <td class="ipu-header-code" style="width: 21.1%;">COD TRD: 120</td>
                    </tr>
                    <tr class="ipu-header-row">
                        <td>SISTEMA DE FACTURACION IPU</td>
                        <td class="ipu-header-code">VERSION: 002</td>
                        <td class="ipu-header-code">FECHA: 21/06/2024</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</div>
