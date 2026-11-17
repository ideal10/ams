{{--
    Persuasive invoice page footer — "IPU billing system" variant
    (App\Private\Enums\Treasury\PropertyTax\PersuasiveInvoiceTemplate::IPU_BILLING_SYSTEM).

    A fixed element repeated on every page: the Proyectó/Revisó/Aprobó
    sign-off table plus the municipality's contact lines. "Proyectó" stays
    blank — AMS keeps no record of who drafted the document. The approver is
    the treasurer who signs the act.

    Parameters:
    - array{art_predial: string|null, art_notificacion: string|null, treasurer_name: string|null} $financiero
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
            <td></td>
            <td></td>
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
            <td>{{ mb_convert_case($financiero['treasurer_name'] ?? '', MB_CASE_TITLE) }}</td>
            <td>Secretaria Financiera</td>
            <td></td>
        </tr>
    </table>
    <div style="height: 4.5pt;"></div>
    <p class="ipu-footer-address">{{ tenant()->address }}{!! str_repeat('&#160;', 10) !!}Código Postal: 504041</p>
    <p class="ipu-footer-address ipu-footer-links">
        URL: <span class="ipu-link">{{ trim(preg_replace('#^https?://#i', '', tenant()->website ?? ''), '/') }}</span>{!! str_repeat('&#160;', 7) !!}
        E-mail: <span class="ipu-link">{{ tenant()->email }}</span>
    </p>
</div>
