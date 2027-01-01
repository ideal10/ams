{{--
    Persuasive invoice body — "IPU billing system" variant
    (App\Office\Enums\Treasury\PropertyTax\PersuasiveInvoiceTemplate::IPU_BILLING_SYSTEM),
    ported from the municipality's "MODELO FACTURA IPU" Word format. Unlike
    the header-only variants it has its own legal text and its own
    liquidation table (surcharges and their interest in separate columns,
    with a per-column total row), so it does not share
    persuasive-invoice-content.

    The statute citations (Acuerdo 025 de 2018 and its articles) are part of
    the approved wording of this format and stay literal.

    Parameters:
    - \App\Office\Models\Treasury\PropertyTax\PersuasiveInvoice $invoice
    - \App\Office\Models\Treasury\Property $property
    - \App\Office\Models\Treasury\PropertyRecord|null $latest_record (optional — falls back to $property->latest_record)
    - \App\Office\Models\Treasury\PropertyOwner|null $main_owner (optional — falls back to $property->latest_main_owner)
    - \App\Office\Models\Treasury\PropertyTax\DocumentSetting $documentSettings
    - \App\Office\Enums\Treasury\PropertyTax\PersuasiveInvoiceTemplate $template
    - bool $in_bundle (suppresses the annulled watermark and the fixed page header/footer, which the bundle emits once at body level)

    Every owner of the main owner's fiscal year is listed in the "SUJETO
    PASIVO" table (main owner first, deduplicated by identification number);
    the opening paragraph names the main owner and adds "y OTROS" when the
    property has co-owners.
--}}
@php
    use App\Office\Helpers\Treasury\TreasurySignatureHelper;
    use App\Office\Services\Financiero\PropertyTax\YearAmounts;
    use App\Office\Support\LocalDate;
    use App\Office\Support\Money\MoneyFactory;

    $resolvedLatestRecord = $latest_record ?? $property->latest_record;
    $resolvedMainOwner = $main_owner ?? $property->latest_main_owner;
    $yearOwners = $resolvedMainOwner?->fiscal_year !== null && $property->exists
        ? $property->owners()->inYear($resolvedMainOwner->fiscal_year)->main()->orderBy('order')->get()
        : collect();
    $owners = collect([$resolvedMainOwner])
        ->filter()
        ->concat($yearOwners)
        ->unique('identification_number')
        ->values();
    $inBundle = $in_bundle ?? false;
    $documentSettings = $documentSettings ?? new \App\Office\Models\Treasury\PropertyTax\DocumentSetting;

    $signatureDataUri = TreasurySignatureHelper::base64ForTenant();

    $departmentName = trim(preg_replace('/^departamento\s+(del|de)\s+/iu', '', $entitySettings->department ?? ''));
    $municipality = tenant()->name.($departmentName !== '' ? ' ('.$departmentName.')' : '');
    $municipalityLowercased = preg_replace('/^Municipio\b/u', 'municipio', $municipality);

    $issuedAt = LocalDate::at($invoice->created_at);

    $whole = static fn (?\Money\Money $money): int => (int) MoneyFactory::toWholeUnitDecimalString($money ?? MoneyFactory::zero());
    $formatted = static fn (int $amount): string => number_format($amount);

    $yearAmounts = array_column($invoice->printedYearAmounts(), null, 'fiscal_year');

    $rows = $invoice->assessments->sortBy('fiscal_year')->values()->map(function ($assessment) use ($yearAmounts) {
        $year = $yearAmounts[(int) $assessment->fiscal_year];
        $components = YearAmounts::componentsOf($year);

        $rate = $assessment->property_detail?->conceptRate;
        $ratePerMille = $rate !== null
            ? (float) $rate->value / ((float) $rate->divisor ?: 1.0) * 1000
            : $assessment->record?->rate_per_mille;

        return [
            'fiscal_year' => $assessment->fiscal_year,
            'appraisal' => (int) $year['appraisal'],
            'rate_per_mille' => $ratePerMille === null ? '' : rtrim(rtrim(number_format((float) $ratePerMille, 2), '0'), '.'),
            'tax' => $components['property'],
            'tax_interest' => $components['property_interest'],
            'environmental' => $components['environmental'],
            'environmental_interest' => $components['environmental_interest'],
            'fire' => $components['fire_department'],
            'fire_interest' => $components['fire_department_interest'],
            'total' => (int) $year['total'] - $components['administrative_charge'],
        ];
    });

    $amountColumns = ['tax', 'tax_interest', 'environmental', 'environmental_interest', 'fire', 'fire_interest'];
    $grandTotal = $whole($invoice->amount);
    $priorYearsFromYear = $invoice->generation?->from_year;
    $priorYearsLabel = 'IMPUESTO PREDIAL UNIFICADO VIGENCIAS ANTERIORES'
        .($priorYearsFromYear !== null ? ' (FACTURACIÓN '.($priorYearsFromYear - 2).'-'.($priorYearsFromYear - 1).')' : '');

    // Amount columns fit nine digits at the regular size; anything larger is set smaller instead of overprinting its neighbours.
    $largestAmount = max([$grandTotal, ...$rows->flatMap(fn (array $row) => array_map(fn (string $column) => abs($row[$column]), [...$amountColumns, 'total']))->all(), ...array_map(fn (string $column) => abs($rows->sum($column)), $amountColumns)]);
    $amountSizeClass = $largestAmount >= 1_000_000_000 ? 'ipu-amounts-compact' : '';
