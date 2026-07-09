@php
    use App\Private\Helpers\Treasury\SpanishNumberToWords;
    use App\Private\Helpers\Treasury\TreasurySignatureHelper;

    $assessments = $invoice->assessments->sortByDesc('fiscal_year')->values();

    $grandTotal = (float) $invoice->amount;
    $debtInWords = SpanishNumberToWords::spellPesos($grandTotal);
    $formalDate = SpanishNumberToWords::formalDate($invoice->created_at);
    $invoiceYear = $invoice->created_at->year;

    $tenantImagePath = '';

    if (strstr((string) tenant()->imagen, 'tenants')) {
        $tenantImagePath = url('storage/'.tenant()->imagen);
    } elseif (tenant()->imagen) {
        $tenantImagePath = 'data:image/png;base64,'.tenant()->imagen;
    }

    $zone = str_starts_with($property->cadastral_code ?? '', '00') ? 'Rural' : 'Urbana';
    $financiero = $financiero ?? ['art_predial' => null, 'art_notificacion' => null, 'treasurer_name' => null];

    $signatureDataUri = TreasurySignatureHelper::base64ForTenant();
@endphp

<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        @include('pdf.treasury.partials.styles')
        <style type="text/css">
            p {
                text-align: justify;
            }
            .page-num::before {
                content: none;
            }
        </style>
    </head>
    <body>
        @include('pdf.treasury.property-tax.partials.persuasive-notice-footer')

        @if($invoice->deleted_at)
            <div class="state">anulado</div>
        @endif

        <main>
            <div>
                {{-- Header: logo + entity name --}}
                <table>
                    <tr>
                        <td class="w33 text-center">
                            @if($tenantImagePath)
                                <img src="{{ $tenantImagePath }}" height="80" width="80" alt="">
                            @endif
                        </td>
                        <td class="w33 text-center">
                            <p class="fs-2 fw-bold">{{ mb_strtoupper(tenant()->entity ?? '') }}</p>
                            <p class="fs-2 fw-bold">{{ mb_strtoupper(tenant()->name) }}</p>
                            <p>NIT. {{ tenant()->identification_number }}</p>
                        </td>
                        <td class="w33 text-center">
                            <p class="fs-2 fw-bold">FACTURA DE LIQUIDACIÓN OFICIAL No. {{ $invoice->consecutive }} - {{ $invoiceYear }}</p>
                        </td>
                    </tr>
                </table>

                <table class="border-none">
                    <tr>
                        <td colspan="10" class="border-none fw-bold text-center fs-2">
                            MEDIANTE LA CUAL SE DETERMINA Y LIQUIDA EL IMPUESTO PREDIAL UNIFICADO
                            Y SUS SOBRETASAS A TRAVÉS DEL SISTEMA DE FACTURACIÓN
                            {{ mb_strtoupper(tenant()->name) }}
                        </td>
                    </tr>
                    <tr>
                        <td colspan="10" class="border-none">
                            <p>
                                La Secretaría de Hacienda del {{ tenant()->name }}, en uso de sus facultades legales y reglamentarias, especialmente las conferidas en el Art.66 Ley 383 de 1997; Art.59 Ley 788 de 2002; artículo 69 de la Ley 1111 de 2006, modificado por el artículo 58 de la Ley 1430 de 2010, posteriormente modificada por el artículo 354 de la Ley 1819 de 2016{{ $financiero['art_predial'] ? ' y '.$financiero['art_predial'] : '' }} profiere el presente acto de liquidación del Impuesto Predial Unificado, tasas y sobretasas, con relación al predio identificado con cédula catastral No.{{ $property->cadastral_code }} denominado y/o ubicado en {{ $latest_record?->address }} zona {{ $zone }}, del {{ tenant()->name }}, y con cargo al contribuyente {{ $main_owner?->name }} identificado con la C.C./Nit. No. {{ $main_owner?->identification_number }} y/o actual propietario o poseedor del predio referido, deuda que equivale a la suma de {{ $debtInWords }} M/CTE (${{ number_format($grandTotal, 2, ',', '.') }}), discriminados en los siguientes periodos gravables y conceptos que permiten calcular el monto de la obligación, así:
                            </p>
                        </td>
                    </tr>
                </table>

                @if(isset($owners) && count($owners) > 1)
                    <table>
                        <tr>
                            <td colspan="2" class="text-center fw-bold bg-gray">
                                Propietarios
                            </td>
                        </tr>
                        <tr>
                            <th class="fw-bold">Identificación</th>
                            <th class="fw-bold">Nombres y apellidos</th>
                        </tr>
                        @foreach($owners as $owner)
                            <tr>
                                <td>{{ $owner->identification_number }}</td>
                                <td>{{ $owner->name }}</td>
                            </tr>
                        @endforeach
                    </table>
                @endif

                {{-- Property detail table: matches docx layout --}}
                <table>
                    <tr>
                        <td colspan="2" class="fw-bold fs-1 bg-primary text-center">CÉDULA CATASTRAL</td>
                        <td colspan="3" class="fw-bold fs-1 bg-primary text-center">DIRECCIÓN</td>
                        <td class="fw-bold fs-1 bg-primary text-center">ZONA</td>
                    </tr>
                    <tr>
                        <td colspan="2" class="fs-1">{{ $property->cadastral_code }}</td>
                        <td colspan="3" class="fs-1">{{ $latest_record?->address }}</td>
                        <td class="fs-1 text-center">{{ $zone }}</td>
                    </tr>
                    <tr>
                        <td class="fw-bold fs-1 bg-primary">NOMBRES Y APELLIDOS</td>
                        <td class="fw-bold fs-1 bg-primary text-center">CÉDULA / NIT</td>
                        <td class="fw-bold fs-1 bg-primary text-center">HA</td>
                        <td class="fw-bold fs-1 bg-primary text-center">M²</td>
                        <td class="fw-bold fs-1 bg-primary text-center">ÁREA CONSTRUIDA</td>
                        <td class="fw-bold fs-1 bg-primary text-center">FECHA LIQUIDACIÓN</td>
                    </tr>
                    <tr>
                        <td class="fs-1">{{ $main_owner?->name }}</td>
                        <td class="fs-1 text-center">{{ $main_owner?->identification_number }}</td>
                        <td class="fs-1 text-center">{{ $latest_record?->hectares ?? 0 }}</td>
                        <td class="fs-1 text-center">{{ $latest_record?->square_meters ?? 0 }}</td>
                        <td class="fs-1 text-center">{{ $latest_record?->built_area ?? 0 }} m²</td>
                        <td class="fs-1 text-center">{{ $invoice->created_at?->copy()->setTimezone('America/Bogota')->format('d/m/Y') }}</td>
                    </tr>
                </table>
            </div>

            {{-- Calculation table: matches docx columns --}}
            <table class="border-none body-table">
                <tr class="bg-primary p-1">
                    <th class="fs-0 text-center">AÑO</th>
                    <th class="fs-0 text-center">CONCEPTO</th>
                    <th class="fs-0 text-center">AVALÚO</th>
                    <th class="fs-0 text-center">TARIFA X MIL</th>
                    <th class="fs-0 text-center">IMPUESTO PREDIAL</th>
                    <th class="fs-0 text-center">INTERÉS</th>
                    <th class="fs-0 text-center">SOBRETASA BOMBERIL</th>
                    <th class="fs-0 text-center">DESCUENTO</th>
                    <th class="fs-0 text-center">VALOR TOTAL</th>
                </tr>
                <tbody>
                    @foreach($assessments as $assessment)
                        @php
                            $propertyDetail = $assessment->property_detail;
                            $fireDetail = $assessment->fire_department_detail;
                            $environmentalDetail = $assessment->environmental_detail;

                            // Gross predial = net + all discounts added back (for display column)
                            $grossPredial = ($propertyDetail?->net_amount ?? 0)
                                + ($propertyDetail?->incentive_discount ?? 0)
                                + ($propertyDetail?->interest_discount ?? 0)
                                + ($fireDetail?->interest_discount ?? 0)
                                + ($environmentalDetail?->interest_discount ?? 0);

                            // Sobretasa: fire + fire interest + environmental + environmental interest
                            $sobretasa = ($fireDetail?->net_amount ?? 0)
                                + ($fireDetail?->interest ?? 0)
                                + ($environmentalDetail?->net_amount ?? 0)
                                + ($environmentalDetail?->interest ?? 0);

                            // Discounts applied (sum across all categories)
                            $descuento = ($propertyDetail?->incentive_discount ?? 0)
                                + ($propertyDetail?->interest_discount ?? 0)
                                + ($fireDetail?->interest_discount ?? 0)
                                + ($environmentalDetail?->interest_discount ?? 0);
                        @endphp
                        <tr>
                            <td class="fs-s-1 text-center">{{ $assessment->fiscal_year }}</td>
                            <td class="fs-s-1 text-center">PREDIAL</td>
                            <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($assessment->record?->appraisal_value ?? 0, 0, ',', '.') }}</td>
                            <td class="fs-s-1 text-center">{{ $propertyDetail?->rate?->value }}</td>
                            <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($grossPredial, 0, ',', '.') }}</td>
                            <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($propertyDetail?->interest ?? 0, 0, ',', '.') }}</td>
                            <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($sobretasa, 0, ',', '.') }}</td>
                            <td class="fs-s-1" style="white-space: nowrap;">{{ $descuento > 0 ? '$'.number_format($descuento, 0, ',', '.') : '' }}</td>
                            <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($assessment->total, 0, ',', '.') }}</td>
                        </tr>
                    @endforeach

                    <tr>
                        <td class="fs-0 bg-primary fw-bold text-center" colspan="8">TOTAL</td>
                        <td class="fs-0 bg-primary fw-bold" style="white-space: nowrap;">${{ number_format($grandTotal, 0, ',', '.') }}</td>
                    </tr>
                </tbody>
            </table>

            <table class="border-none">
                <tr>
                    <td colspan="10" class="border-none">
                        <p>
                            Los intereses de mora se liquidarán hasta el momento del pago total, calculados de conformidad con las normas legales vigentes.
                        </p>
                    </td>
                </tr>
                <tr>
                    <td colspan="10" class="border-none fw-bold text-center fs-2">RECURSOS</td>
                </tr>
                <tr>
                    <td colspan="10" class="border-none">
                        <p>
                            Contra la presente Liquidación Oficial procede el Recurso de Reconsideración, el cual deberá interponerse ante el Alcalde Municipal, dentro de los dos (2) meses siguientes a la notificación del presente acto, en virtud de los {{ $financiero['art_notificacion'] }} y siguientes{{ $financiero['art_predial'] ? ' del '.$financiero['art_predial'] : '' }}. Una vez en firme el presente acto administrativo presta mérito ejecutivo.
                        </p>
                    </td>
                </tr>
                <tr>
                    <td colspan="10" class="border-none fw-bold text-center fs-2">CONSTANCIA DE NOTIFICACIÓN</td>
                </tr>
                <tr>
                    <td colspan="10" class="border-none">
                        <p>
                            La notificación de la presente Factura de Liquidación Oficial del Impuesto Predial Unificado y sobretasas se realizará mediante inserción en la página web de la Alcaldía del {{ tenant()->entity }} {{ tenant()->website }}, simultáneamente con la publicación en medios físicos en el registro, cartelera o lugar visible de la Secretaría Administrativa y Financiera — Tesorería Municipal — Alcaldía, conforme al artículo No.354 Ley 1819 de 2016{{ $financiero['art_predial'] ? ' y al '.$financiero['art_predial'] : '' }}.
                        </p>
                    </td>
                </tr>
                <tr>
                    <td colspan="10" class="border-none">
                        <p>
                            Los intereses de mora se liquidarán hasta el momento del pago total, calculados de conformidad con las normas legales vigentes. De conformidad con el Decreto 2150 de 1995, la firma mecánica aquí plasmada tiene validez para todos los efectos legales.
                        </p>
                    </td>
                </tr>
                <tr>
                    <td colspan="10" class="border-none">
                        <p>
                            Dada en el {{ tenant()->name }}, {{ $formalDate }}.
                        </p>
                    </td>
                </tr>
            </table>

            <table class="border-none">
                <tr>
                    <td colspan="10" class="border-none fw-bold text-center fs-2">NOTIFÍQUESE Y CÚMPLASE,</td>
                </tr>
                <tr>
                    <td colspan="7" class="border-none"></td>
                    <td colspan="3" class="border-none text-center">
                        @if($signatureDataUri)
                            <div class="flex justify-center m-0 p-0">
                                <img src="{{ $signatureDataUri }}" height="60" width="140" alt="">
                            </div>
                        @endif
                        <div class="fw-bold fs-2">
                            {{ $financiero['treasurer_name'] }}
                            <br>
                            SECRETARÍA DE HACIENDA MUNICIPAL
                        </div>
                    </td>
                </tr>
            </table>
        </main>
    </body>
</html>
