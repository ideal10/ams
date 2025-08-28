<?php

namespace App\Organization\Http\Controllers\Api\Treasury;

use App\Http\Controllers\Controller;
use App\Organization\Services\Treasury\PaymentProcessors\Ecollect;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UpdatePayment extends Controller
{
    public function __construct(
        protected Ecollect $ecollect
    ) {}

    public function __invoke(string $ulid, Request $request): JsonResponse
    {
        return response()->json($this->ecollect->handleWebhookTransactionResponse($ulid, $request));
    }
}