@endphp

@unless($inBundle)
    @if($invoice->annulled_at)
        <div class="state">anulado</div>
    @endif

    @include($template->pageChromePartial(), ['template' => $template, 'documentSettings' => $documentSettings])
@endunless

<main class="ipu">
    <div class="ipu-text">
        <p class="ipu-title">FACTURA No. {{ $invoice->consecutive }}-{{ $issuedAt->year }}</p>
        <div class="ipu-gap"></div>
        <p class="ipu-title">
            DETERMINACION Y/O LIQUIDACION DEL IMPUESTO PREDIAL UNIFICADO Y SUS SOBRETASAS A TRAVES
            DEL SISTEMA DE FACTURACION-{{ mb_strtoupper($municipality) }}
        </p>
        <div class="ipu-gap"></div>
        <p>
            La Secretaria Financiera del {{ $municipality }}, en uso de sus facultades legales y reglamentarias, especialmente las conferidas en el Art.66 Ley 383 de 1997, Art.59 Ley 788 de 2002, artículo 69 de la Ley 1111 de 2006, modificado por el artículo 58 de la Ley 1430 de 2010, posteriormente modificada por el artículo 354 Ley 1819 de 2016 y Acuerdo N°025 de 2018, modificado por el Acuerdo 016 del 2020, profiere el presente acto administrativo de determinación y liquidación del Impuesto Predial Unificado, Tasas y Sobretasas, a través del sistema de facturación, con cargo al contribuyente <strong>{{ $resolvedMainOwner?->name }}</strong> identificado(a) con la C.C. o NIT. No.<strong>{{ $resolvedMainOwner?->identification_number }}</strong>{{ $owners->count() > 1 ? ' y OTROS' : '' }} y/o actual propietario, poseedor usufructuario, solidario o responsable, del predio relacionado a continuación y por las vigencias y conceptos que permiten calcular el monto de la obligación, así:
        </p>
        <div class="ipu-gap"></div>
    </div>

    <table class="ipu-liquidation-table">
        <tr>
            <td style="width: 31.8%;"><strong>CEDULA CATASTRAL:</strong><br>{{ $property->cadastral_code }}</td>
            <td style="width: 27.1%; text-align: center;"><strong>MATRICULA INMOBILIARIA</strong><br>{{ $property->registration_number }}</td>
            <td style="width: 41.1%;" class="ipu-indented"><strong>DIRECCION<br>{{ $resolvedLatestRecord?->address }}</strong></td>
        </tr>
    </table>
    <table class="ipu-liquidation-table">
        @forelse($owners as $owner)
            <tr>
                @if($loop->first)
                    <td style="width: 58.9%;"><strong>SUJETO PASIVO Y/O RESPONSABLE</strong><br>{{ $owner->name }}</td>
                    <td style="width: 41.1%;" class="ipu-indented"><strong>NIT/C.C.</strong><br>{{ $owner->identification_number }}</td>
                @else
                    <td>{{ $owner->name }}</td>
                    <td class="ipu-indented">{{ $owner->identification_number }}</td>
                @endif
            </tr>
        @empty
            <tr>
                <td style="width: 58.9%;"><strong>SUJETO PASIVO Y/O RESPONSABLE</strong><br></td>
                <td style="width: 41.1%;" class="ipu-indented"><strong>NIT/C.C.</strong><br></td>
            </tr>
        @endforelse
    </table>
    <table class="ipu-liquidation-table {{ $amountSizeClass }}">
        <tr>
            <th style="width: 7.9%;">Vigencia</th>
            <th style="width: 14.1%;">Base Gravable (Avalúo catastral)</th>
            <th style="width: 9.8%;">TarifaX1000</th>
            <th style="width: 9.8%;">Impuesto</th>
            <th style="width: 9.8%;">Interés Impuesto</th>
            <th style="width: 9.3%;">CAR<br><small>(Sobretasa Ambiental)</small></th>
            <th style="width: 9.8%;">Interés CAR</th>
            <th style="width: 9.3%;">Sobretasa Bomberil</th>
            <th style="width: 10%;">Interés Sobretasa Bomberil</th>
            <th style="width: 10.2%;">Total</th>
        </tr>
        @foreach($rows as $row)
            <tr>
                <td class="ipu-amount">{{ $row['fiscal_year'] }}</td>
                <td class="ipu-amount">{{ $formatted($row['appraisal']) }}</td>
                <td class="ipu-amount">{{ $row['rate_per_mille'] }}</td>
                @foreach($amountColumns as $column)
                    <td class="ipu-amount">{{ $formatted($row[$column]) }}</td>
                @endforeach
                <td class="ipu-amount"><strong>{{ $formatted($row['total']) }}</strong></td>
            </tr>
        @endforeach
        <tr>
            <td colspan="3" style="text-align: center;"><strong>Total</strong></td>
            @foreach($amountColumns as $column)
                <td class="ipu-amount"><strong>{{ $formatted($rows->sum($column)) }}</strong></td>
            @endforeach
            <td class="ipu-amount"><strong>{{ $formatted($grandTotal) }}</strong></td>
        </tr>
        @if($invoice->prior_years_amount !== null)
            <tr>
                <td colspan="9">
                    <strong>{{ $priorYearsLabel }}</strong>
                </td>
                <td class="ipu-amount"><strong>{{ $formatted($whole($invoice->prior_years_amount)) }}</strong></td>
            </tr>
        @endif
    </table>

    <div class="ipu-text">
        <p class="ipu-centered" style="padding: 0 0.3in;">
            Los intereses de mora se liquidarán hasta el momento del pago total, calculados de conformidad con las normas legales vigentes.
        </p>
        <p class="ipu-title">RECURSOS</p>
        <p>
            Contra el presente acto de determinación procede el Recurso de Reconsideración, el cual deberá interponerse ante el Alcalde municipal, dentro de dos (2) los meses siguientes a su notificación, de conformidad con el artículo 333 y 334 del Acuerdo 025 de 2018 modificado por el Acuerdo 016 de 2020, en concordancia con el Artículo 720 del Estatuto Tributario Nacional, previo cumplimiento de los requisitos establecidos en el Artículo 722 del mismo reglado. Una vez en firme el presente acto administrativo presta merito ejecutivo.
        </p>
        <div class="ipu-gap"></div>
        <p class="ipu-title">CONSTANCIA DE NOTIFICACION</p>
        <p>
            La notificación de la factura se realiza mediante inserción en la página web de la Alcaldía de {{ preg_replace('/^Municipio de /u', '', $municipality) }} <em>{{ $entitySettings->website }}</em> y, simultáneamente, con la publicación en medios físicos en el registro, cartelera o lugar visible de la Secretaria Financiera - Alcaldía Municipal, en virtud a lo dispuesto en el artículo 69 de la Ley 1111 de 2006, modificado por el artículo 58 de la Ley 1430 de 2010, posteriormente modificada por el artículo 354 Ley 1819 de 2016 y artículo 26 del Acuerdo 025 de 2018.
        </p>
        <div class="ipu-gap"></div>
        <p class="ipu-title">NOTIFIQUESE, PUBLIQUESE Y CUMPLASE</p>
        <div class="ipu-gap"></div>
        <p>
            Dada en el {{ $municipalityLowercased }}, a los {{ $issuedAt->day }} días del mes de {{ $issuedAt->locale('es')->translatedFormat('F') }} de {{ $issuedAt->year }}.
        </p>
        <div class="ipu-signature">
            @if($signatureDataUri)
                <img src="{{ $signatureDataUri }}" height="48" width="116" alt="">
            @endif
        </div>
        <p class="ipu-title">DIANA MILENA CELIS HERNANDEZ</p>
        <p class="ipu-centered">Secretaria Financiera-{{ preg_replace('/^Municipio de /u', 'Municipio ', tenant()->name) }}{{ $departmentName !== '' ? '-'.$departmentName : '' }}</p>
        <div class="ipu-gap"></div>
        <p class="ipu-legal-note">
            De conformidad con el Decreto 2150 de 1995 y la Resolución No.24 de 12 de agosto de 2026, la firma mecánica aquí plasmada tiene validez para todos los efectos legales.
        </p>
    </div>
</main>
