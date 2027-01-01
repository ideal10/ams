{{--
    Persuasive invoice body, shared by the mass-generation job, the manual
    single-invoice controller, and both public legal-notification download
    paths (single and batch bundle) — the one place this document's markup
    lives, instead of three divergent copies.

    Parameters:
    - \App\Office\Models\Treasury\PropertyTax\PersuasiveInvoice $invoice
    - \App\Office\Models\Treasury\Property $property
    - \App\Office\Models\Treasury\PropertyRecord|null $latest_record (optional — falls back to $property->latest_record)
    - \App\Office\Models\Treasury\PropertyOwner|null $main_owner (optional — falls back to $property->latest_main_owner)
    - \App\Office\Models\Treasury\PropertyTax\DocumentSetting $documentSettings (its legal texts fill the three legal paragraphs)
    - \App\Office\Enums\Treasury\PropertyTax\PersuasiveInvoiceTemplate|null $template (defaults to the tenant's configured template)
    - bool $in_bundle (suppresses the fixed page footer, which the bundle emits once)
--}}
@php
    use App\Office\Enums\Treasury\PropertyTax\PersuasiveInvoiceTemplate;
    use App\Office\Helpers\Treasury\TreasuryLogoHelper;
    use App\Office\Helpers\Treasury\TreasurySignatureHelper;
    use App\Office\Models\Treasury\PropertyTax\DocumentSetting;
    use App\Office\Support\LocalDate;
    use App\Office\Support\Money\MoneyFactory;
    use App\Services\Pdf\DocumentDate;
    use Illuminate\Support\Number;

    $resolvedLatestRecord = $latest_record ?? $property->latest_record;
    $resolvedMainOwner = $main_owner ?? $property->latest_main_owner;
    $resolvedTemplate = $template ?? PersuasiveInvoiceTemplate::resolveForTenant();
    $inBundle = $in_bundle ?? false;

    $assessments = $invoice->assessments->sortByDesc('fiscal_year')->values();

    $grandTotal = (int) MoneyFactory::toWholeUnitDecimalString($invoice->amount);
    $debtInWords = Number::spell($grandTotal, locale: 'es').' pesos';
    $issuedAt = LocalDate::at($invoice->created_at);
    $formalDate = 'a los '.Number::spell($issuedAt->day, locale: 'es')
        .' ('.$issuedAt->day.') días de '.$issuedAt->locale('es')->translatedFormat('F')
        .' del ('.$issuedAt->year.')';

    $tenantLogoDataUri = TreasuryLogoHelper::base64ForTenant();
    $signatureDataUri = TreasurySignatureHelper::base64ForTenant();

    $zone = str_starts_with($property->cadastral_code ?? '', '00') ? 'Rural' : 'Urbana';
    $documentSettings = $documentSettings ?? new DocumentSetting;

    // A setting the tenant has not configured prints its label over a yellow
    // background, so staff spot it before sending the invoice out.
    $settingOrLabel = fn (string $field, string $label): string => filled($documentSettings->{$field})
        ? e($documentSettings->{$field})
        : '<span style="background-color: #ffff00;">'.e(mb_strtoupper($label)).'</span>';
    $legalText = fn (string $field): string => $settingOrLabel($field, DocumentSetting::PERSUASIVE_INVOICE_TEXT_LABELS[$field]);
    $issuer = $documentSettings->issuer_uses_treasurer_title
        ? e($documentSettings->treasurerTitleArticle()).' '.$settingOrLabel('treasurer_title', DocumentSetting::TREASURER_TITLE_LABEL)
        : 'La '.e($entitySettings->entity);
@endphp

@unless($inBundle)
    @if($invoice->annulled_at)
        <div class="state">anulado</div>
    @endif
@endunless

<main>
    @include($resolvedTemplate->headerPartial(), ['invoice' => $invoice, 'tenant_logo_data_uri' => $tenantLogoDataUri])

    @if($resolvedTemplate === PersuasiveInvoiceTemplate::BOXED)
        {{-- The coded-header variant renders its own title box next to the document-control header. --}}
        <table class="title-table">
            <tr>
                <td>
                    MEDIANTE LA CUAL SE DETERMINA Y LIQUIDA EL IMPUESTO PREDIAL UNIFICADO Y SUS SOBRETASAS
                    A TRAVÉS DEL SISTEMA DE FACTURACIÓN DEL {{ mb_strtoupper(tenant()->name) }}
                </td>
            </tr>
        </table>
    @endif

    <table class="border-none">
        <tr>
            <td class="border-none">
                <p>
                    {!! $issuer !!} del {{ tenant()->name }}, en uso de sus facultades legales y reglamentarias, especialmente las conferidas en el Art.66 Ley 383 de 1997; Art.59 Ley 788 de 2002; artículo 69 de la Ley 1111 de 2006, modificado por el artículo 58 de la Ley 1430 de 2010, posteriormente modificada por el artículo 354 de la Ley 1819 de 2016, {!! $legalText('legal_basis_text') !!} profiere el presente acto de liquidación del Impuesto Predial Unificado, tasas y sobretasas, con relación al predio identificado con cédula catastral No.{{ $property->cadastral_code }} denominado y/o ubicado en {{ $resolvedLatestRecord?->address }} zona {{ $zone }}, del {{ tenant()->name }}, y con cargo al contribuyente {{ $resolvedMainOwner?->name }} identificado con la C.C./Nit. No. {{ $resolvedMainOwner?->identification_number }} y/o actual propietario o poseedor del predio referido, deuda que equivale a la suma de {{ $debtInWords }} M/CTE (${{ number_format($grandTotal, 0, thousands_separator: '.') }}), discriminados en los siguientes periodos gravables y conceptos que permiten calcular el monto de la obligación, así:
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
            <td colspan="6" class="fs-1">{{ $resolvedLatestRecord?->address }}</td>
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
            <td class="fs-1">{{ $resolvedMainOwner?->name }}</td>
            <td class="fs-1 text-center">{{ $resolvedMainOwner?->identification_number }}</td>
            <td class="fs-1 text-center">{{ $resolvedLatestRecord?->hectares ?? 0 }}</td>
            <td class="fs-1 text-center">{{ $resolvedLatestRecord?->square_meters ?? 0 }}</td>
            <td class="fs-1 text-center">{{ $resolvedLatestRecord?->built_area ?? 0 }} m²</td>
            <td class="fs-1 text-center">{{ DocumentDate::format($invoice->created_at) }}</td>
        </tr>
    </table>

    @include('pdf.treasury.property-tax.partials.persuasive-invoice-liquidation-table', [
        'assessments' => $assessments,
        'invoice' => $invoice,
        'grand_total' => $grandTotal,
    ])

    <p class="section-heading">RECURSOS</p>

    <table class="border-none">
        <tr>
            <td class="border-none">
                <p>
                    Contra la presente Liquidación Oficial procede el Recurso de Reconsideración, el cual deberá interponerse ante el Alcalde Municipal, dentro de los dos (2) meses siguientes a la notificación del presente acto, en virtud de {!! $legalText('appeal_text') !!}. Una vez en firme el presente acto administrativo presta mérito ejecutivo.
                </p>
            </td>
        </tr>
    </table>

    <p class="section-heading">CONSTANCIA DE NOTIFICACIÓN</p>

    <table class="border-none">
        <tr>
            <td class="border-none">
                <p>
                    La notificación de la presente Factura de Liquidación Oficial del Impuesto Predial Unificado y sobretasas se realizará mediante inserción en la página web de la Alcaldía del {{ tenant()->name }} {{ $entitySettings->website }}, simultáneamente con la publicación en medios físicos en el registro, cartelera o lugar visible de la {{ $entitySettings->entity }}, conforme al artículo No.354 Ley 1819 de 2016, {!! $legalText('notification_text') !!}.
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

    @include($resolvedTemplate->footerPartial(), ['documentSettings' => $documentSettings, 'signature_data_uri' => $signatureDataUri])
</main>

@unless($inBundle)
    <footer>
        <table class="border-none">
            <tr>
                <td colspan="10" class="border-none align-center">
                    <p class="text-center fs-0 m-0">{{ tenant()->name }}</p>
                    <p class="text-center fs-0 m-0">Dirección: {{ $entitySettings->address }} - teléfono: {{ $entitySettings->phone_number }}</p>
                    <p class="text-center fs-0 m-0">Correo: {{ $entitySettings->email }} - Sitio web: {{ $entitySettings->website }}</p>
                </td>
            </tr>
            <tr>
                <td class="border-none">
                    <p class="fs-s-1 text-right page-num"></p>
                </td>
            </tr>
        </table>
    </footer>
@endunless
