{{--
    Page geometry and styles for the "IPU billing system" persuasive invoice
    variant (App\Private\Enums\Treasury\PropertyTax\PersuasiveInvoiceTemplate::IPU_BILLING_SYSTEM),
    ported from the municipality's "MODELO FACTURA IPU" Word format.

    Letter paper; the document-control header and the sign-off/address footer
    are fixed elements living in the page margins so they repeat on every
    page, like the Word page header/footer they come from. Everything is
    scoped under .ipu because the shared treasury styles target bare tags.

    The Word format is set in Arial Narrow, which dompdf does not ship; the
    bundled Nimbus Sans Narrow (resources/fonts) has the same metrics, so the
    text wraps and paginates as it does in Word. App\Services\Pdf\DomPdfDriver
    lets dompdf read and register it.

    dompdf multiplies line-height by the font's own height (ascent, descent
    and line gap, about 1.27em for this font) rather than by its size, so
    line-height: 0.95 gives Word's single spacing (about 1.2em).
--}}
@php
    $narrowFontPath = static fn (string $style): string => resource_path("fonts/nimbus-sans-narrow/NimbusSansNarrow-{$style}.ttf");
@endphp
<style type="text/css">
    @font-face {
        font-family: 'Nimbus Sans Narrow';
        font-style: normal;
        font-weight: normal;
        src: url('{{ $narrowFontPath('Regular') }}') format('truetype');
    }
    @font-face {
        font-family: 'Nimbus Sans Narrow';
        font-style: normal;
        font-weight: bold;
        src: url('{{ $narrowFontPath('Bold') }}') format('truetype');
    }
    @font-face {
        font-family: 'Nimbus Sans Narrow';
        font-style: italic;
        font-weight: normal;
        src: url('{{ $narrowFontPath('Oblique') }}') format('truetype');
    }
    @font-face {
        font-family: 'Nimbus Sans Narrow';
        font-style: italic;
        font-weight: bold;
        src: url('{{ $narrowFontPath('BoldOblique') }}') format('truetype');
    }
    @page {
        size: letter portrait;
        margin: 1.66in 0.25in 1.05in 0.25in;
    }
    body {
        margin: 0;
    }
    .ipu, .ipu p, .ipu td, .ipu th {
        font-family: 'Nimbus Sans Narrow', 'Arial Narrow', Helvetica, sans-serif;
        color: #000;
    }
    .ipu p {
        font-size: 10pt;
        line-height: 0.92;
        margin: 0;
    }
    .ipu table {
        max-width: none;
        margin: 0;
        border: none;
        border-collapse: collapse;
    }
    .ipu table tr td, .ipu table tr th {
        border: 0.5pt solid #000;
    }

    .ipu-page-header {
        position: fixed;
        top: -1.3in;
        left: 0.63in;
        width: 6.74in;
    }
    .ipu-header-table {
        width: 6.74in;
    }
    .ipu-header-table td {
        padding: 0;
        text-align: center;
        vertical-align: middle;
        font-weight: bold;
        font-size: 11pt;
        line-height: 1;
    }
    .ipu-header-table img {
        display: block;
        margin: 0 auto;
    }
    .ipu-header-table .ipu-header-logo img {
        margin: 0;
    }
    .ipu-header-table .ipu-header-row td {
        height: 0.19in;
    }
    .ipu-header-table .ipu-header-logo {
        width: 28.4%;
        border-right: none !important;
    }
    .ipu-header-table .ipu-header-nested {
        border: none !important;
    }
    .ipu-header-table .ipu-header-nested table {
        width: 100%;
    }
    .ipu-header-table .ipu-header-entity {
        width: 62.9%;
        height: 0.74in;
        font-size: 10pt;
        color: #262626;
    }
    .ipu-header-table .ipu-header-entity .ipu-header-nit {
        font-size: 8pt;
    }
    .ipu-header-table .ipu-header-code {
        font-size: 6pt;
        font-weight: normal;
        text-align: left;
        padding: 0 0 0 5pt;
    }

    .ipu-page-footer {
        position: fixed;
        bottom: -0.82in;
        left: 0;
        width: 8in;
        height: 0.8in;
    }
    .ipu-signoff-table {
        width: 5.26in;
        margin: 0 0 0 1.34in !important;
    }
    .ipu-signoff-table td, .ipu-signoff-table th {
        font-size: 5pt;
        font-weight: normal;
        padding: 0 5pt;
        line-height: 0.95;
        text-align: left;
    }
    .ipu-signoff-table th {
        background: #D9D9D9;
        text-align: center;
        padding: 1.5pt 5pt;
    }
    .ipu p.ipu-footer-address {
        font-size: 8pt;
        text-align: center;
        line-height: 0.95;
    }
    .ipu p.ipu-footer-links {
        text-align: left;
        padding-left: 1.91in;
    }
    .ipu-footer-address .ipu-link {
        color: #0000FF;
        text-decoration: underline;
    }

    .ipu-text {
        padding: 0 0.375in 0 0.34in;
    }
    .ipu p.ipu-title {
        text-align: center;
        font-weight: bold;
    }
    .ipu p.ipu-centered {
        text-align: center;
    }
    /*
     * Half the Word format's empty-line gaps (and line-height 0.92 instead of
     * 0.95 on paragraphs) so the Word sample's data (one owner, six years)
     * fits on one page; PersuasiveInvoiceTemplateRenderingTest pins this.
     */
    .ipu-gap {
        height: 6pt;
    }

    .ipu-liquidation-table {
        width: 8in;
        table-layout: fixed;
    }
    .ipu-liquidation-table + .ipu-liquidation-table {
        margin-top: -0.5pt !important;
    }
    .ipu-liquidation-table td, .ipu-liquidation-table th {
        font-size: 10pt;
        padding: 0 5pt;
        text-align: left;
        vertical-align: top;
        line-height: 0.95;
    }
    .ipu-liquidation-table th {
        font-size: 10pt;
        font-weight: bold;
        text-align: center;
        vertical-align: middle;
    }
    .ipu-liquidation-table th small {
        font-size: 8pt;
    }
    .ipu-liquidation-table td.ipu-amount, .ipu-liquidation-table th.ipu-amount {
        font-size: 10pt;
        white-space: nowrap;
        padding: 2.1pt 3pt;
    }
    .ipu-amounts-compact td.ipu-amount {
        font-size: 8pt;
        padding: 2.1pt 2pt;
    }
    .ipu-liquidation-table .ipu-indented {
        padding-left: 0.9in;
    }

    .ipu-signature {
        height: 0.5in;
        text-align: center;
    }
    .ipu p.ipu-legal-note {
        font-size: 8pt;
        text-align: center;
    }
</style>
