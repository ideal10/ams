<?php

namespace App\Http\Middleware;

use App\Models\FinancieroServiceToken;
use Closure;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Limits financiero bridge requests that carry a missing or wrong token, 30 a
 * minute per IP, so tokens can't be guessed by brute force. A valid token is
 * not counted here: it has its own allowance in `throttle:financiero-api`.
 *
 * It must run before `auth:financiero_service`. A plain `throttle:` alias
 * can't be used for that, because Laravel's middleware priority always sorts
 * Authenticate ahead of ThrottleRequests, whatever the order in the route;
 * bootstrap/app.php therefore puts this class ahead of Authenticate.
 */
class LimitFinancieroTokenAttempts
{
    public const ATTEMPTS_PER_MINUTE = 30;

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($this->hasValidToken($request)) {
            return $next($request);
        }

        $key = 'financiero-token-attempts:'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, self::ATTEMPTS_PER_MINUTE)) {
            throw new ThrottleRequestsException(headers: ['Retry-After' => RateLimiter::availableIn($key)]);
        }

        RateLimiter::hit($key);

        return $next($request);
    }

    private function hasValidToken(Request $request): bool
    {
        $token = (string) $request->bearerToken();

        return $token !== '' && FinancieroServiceToken::findToken($token) !== null;
    }
}
