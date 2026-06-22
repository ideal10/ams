<?php

namespace App\Public\Http\Controllers\Page;

use App\Http\Controllers\Controller;
use App\Private\Enums\Treasury\TransactionStatus;
use App\Private\Models\Treasury\ElectronicPayment;
use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyTax\Invoice;
use App\Private\Services\Treasury\ElectronicPaymentService;
use App\Private\Services\Treasury\PropertyTaxDocumentGenerationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ElectronicPaymentController extends Controller
{
    public function __construct(
        protected PropertyTaxDocumentGenerationService $documentService,
        protected ElectronicPaymentService $paymentService,
    ) {}

    public function initiate(Request $request, Property $property): JsonResponse
    {
        $validated = $request->validate([
            'years' => 'required|array|min:1',
            'years.*' => 'integer',
            'service_type' => 'required|string',
        ]);

        $setting = $this->paymentService->latestSettingForType($validated['service_type']);

        if (! $setting) {
            return response()->json(['error' => 'Tipo de servicio de pago no disponible.'], 422);
        }

        $openPayment = ElectronicPayment::whereHasMorph(
            'payable',
            Invoice::class,
            fn ($q) => $q->where('property_id', $property->id)
        )->whereIn('status', array_map(
            fn (TransactionStatus $s) => $s->value,
            array_filter(TransactionStatus::cases(), fn ($s) => $s->isOpen())
        ))->latest()->first();

        if ($openPayment) {
            return response()->json(['error' => 'Ya existe un pago en curso para este predio.'], 409);
        }

        $webhook_url = route('private.api.v1.electronic-payments.webhook');

        $invoice = $this->documentService->generateAndPersistInvoiceForProperty(
            property: $property,
            filter_years: $validated['years'],
        );

        $payment = ElectronicPayment::fromPayable($invoice, ['currency' => 'COP']);
        $payment->redirect_url = route('public.property-tax.payment.result', [$property, $payment]);
        $payment->save();

        $service = $this->paymentService->resolveService($setting);
        $success = $service->createTransaction(payment: $payment, webhook_url: $webhook_url);

        if (! $success || empty($payment->payment_url)) {
            return response()->json(['error' => 'El servicio de pago no respondió correctamente.'], 502);
        }

        return response()->json(['payment_url' => $payment->payment_url]);
    }

    public function result(Property $property, ElectronicPayment $electronicPayment): Response
    {
        $electronicPayment->load('payable');

        return Inertia::render('property-tax/PaymentResult', [
            'property' => $property,
            'payment' => [
                'id' => $electronicPayment->id,
                'status' => $electronicPayment->status->value,
                'amount' => $electronicPayment->amount,
                'currency' => $electronicPayment->currency,
                'processed_at' => $electronicPayment->processed_at?->toIso8601String(),
                'years' => $electronicPayment->payable?->years ?? [],
            ],
        ]);
    }
}
