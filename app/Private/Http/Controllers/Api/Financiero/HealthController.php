<?php

namespace App\Private\Http\Controllers\Api\Financiero;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

class HealthController extends Controller
{
    /**
     * Cheap authenticated liveness probe: proves financiero's service token
     * reaches the right tenant without touching the database.
     */
    public function show(): JsonResponse
    {
        return response()->json([
            'status' => 'ok',
            'tenant' => tenant('id'),
            'time' => now()->toIso8601String(),
        ]);
    }
}
