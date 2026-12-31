<?php

namespace App\Counter\Http\Controllers\Page;

use App\Http\Controllers\Controller;
use App\Office\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\Property;
use App\Office\Services\Treasury\ElectronicPaymentService;
use App\Office\Services\Treasury\PropertyTaxDocumentGenerationService;
use Illuminate\Database\Eloquent\Relations\MorphTo;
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

        // A pending invoice that already covers the requested years is reused
        // instead of blocking the citizen with an overlap error.
        $pending = $this->documentService->findPendingInvoiceOverlappingYears($property, $validated['years']);

        if ($pending !== null && array_diff($validated['years'], $pending->years ?? []) === []) {
            $invoice = $pending;
        } elseif ($pending !== null) {
            return response()->json(['error' => 'Ya existe una factura pendiente de pago que incluye algunas de las vigencias seleccionadas.'], 422);
        } else {
            try {
                $invoice = $this->documentService->generateAndPersistInvoiceForProperty(
                    property: $property,
                    filter_years: $validated['years'],
                );
            } catch (PropertyTaxCalculationException) {
                // Counter never shows raw exception detail; always a generic message.
                return response()->json(['error' => __('exceptions.generic.counter')], 422);
            }
        }

        $payment = ElectronicPayment::fromPayable($invoice, [
            'currency' => 'COP',
            'provider' => $validated['service_type'],
        ]);
        $payment->save();
        $payment->setRedirectUrl(route('counter.property-tax.payment.result', [$property, $payment]));

        $service = $this->paymentService->resolveService($setting);
        $success = $service->createTransaction(payment: $payment);

        if (! $success || empty($payment->payment_url)) {
            return response()->json(['error' => 'El servicio de pago no respondió correctamente.'], 502);
        }

        return response()->json(['payment_url' => $payment->payment_url]);
    }

    public function result(Property $property, ElectronicPayment $electronicPayment): Response
    {
        // An annulled invoice still tells whose payment it was.
        $payable = $electronicPayment->load(['payable' => fn (MorphTo $relation) => $relation->withTrashed()])->payable;

        abort_if($payable === null || $payable->property_id !== $property->id, 404);

        return Inertia::render('property-tax/PaymentResult', [
            'property' => $property->only(['id', 'registration_number', 'cadastral_code']),
            'payment' => [
                'id' => $electronicPayment->id,
                'status' => $electronicPayment->status->value,
                'amount' => $electronicPayment->amount,
                'currency' => $electronicPayment->currency,
                'processed_at' => $electronicPayment->processed_at?->toIso8601String(),
                'years' => $payable->years ?? [],
            ],
        ]);
    }
}
