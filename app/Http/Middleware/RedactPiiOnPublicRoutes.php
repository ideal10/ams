<?php

namespace App\Http\Middleware;

use App\Shared\Services\PiiRedactor;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RedactPiiOnPublicRoutes
{
    public function __construct(protected PiiRedactor $redactor) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->redactor->startRedacting();

        return $next($request);
    }
}
