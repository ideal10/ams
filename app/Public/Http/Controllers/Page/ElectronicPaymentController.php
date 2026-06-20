<?php

namespace App\Public\Http\Controllers\Page;

use App\Admin\Models\ElectronicPaymentSetting;
use App\Http\Controllers\Controller;
use App\Private\Models\Treasury\ElectronicPayment;
use App\Private\Models\Treasury\Property;
use App\Private\Services\Treasury\EcollectElectronicPaymentService;
use App\Private\Services\Treasury\PropertyTaxDocumentGenerationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ElectronicPaymentController extends Controller
{
    public function __construct(
        protected PropertyTaxDocumentGenerationService $documentService,
    ) {}

    public function initiate(Request $request, Property $property): JsonResponse
    {
        $validated = $request->validate([
            'years' => 'required|array|min:1',
            'years.*' => 'integer',
            'service_type' => 'required|string',
        ]);

        $webhook_url = route('private.api.v1.electronic-payments.webhook');

        $tenantId = tenant()->id;
        $setting = tenancy()->central(
            fn () => ElectronicPaymentSetting::where('tenant_id', $tenantId)
                ->where('type', $validated['service_type'])
                ->firstOrFail()
        );

        $invoice = $this->documentService->generateAndPersistInvoiceForProperty(
            property: $property,
            filter_years: $validated['years'],
        );

        $payment = ElectronicPayment::fromPayable($invoice, ['currency' => 'COP']);
        $payment->save();

        $redirect_url = route('public.property-tax.payment.result', [$property, $payment]);

        $service = app(EcollectElectronicPaymentService::class, ['settings' => $setting]);
        $success = $service->createTransaction(
            payment: $payment,
            redirect_url: $redirect_url,
            webhook_url: $webhook_url,
        );
        $payment->save();

        if (! $success || empty($payment->service_data['eCollectUrl'])) {
            $serviceError = $payment->service_data['exception']
                ?? $payment->service_data['ReturnCode']
                ?? 'El servicio de pago no respondió correctamente.';

            return response()->json(['error' => $serviceError], 502);
        }

        return response()->json([
            'payment_url' => $payment->service_data['eCollectUrl'],
        ]);
    }

    public function result(Property $property, ElectronicPayment $electronicPayment): Response
    {
        $electronicPayment->load('payable');

        return Inertia::render('property-tax/PaymentResult', [
            'property' => $property,
            'payment' => [
                'id' => $electronicPayment->id,
                'status' => $electronicPayment->status,
                'amount' => $electronicPayment->amount,
                'currency' => $electronicPayment->currency,
                'processed_at' => $electronicPayment->processed_at?->toIso8601String(),
                'years' => $electronicPayment->payable?->years ?? [],
            ],
        ]);
    }
}
