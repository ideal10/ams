<?php

namespace App\Office\Services\Treasury\IcaTax;

use App\Models\ElectronicPaymentSetting;
use App\Office\Models\Treasury\IcaTax\Declaration;
use App\Office\Models\Treasury\IcaTax\PaymentSlip;
use App\Office\Models\Treasury\PropertyTax\DocumentSetting;
use App\Office\Services\Treasury\ElectronicPaymentService;
use App\Office\Services\Treasury\PropertyTaxBarcodeService;
use Illuminate\Http\Request;
use Milon\Barcode\Facades\DNS1DFacade;
use Milon\Barcode\Facades\DNS2DFacade;
use Spatie\LaravelPdf\Facades\Pdf;
use Symfony\Component\HttpFoundation\Response;

/**
 * The ICA PDFs: the declaration as filed (with a QR to its public
 * verification page) and the payment slip (with the GS1-128 barcode banks
 * read, under the ICA service code, so eCollect resolves it to the slip).
 * Both render in the document kit.
 */
class IcaDocuments
{
    public function __construct(private PropertyTaxBarcodeService $barcodes) {}

    public function declaration(Declaration $declaration, Request $request): Response
    {
        $declaration->loadMissing(['taxpayer.party', 'lines', 'activities', 'withholdingDetails', 'signatures', 'filer']);

        return Pdf::view('pdf.treasury.ica-tax.Declaration', [
            'declaration' => $declaration,
            'qr_png' => $this->verificationQr($declaration),
            'verification_url' => $this->verificationUrl($declaration),
        ])
            ->driver('dompdf')
            ->name("declaracion-ica-{$declaration->fiscal_year}-".($declaration->number ?? 'borrador').'.pdf')
            ->toResponse($request);
    }

    public function slip(PaymentSlip $slip, Request $request): Response
    {
        $slip->loadMissing('declaration.taxpayer.party');
        $barcode = $this->slipBarcode($slip);

        return Pdf::view('pdf.treasury.ica-tax.PaymentSlip', [
            'slip' => $slip,
            'declaration' => $slip->declaration,
            'barcode_png' => $barcode === null ? null : DNS1DFacade::getBarcodePNG($barcode['raw'], 'C128', 2, 80, [0, 0, 0], false),
            'barcode_human' => $barcode['human'] ?? null,
        ])
            ->driver('dompdf')
            ->name("recibo-ica-{$slip->number}.pdf")
            ->toResponse($request);
    }

    /**
     * The slip's barcode, when the tenant has a bank barcode configured.
     *
     * @return array{raw: string, human: string}|null
     */
    public function slipBarcode(PaymentSlip $slip): ?array
    {
        $settings = DocumentSetting::current();

        if (! $settings->hasBarcode() || $slip->number === null) {
            return null;
        }

        $serviceCode = app(ElectronicPaymentService::class)->latestSettingForType('ecollect')?->icaServiceCode()
            ?? ElectronicPaymentSetting::DEFAULT_ICA_SERVICE_CODE;

        return $this->barcodes->fromCodes($settings->barcode_prefix, $settings->barcode_code, $slip->number, $slip->total, $slip->expires_on, $serviceCode);
    }

    public function verificationUrl(Declaration $declaration): ?string
    {
        return $declaration->verification_code === null ? null : route('counter.ica.verify', ['code' => $declaration->verification_code]);
    }

    /**
     * Base64 PNG of the QR code that leads to the verification page.
     */
    public function verificationQr(Declaration $declaration): ?string
    {
        $url = $this->verificationUrl($declaration);

        return $url === null ? null : DNS2DFacade::getBarcodePNG($url, 'QRCODE', 4, 4);
    }
}
