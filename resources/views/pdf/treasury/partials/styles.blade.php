{{--
    Shared v0.1-style CSS for treasury PDF documents.

    Extracted verbatim from the v0.1 templates (factura_predial, estado_cuenta,
    factura_persuasiva, factura_predial_masiva) so every document keeps the
    original look. Templates may append a small <style> block for their own
    divergent values (e.g. estado_cuenta uses larger fs-2/fs-3 and a taller footer).
--}}
<style type="text/css">
    body {
        font-family: Arial, Helvetica, sans-serif;
    }

    p {
        font-size: 9pt;
        margin: 0;
        margin-bottom: 5px;
        padding: 0;
    }
    .m-0 {
        margin: 0;
    }
    .fi {
        font-style: italic;
    }
    .t-1 {
        color: #E05A10;
    }
    .t-2 {
        color: #03071E;
    }
    .t-3 {
        color: #6D6A75;
    }
    .text-white {
        color: #fff;
    }
    .w10 {
        width: 10%;
    }
    .w15 {
        width: 15%;
    }
    .w33 {
        width: 33.33%;
    }
    .w50 {
        width: 50%;
    }
    .w55 {
        width: 55%;
    }
    .w100 {
        width: 100%;
    }
    .fs-s-1 {
        font-size: 6pt;
    }
    .fs-0 {
        font-size: 7pt;
    }
    .fs-1 {
        font-size: 7pt;
    }
    .fs-2 {
        font-size: 10pt;
    }
    .fs-3 {
        font-size: 10pt;
    }
    .fs-4 {
        font-size: 16pt;
    }
    .fs-5 {
        font-size: 20pt;
    }
    .fw-bold {
        font-weight: bold;
    }
    .fw-semibold {
        font-weight: 500;
    }
    .p-1 {
        padding: 5px 10px;
    }
    .mb-3 {
        margin-bottom: 1rem;
    }
    hr {
        border: 0;
        border-top: 1px solid #CCC;
    }
    h4 {
        margin: 0;
    }
    table {
        margin: 10px 0;
        width: 100%;
        max-width: 600px;
        border: 1px solid #CCC;
        border-spacing: 0;
    }
    table tr td, table tr th {
        padding: 5px 6px;
        font-size: 12px;
        font-weight: normal;
        border: 1px solid #CCC;
    }
    .body-table td {
        text-align: right;
    }
    .border-none {
        border: none;
    }
    .border-dotted {
        border: none;
        border-top: 2px dashed black;
    }
    .bg-primary {
        background: #A5C9FE;
    }
    .bg-dark {
        background: #000;
    }
    .bg-gray {
        background: #ccc;
    }
    .table-active {
        background-color: #CCC;
    }
    .text-center {
        text-align: center;
    }
    .text-right {
        text-align: right;
    }
    .vertical-top {
        vertical-align: top;
    }
    .page-break-after {
        page-break-after: always;
    }
    .margin-break {
        margin-top: 7rem;
    }
    .page-num::before {
        content: 'Página ' counter(page);
    }
    @page {
        margin-top: 120px;
        margin-bottom: 30px;
    }
    footer {
        position: fixed;
        bottom: -30px;
        left: 0px;
        right: 0px;
        height: 30px;
        width: 100vw;
    }
    header {
        position: fixed;
        top: -120px;
        left: 0px;
        right: 0px;
        height: 120px;
        width: 100vw;
    }
    .state {
        top: 50%;
        left: 50%;
        position: fixed;
        font-size: 4cm;
        color: #FF0000;
        opacity: 0.5;
        transform: translate(-50%,-50%);
        z-index: -10;
        text-transform: uppercase;
    }
    .barcode {
        margin-top: 5mm;
        width: 140mm;
        height: 14mm;
    }
</style>
