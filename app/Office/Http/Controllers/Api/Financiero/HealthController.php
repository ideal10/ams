<?php

namespace App\Office\Http\Controllers\Api\Financiero;

use App\Http\Controllers\Controller;
use App\Office\Services\Financiero\Bridge\Contract;
use App\Office\Services\Financiero\Bridge\Inbound\InboundAnswer;
use Illuminate\Http\JsonResponse;

class HealthController extends Controller
{
    /**
     * Cheap authenticated liveness probe: proves financiero's service token
     * reaches the right tenant, and says which contract AMS speaks and what it
     * can take.
     */
    public function show(): JsonResponse
    {
        return InboundAnswer::done('ready', 'Listo.', [
            'status' => 'ok',
            'tenant' => tenant('id'),
            'time' => now()->toIso8601String(),
            'contract' => Contract::VERSION,
            'capabilities' => Contract::CAPABILITIES,
        ])->toResponse();
    }
}
