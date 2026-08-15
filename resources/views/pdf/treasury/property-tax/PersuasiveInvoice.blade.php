@php
    use App\Private\Helpers\Treasury\TreasuryLogoHelper;
    use App\Private\Helpers\Treasury\TreasurySignatureHelper;
    use App\Private\Support\Money\MoneyFactory;
    use Illuminate\Support\Number;

    $assessments = $invoice->assessments->sortByDesc('fiscal_year')->values();

    $grandTotal = (int) MoneyFactory::toWholeUnitDecimalString($invoice->amount);
    $debtInWords = Number::spell($grandTotal, locale: 'es').' pesos';
    $formalDate = 'a los '.Number::spell($invoice->created_at->day, locale: 'es')
        .' ('.$invoice->created_at->day.') días de '.$invoice->created_at->locale('es')->translatedFormat('F')
        .' del ('.$invoice->created_at->year.')';
    $invoiceYear = $invoice->created_at->year;

    $tenantLogoDataUri = TreasuryLogoHelper::base64ForTenant();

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
            .header-table {
                border-collapse: collapse;
                margin: 0 0 6px 0;
            }
            .header-table td {
                border: 1px solid #999;
                vertical-align: middle;
            }
            .header-logo-cell {
                width: 18%;
                text-align: center;
                padding: 6px;
            }
            .header-entity-cell {
                width: 47%;
                text-align: center;
                padding: 6px;
            }
            .header-invoice-cell {
                width: 35%;
                text-align: center;
                padding: 6px;
            }
            .title-table {
                margin: 0 0 4px 0;
            }
            .title-table td {
                border: 1px solid #999;
                text-align: center;
                padding: 6px 10px;
                font-size: 9pt;
                font-weight: bold;
            }
            .section-heading {
                text-align: center;
                font-weight: bold;
                font-size: 10pt;
                margin: 8px 0 4px 0;
            }
            .notify-heading {
                text-align: center;
                font-weight: bold;
                font-size: 11pt;
                margin: 16px 0 4px 0;
            }
            .sig-table {
                border: none;
                margin: 4px 0;
            }
            .sig-table td {
                border: none;
            }
            .sig-block {
                text-align: center;
            }
            .page2 {
                page-break-before: always;
                text-align: center;
                padding-top: 60px;
                font-weight: bold;
                font-size: 10pt;
            }
        </style>
    </head>
    <body>
        @if($invoice->deleted_at)
            <div class="state">anulado</div>
        @endif

        <main>
            {{-- Header: logo | entity name | invoice number --}}
            <table class="header-table">
                <tr>
                    <td class="header-logo-cell">
                        @if($tenantLogoDataUri)
                            <img src="{{ $tenantLogoDataUri }}" height="70" width="70" alt="">
                        @endif
                    </td>
                    <td class="header-entity-cell">
                        <p class="fw-bold fs-2 m-0">{{ mb_strtoupper(tenant()->entity ?? '') }}</p>
                        <p class="fw-bold fs-2 m-0">{{ mb_strtoupper(tenant()->name) }}</p>
                        <p class="m-0" style="font-size:9pt;">NIT. {{ tenant()->identification_number }}</p>
                    </td>
                    <td class="header-invoice-cell">
                        <p class="fw-bold fs-2 m-0">FACTURA DE LIQUIDACIÓN</p>
                        <p class="fw-bold fs-2 m-0">OFICIAL No. {{ $invoice->consecutive }} - {{ $invoiceYear }}</p>
                    </td>
                </tr>
            </table>

            {{-- Title box --}}
            <table class="title-table">
                <tr>
                    <td>
                        MEDIANTE LA CUAL SE DETERMINA Y LIQUIDA EL IMPUESTO PREDIAL UNIFICADO Y SUS SOBRETASAS
                        A TRAVÉS DEL SISTEMA DE FACTURACIÓN DEL {{ mb_strtoupper(tenant()->name) }}
                    </td>
                </tr>
            </table>

            <table class="border-none">
                <tr>
                    <td class="border-none">
                        <p>
                            La Secretaría de Hacienda del {{ tenant()->name }}, en uso de sus facultades legales y reglamentarias, especialmente las conferidas en el Art.66 Ley 383 de 1997; Art.59 Ley 788 de 2002; artículo 69 de la Ley 1111 de 2006, modificado por el artículo 58 de la Ley 1430 de 2010, posteriormente modificada por el artículo 354 de la Ley 1819 de 2016{{ $financiero['art_predial'] ? ' y '.$financiero['art_predial'] : '' }} profiere el presente acto de liquidación del Impuesto Predial Unificado, tasas y sobretasas, con relación al predio identificado con cédula catastral No.{{ $property->cadastral_code }} denominado y/o ubicado en {{ $latest_record?->address }} zona {{ $zone }}, del {{ tenant()->name }}, y con cargo al contribuyente {{ $main_owner?->name }} identificado con la C.C./Nit. No. {{ $main_owner?->identification_number }} y/o actual propietario o poseedor del predio referido, deuda que equivale a la suma de {{ $debtInWords }} M/CTE (${{ number_format($grandTotal, 0, thousands_separator: '.') }}), discriminados en los siguientes periodos gravables y conceptos que permiten calcular el monto de la obligación, así:
                        </p>
                    </td>
                </tr>
            </table>

            {{-- Property detail table --}}
            <table>
                <tr>
                    <td colspan="3" class="fw-bold fs-1 bg-gray text-center">CÉDULA CATASTRAL</td>
                    <td colspan="2" class="fw-bold fs-1 bg-gray text-center">MATRÍCULA INMOBILIARIA</td>
                    <td class="fw-bold fs-1 bg-gray text-center">ZONA</td>
                </tr>
                <tr>
                    <td colspan="3" class="fs-1">{{ $property->cadastral_code }}</td>
                    <td colspan="2" class="fs-1">{{ $property->registration_number }}</td>
                    <td class="fs-1 text-center">{{ $zone }}</td>
                </tr>
                <tr>
                    <td colspan="6" class="fw-bold fs-1 bg-gray text-center">DIRECCIÓN</td>
                </tr>
                <tr>
                    <td colspan="6" class="fs-1">{{ $latest_record?->address }}</td>
                </tr>
                <tr>
                    <td class="fw-bold fs-1 bg-gray">NOMBRES Y APELLIDOS</td>
                    <td class="fw-bold fs-1 bg-gray text-center">CÉDULA / NIT</td>
                    <td class="fw-bold fs-1 bg-gray text-center">HA</td>
                    <td class="fw-bold fs-1 bg-gray text-center">M²</td>
                    <td class="fw-bold fs-1 bg-gray text-center">ÁREA CONSTRUIDA</td>
                    <td class="fw-bold fs-1 bg-gray text-center">FECHA LIQUIDACIÓN</td>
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

            {{-- Calculation table --}}
            <table class="body-table">
                <tr>
                    <th class="fw-bold fs-0 bg-gray text-center" style="width:6%;">AÑO</th>
                    <th class="fw-bold fs-0 bg-gray text-center" style="width:9%;">CONCEPTO</th>
                    <th class="fw-bold fs-0 bg-gray text-center" style="width:14%;">AVALÚO</th>
                    <th class="fw-bold fs-0 bg-gray text-center" style="width:9%;">TARIFA</th>
                    <th class="fw-bold fs-0 bg-gray text-center" style="width:14%;">IMPUESTO PREDIAL</th>
                    <th class="fw-bold fs-0 bg-gray text-center" style="width:11%;">INTERÉS</th>
                    <th class="fw-bold fs-0 bg-gray text-center" style="width:14%;">SOBRETASA BOMBERIL</th>
                    <th class="fw-bold fs-0 bg-gray text-center" style="width:10%;">DESCUENTO</th>
                    <th class="fw-bold fs-0 bg-gray text-center" style="width:13%;">VALOR TOTAL</th>
                </tr>
                <tbody>
                    @foreach($assessments as $assessment)
                        @php
                            $propertyDetail = $assessment->property_detail;
                            $fireDetail = $assessment->fire_department_detail;
                            $environmentalDetail = $assessment->environmental_detail;

                            $grossPredial = ($propertyDetail?->net_amount ?? MoneyFactory::zero())
                                ->add($propertyDetail?->incentive_discount ?? MoneyFactory::zero())
                                ->add($propertyDetail?->interest_discount ?? MoneyFactory::zero())
                                ->add($fireDetail?->interest_discount ?? MoneyFactory::zero())
                                ->add($environmentalDetail?->interest_discount ?? MoneyFactory::zero());

                            $sobretasa = ($fireDetail?->net_amount ?? MoneyFactory::zero())
                                ->add($fireDetail?->interest ?? MoneyFactory::zero())
                                ->add($environmentalDetail?->net_amount ?? MoneyFactory::zero())
                                ->add($environmentalDetail?->interest ?? MoneyFactory::zero());

                            $descuento = ($propertyDetail?->incentive_discount ?? MoneyFactory::zero())
                                ->add($propertyDetail?->interest_discount ?? MoneyFactory::zero())
                                ->add($fireDetail?->interest_discount ?? MoneyFactory::zero())
                                ->add($environmentalDetail?->interest_discount ?? MoneyFactory::zero());
                        @endphp
                        <tr>
                            <td class="fs-s-1 text-center">{{ $assessment->fiscal_year }}</td>
                            <td class="fs-s-1 text-center">PREDIAL</td>
                            <td class="fs-s-1" style="white-space: nowrap;">${{ number_format(MoneyFactory::toWholeUnitDecimalString($assessment->record?->appraisal_value ?? MoneyFactory::zero()), 0, thousands_separator: '.') }}</td>
                            <td class="fs-s-1 text-center">{{ \App\Private\Support\Treasury\PropertyTax\PropertyRateDisplay::forDetail($propertyDetail, $assessment->record) }}</td>
                            <td class="fs-s-1" style="white-space: nowrap;">${{ number_format(MoneyFactory::toWholeUnitDecimalString($grossPredial), 0, thousands_separator: '.') }}</td>
                            <td class="fs-s-1" style="white-space: nowrap;">${{ number_format(MoneyFactory::toWholeUnitDecimalString($propertyDetail?->interest ?? MoneyFactory::zero()), 0, thousands_separator: '.') }}</td>
                            <td class="fs-s-1" style="white-space: nowrap;">${{ number_format(MoneyFactory::toWholeUnitDecimalString($sobretasa), 0, thousands_separator: '.') }}</td>
                            <td class="fs-s-1" style="white-space: nowrap;">{{ $descuento->isPositive() ? '$'.number_format(MoneyFactory::toWholeUnitDecimalString($descuento), 0, thousands_separator: '.') : '' }}</td>
                            <td class="fs-s-1" style="white-space: nowrap;">${{ number_format(MoneyFactory::toWholeUnitDecimalString($assessment->total), 0, thousands_separator: '.') }}</td>
                        </tr>
                    @endforeach

                    @if($invoice->prior_years_amount !== null)
                        <tr>
                            <td class="fs-s-1 text-center">
                                {{ $invoice->prior_years_from }}
                                @if($invoice->prior_years_from !== $invoice->prior_years_to)
                                    – {{ $invoice->prior_years_to }}
                                @endif
                            </td>
                            <td class="fs-s-1 fw-bold text-center">AÑOS<br>ANTERIORES</td>
                            <td class="fs-s-1"></td>
                            <td class="fs-s-1"></td>
                            <td class="fs-s-1" style="white-space: nowrap;">
                                @if($invoice->prior_years_predial !== null)
                                    ${{ number_format(MoneyFactory::toWholeUnitDecimalString($invoice->prior_years_predial), 0, thousands_separator: '.') }}
                                @endif
                            </td>
                            <td class="fs-s-1" style="white-space: nowrap;">
                                @if($invoice->prior_years_interest !== null)
                                    ${{ number_format(MoneyFactory::toWholeUnitDecimalString($invoice->prior_years_interest), 0, thousands_separator: '.') }}
                                @endif
                            </td>
                            <td class="fs-s-1" style="white-space: nowrap;">
                                @if($invoice->prior_years_sobretasa !== null)
                                    ${{ number_format(MoneyFactory::toWholeUnitDecimalString($invoice->prior_years_sobretasa), 0, thousands_separator: '.') }}
                                @endif
                            </td>
                            <td class="fs-s-1" style="white-space: nowrap;">
                                @if($invoice->prior_years_descuento !== null && $invoice->prior_years_descuento->isPositive())
                                    ${{ number_format(MoneyFactory::toWholeUnitDecimalString($invoice->prior_years_descuento), 0, thousands_separator: '.') }}
                                @endif
                            </td>
                            <td class="fs-s-1" style="white-space: nowrap;">${{ number_format(MoneyFactory::toWholeUnitDecimalString($invoice->prior_years_amount), 0, thousands_separator: '.') }}</td>
                        </tr>
                    @endif

                    <tr>
                        <td class="fs-0 fw-bold text-right" colspan="8">TOTAL</td>
                        <td class="fs-0 fw-bold" style="white-space: nowrap;">${{ number_format($grandTotal, 0, thousands_separator: '.') }}</td>
                    </tr>
                </tbody>
            </table>

            <p class="section-heading">RECURSOS</p>

            <table class="border-none">
                <tr>
                    <td class="border-none">
                        <p>
                            Contra la presente Liquidación Oficial procede el Recurso de Reconsideración, el cual deberá interponerse ante el Alcalde Municipal, dentro de los dos (2) meses siguientes a la notificación del presente acto, en virtud de los {{ $financiero['art_notificacion'] }} y siguientes{{ $financiero['art_predial'] ? ' del '.$financiero['art_predial'] : '' }}. Una vez en firme el presente acto administrativo presta mérito ejecutivo.
                        </p>
                    </td>
                </tr>
            </table>

            <p class="section-heading">CONSTANCIA DE NOTIFICACIÓN</p>

            <table class="border-none">
                <tr>
                    <td class="border-none">
                        <p>
                            La notificación de la presente Factura de Liquidación Oficial del Impuesto Predial Unificado y sobretasas se realizará mediante inserción en la página web de la Alcaldía del {{ tenant()->name }} {{ tenant()->website }}, simultáneamente con la publicación en medios físicos en el registro, cartelera o lugar visible de la Secretaría de Hacienda Municipal, conforme al artículo No.354 Ley 1819 de 2016 y el artículo 030 del Acuerdo 019 de 2025.
                        </p>
                        <p>
                            Los intereses de mora se liquidarán hasta el momento del pago total, calculados de conformidad con las normas legales vigentes. De conformidad con el Decreto 2150 de 1995, la firma mecánica aquí plasmada tiene validez para todos los efectos legales.
                        </p>
                        <p>
                            Dada en el {{ tenant()->name }}, {{ $formalDate }}.
                        </p>
                    </td>
                </tr>
            </table>

            <p class="notify-heading">NOTIFÍQUESE Y CÚMPLASE,</p>

            <table class="sig-table">
                <tr>
                    <td class="sig-block text-center">
                        @if($signatureDataUri)
                            <img src="{{ $signatureDataUri }}" height="60" width="140" alt="">
                        @endif
                        <div class="fw-bold fs-2">
                            MAGALY CASTRO GRANDA
                            <br>
                            SECRETARÍA DE HACIENDA MUNICIPAL
                        </div>
                    </td>
                </tr>
            </table>
        </main>

        <footer>
            <table class="border-none">
                <tr>
                    <td colspan="10" class="border-none align-center">
                        <p class="text-center fs-0 m-0">{{ tenant()->name }}</p>
                        <p class="text-center fs-0 m-0">Dirección: {{ tenant()->address }} - teléfono: {{ tenant()->phone_number }}</p>
                        <p class="text-center fs-0 m-0">Correo: {{ tenant()->email }} - Sitio web: {{ tenant()->website }}</p>
                    </td>
                </tr>
                <tr>
                    <td class="border-none">
                        <p class="fs-s-1 text-right page-num"></p>
                    </td>
                </tr>
            </table>
        </footer>
    </body>
</html>
