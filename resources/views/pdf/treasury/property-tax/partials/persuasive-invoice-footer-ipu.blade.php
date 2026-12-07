{{--
    Persuasive invoice page footer — "IPU billing system" variant
    (App\Office\Enums\Treasury\PropertyTax\PersuasiveInvoiceTemplate::IPU_BILLING_SYSTEM).

    A fixed element repeated on every page: the Proyectó/Revisó/Aprobó
    sign-off table plus the municipality's contact lines. The signers are San
    Juan de Arama's, as literal text of the approved format — AMS keeps no
    record of who drafted, reviewed or approved the document.

    Parameters:
    - \App\Office\Models\Treasury\PropertyTax\DocumentSetting $documentSettings
--}}
<div class="ipu ipu-page-footer">
    <table class="ipu-signoff-table">
        <tr>
            <th colspan="2" style="width: 42.7%;">Nombres y apellidos completos</th>
            <th style="width: 37.5%;">Cargo</th>
            <th style="width: 19.8%;">Firma</th>
        </tr>
        <tr>
            <td style="width: 9%;">Proyecto</td>
            <td>Adriana María Rodriguez P.</td>
            <td>O.P.S No 116 de 2026</td>
            <td></td>
        </tr>
        <tr>
            <td>Revisó</td>
            <td>Diego Andrés Aguilar</td>
            <td>Asesor Tributario</td>
            <td></td>
        </tr>
        <tr>
            <td>Aprobó</td>
            <td>Diana Milena Celis Hernández</td>
            <td>Secretaria Financiera</td>
            <td></td>
        </tr>
    </table>
    <div style="height: 4.5pt;"></div>
    <p class="ipu-footer-address">{{ $entitySettings->address }}{!! str_repeat('&#160;', 10) !!}Código Postal: 504041</p>
    <p class="ipu-footer-address ipu-footer-links">
        URL: <span class="ipu-link">{{ trim(preg_replace('#^https?://#i', '', $entitySettings->website ?? ''), '/') }}</span>{!! str_repeat('&#160;', 7) !!}
        E-mail: <span class="ipu-link">{{ $entitySettings->email }}</span>
    </p>
</div>
