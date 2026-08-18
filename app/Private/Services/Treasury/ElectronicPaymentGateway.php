<?php

namespace App\Private\Services\Treasury;

use App\Private\Models\Treasury\ElectronicPayment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Contract every electronic payment gateway service must implement, so
 * `ElectronicPaymentService::resolveService()` can hand callers a value with
 * a guaranteed method shape regardless of which gateway a tenant has
 * configured.
 */
interface ElectronicPaymentGateway
{
    public function createTransaction(ElectronicPayment $payment): bool;

    public function updateTransaction(?ElectronicPayment $payment, Request $request): JsonResponse;
}
