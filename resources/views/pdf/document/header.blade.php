{{--
    Document header, in financiero's TransferCertificatePdf layout: a rounded
    box with the logo, the issuing entity (name, NIT, entity) and the document
    title, and a pastel panel of label/value rows on the right.

    Fixed by default, so it repeats on every page; pass inline => true for
    documents stacked in one PDF (bundles), where each needs its own header.

    Parameters:
    - string $title                       Document title.
    - array<string, string|int|null> $panel  Ordered label => value rows.
    - bool|null $inline                   Render in the flow instead of fixed.
    - string|null $logo_data_uri          Pre-resolved logo (defaults to TreasuryLogoHelper).
--}}
@php
    $issuer = \App\Services\Pdf\DocumentIssuer::current();
    $logo = $logo_data_uri ?? \App\Private\Helpers\Treasury\TreasuryLogoHelper::base64ForTenant();
@endphp
<div class="{{ ($inline ?? false) ? 'doc-header-inline' : 'doc-header' }}">
    <div class="doc-header-box">
        <table class="doc-layout">
            <tr>
                <td class="doc-logo">
                    @if($logo)
                        <img src="{{ $logo }}" alt="">
                    @endif
                </td>
                <td class="doc-issuer">
                    <p class="doc-issuer-name">{{ $issuer->name }}</p>
                    <p class="doc-issuer-detail">NIT: {{ $issuer->taxId }}</p>
                    @if($issuer->entity !== '')
                        <p class="doc-issuer-detail">{{ $issuer->entity }}</p>
                    @endif
                    <p class="doc-title">{{ $title }}</p>
                </td>
                <td class="doc-panel-cell">
                    <div class="doc-panel">
                        <table>
                            @foreach($panel as $label => $value)
                                <tr>
                                    <td class="doc-panel-label">{{ $label }}</td>
                                    <td class="doc-panel-value">{{ $value }}</td>
                                </tr>
                            @endforeach
                        </table>
                    </div>
                </td>
            </tr>
        </table>
    </div>
</div>
