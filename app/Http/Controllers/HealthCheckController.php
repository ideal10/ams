<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Event;
use Throwable;

/**
 * The load balancer and container health check. Mirrors Laravel's built-in
 * `health:` route, which withRouting() skips when a `using:` callback is set.
 */
class HealthCheckController extends Controller
{
    public function __invoke(): JsonResponse
    {
        try {
            Event::dispatch(new DiagnosingHealth);
        } catch (Throwable $e) {
            if (app()->hasDebugModeEnabled()) {
                throw $e;
            }

            report($e);

            return response()->json(['status' => 'down'], 500);
        }

        return response()->json(['status' => 'up']);
    }
}
