{{--
    Shared CSS of the AMS PDF documents, in the interface palette introduced by
    financiero's App\Pdf\Palette (pastel greens on slate text):

    header fill #d0fae5 · header text #006045 · stripe #f0fdf4 · primary #00bc7d
    border #e2e8f0 · text #1e293b · muted #64748b

    The page margins leave room for the fixed header and footer, which repeat
    on every page (see pdf.document.header / pdf.document.footer). The meta
    tag asks App\Services\Pdf\DomPdfDriver to print "Página X de Y" in the
    footer's right-hand cell.
--}}
<meta name="pdf-page-numbers" content="true">
<style type="text/css">
    @page {
        size: letter portrait;
        margin: 132px 30px 58px 30px;
    }

    body {
        font-family: Helvetica, Arial, sans-serif;
        font-size: 8pt;
        color: #1e293b;
        margin: 0;
    }

    p {
        margin: 0;
    }

    .doc-header {
        position: fixed;
        top: -116px;
        left: 0;
        right: 0;
        height: 100px;
    }

    .doc-header-inline {
        margin-bottom: 12px;
    }

    .doc-header-box {
        border: 1px solid #e2e8f0;
        border-radius: 6px;
        padding: 6px;
    }

    .doc-layout {
        width: 100%;
        border-collapse: collapse;
    }

    .doc-layout td {
        padding: 0;
        vertical-align: middle;
    }

    .doc-logo {
        width: 92px;
        height: 82px;
        text-align: center;
        border-right: 1px solid #e2e8f0;
    }

    .doc-logo img {
        max-width: 80px;
        max-height: 76px;
    }

    .doc-issuer {
        text-align: center;
        padding: 0 8px;
    }

    .doc-issuer-name {
        font-size: 12pt;
        font-weight: bold;
        text-transform: uppercase;
    }

    .doc-issuer-detail {
        font-size: 8pt;
        color: #64748b;
        margin-top: 2px;
    }

    .doc-title {
        font-size: 10.5pt;
        font-weight: bold;
        color: #006045;
        text-transform: uppercase;
        margin-top: 6px;
    }

    .doc-panel-cell {
        width: 196px;
    }

    .doc-panel {
        background: #d0fae5;
        border-radius: 4px;
        padding: 4px 7px;
    }

    .doc-panel table {
        width: 100%;
        border-collapse: collapse;
    }

    .doc-panel td {
        padding: 3px 0;
        vertical-align: middle;
    }

    .doc-panel-label {
        font-size: 6.5pt;
        font-weight: bold;
        color: #006045;
        text-transform: uppercase;
    }

    .doc-panel-value {
        font-size: 9pt;
        font-weight: bold;
        text-align: right;
    }

    .doc-footer {
        position: fixed;
        bottom: -42px;
        left: 0;
        right: 0;
        height: 34px;
        border-top: 1px solid #e2e8f0;
        padding-top: 4px;
        color: #64748b;
        font-size: 6.5pt;
    }

    .doc-footer table {
        width: 100%;
        border-collapse: collapse;
    }

    .doc-footer td {
        padding: 0;
        vertical-align: top;
    }

    .doc-page {
        width: 80px;
    }

    .doc-section {
        font-size: 8.5pt;
        font-weight: bold;
        color: #006045;
        margin: 10px 0 4px 0;
    }

    .doc-fields {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 4px;
    }

    .doc-fields td {
        border: 1px solid #e2e8f0;
        padding: 4px 6px;
        vertical-align: top;
    }

    .doc-label {
        display: block;
        font-size: 6pt;
        font-weight: bold;
        color: #64748b;
        text-transform: uppercase;
        margin-bottom: 1px;
    }

    .doc-value {
        font-size: 8.5pt;
    }

    .doc-summary {
        width: 100%;
        border-collapse: separate;
        border-spacing: 6px 0;
        margin: 4px -6px 6px -6px;
    }

    .doc-summary td {
        border: 1px solid #e2e8f0;
        border-radius: 4px;
        padding: 4px 6px 6px 6px;
        vertical-align: top;
    }

    .doc-summary .doc-value {
        font-size: 10.5pt;
    }

    .doc-emphasis {
        font-weight: bold;
        color: #006045;
    }

    .doc-table {
        width: 100%;
        border-collapse: collapse;
        margin: 2px 0 8px 0;
    }

    .doc-table thead {
        display: table-header-group;
    }

    .doc-table tr {
        page-break-inside: avoid;
    }

    .doc-table th {
        background: #d0fae5;
        color: #006045;
        font-size: 6.5pt;
        font-weight: bold;
        text-align: center;
        vertical-align: middle;
        border: 1px solid #e2e8f0;
        padding: 4px 3px;
    }

    .doc-table td {
        border: 1px solid #e2e8f0;
        padding: 3px 4px;
        font-size: 7pt;
        vertical-align: middle;
    }

    .doc-table tbody tr:nth-child(even) td {
        background: #f0fdf4;
    }

    .doc-table .doc-totals td {
        background: #d0fae5;
        color: #006045;
        font-weight: bold;
    }

    .doc-fields-compact td {
        padding: 2px 6px;
    }

    .doc-money {
        text-align: right;
        white-space: nowrap;
    }

    .doc-center {
        text-align: center;
    }

    .doc-right {
        text-align: right;
    }

    .doc-justify {
        text-align: justify;
    }

    .doc-muted {
        color: #64748b;
    }

    .doc-small {
        font-size: 6.5pt;
    }

    .doc-bold {
        font-weight: bold;
    }

    .doc-note {
        background: #f0fdf4;
        border: 1px solid #e2e8f0;
        border-radius: 4px;
        padding: 6px 8px;
        margin: 6px 0;
    }

    .doc-badge {
        background: #d0fae5;
        color: #006045;
        border-radius: 4px;
        padding: 5px;
        font-weight: bold;
        font-size: 10pt;
        text-align: center;
        text-transform: uppercase;
        margin: 6px 0;
    }

    .doc-signatures {
        width: 100%;
        margin-top: 46px;
        text-align: center;
    }

    .doc-signature {
        display: inline-block;
        width: 220px;
        margin: 0 20px;
        border-top: 1px solid #64748b;
        padding-top: 3px;
        text-align: center;
    }

    .doc-signature-name {
        font-size: 8pt;
        font-weight: bold;
        text-transform: uppercase;
    }

    .doc-signature-position {
        font-size: 7pt;
        color: #64748b;
        text-transform: uppercase;
    }

    .doc-state {
        position: fixed;
        top: 40%;
        left: 0;
        right: 0;
        text-align: center;
        font-size: 3.5cm;
        font-weight: bold;
        color: #ef4444;
        opacity: 0.25;
        text-transform: uppercase;
        transform: rotate(-30deg);
    }

    .doc-page-break {
        page-break-after: always;
    }

    .doc-foot {
        position: absolute;
        bottom: 0;
        left: 0;
        right: 0;
    }

    .doc-cut {
        border-top: 1.5px dashed #64748b;
        margin: 10px 0 4px 0;
    }
</style>
