<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <style>
        @page {
            size: A4;
            margin: 32mm 15mm 22mm 15mm;
        }

        * { box-sizing: border-box; }

        body {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 9pt;
            color: #03071E;
            margin: 0;
            padding: 0;
        }

        /* Repeating page header via fixed positioning */
        #page-header {
            position: fixed;
            top: -26mm;
            left: 0;
            right: 0;
            height: 24mm;
            border-bottom: 1.5pt solid #E05A10;
            padding-bottom: 4pt;
        }
        #page-header .title {
            font-size: 12pt;
            font-weight: bold;
            color: #E05A10;
            display: block;
        }
        #page-header .subtitle {
            font-size: 7.5pt;
            color: #6D6A75;
            display: block;
        }
        #page-header .header-right {
            float: right;
            text-align: right;
            font-size: 7.5pt;
            color: #6D6A75;
        }

        /* Repeating page footer */
        #page-footer {
            position: fixed;
            bottom: -16mm;
            left: 0;
            right: 0;
            height: 14mm;
            border-top: 0.5pt solid #ddd;
            padding-top: 3pt;
            font-size: 7pt;
            color: #6D6A75;
        }
        #page-footer .footer-left { float: left; }
        #page-footer .footer-right { float: right; }

        /* Meta block using table for two-column layout */
        .meta-table { width: 100%; border-collapse: collapse; margin-bottom: 8pt; }
        .meta-table td { vertical-align: top; width: 50%; padding: 0 6pt 0 0; }
        dl { margin: 0; }
        dt { font-weight: bold; color: #6D6A75; font-size: 7.5pt; }
        dd { margin: 0 0 3pt 0; font-size: 8pt; }

        /* Property info block: owner + area in a bordered box */
        .property-info {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10pt;
            border: 0.5pt solid #ddd;
        }
        .property-info td {
            padding: 3pt 5pt;
            font-size: 7.5pt;
            vertical-align: top;
            border-right: 0.5pt solid #ddd;
        }
        .property-info td:last-child { border-right: none; }
        .property-info .info-label {
            font-weight: bold;
            color: #6D6A75;
            display: block;
            font-size: 7pt;
        }

        .badge {
            display: inline;
            padding: 1pt 4pt;
            border-radius: 2pt;
            font-size: 7pt;
        }
        .badge-success { background: #28a745; color: #fff; }
        .badge-warning { background: #ffc107; color: #03071E; }
        .badge-secondary { background: #6D6A75; color: #fff; }

        /* Assessment tables */
        table.assessment { width: 100%; border-collapse: collapse; margin-top: 10pt; }
        table.assessment thead th {
            background: #E05A10;
            color: #fff;
            padding: 3pt 5pt;
            text-align: left;
            font-size: 7.5pt;
        }
        table.assessment .assessment-meta {
            background: #fff3ee;
            font-size: 7pt;
            color: #6D6A75;
            padding: 2pt 5pt;
            border-bottom: 0.5pt solid #f0c0a0;
        }
        table.assessment tbody td {
            padding: 2.5pt 5pt;
            border-bottom: 0.5pt solid #ddd;
            font-size: 7.5pt;
        }
        table.assessment tfoot td {
            padding: 3pt 5pt;
            font-weight: bold;
            background: #fff3ee;
            border-top: 1pt solid #E05A10;
            font-size: 7.5pt;
        }

        .summary {
            margin-top: 16pt;
            border-top: 1pt solid #ccc;
            padding-top: 8pt;
            text-align: right;
        }
        .grand-total { font-size: 11pt; font-weight: bold; color: #E05A10; }
        .generated-at { font-size: 7pt; color: #6D6A75; }

        .clearfix:after { content: ""; display: table; clear: both; }
    </style>
</head>
<body>
    @include('pdf.treasury.property-tax.partials.invoice-content', [
        'invoice' => $invoice,
        'property' => $property,
        'latest_record' => $latest_record,
        'main_owner' => $main_owner,
    ])
</body>
</html>
