<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Identity\SessionController;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The pages about a person's entities need a signed-in account that proved
 * its email and gave its ID number. An account whose password was copied
 * from Office did neither: it is shown how to, with the mailed link.
 */
class RequireConfirmedIdentityAccount
{
    public function handle(Request $request, Closure $next): Response
    {
        $account = SessionController::account($request);

        if ($account === null) {
            return $request->routeIs('identity.home') ? to_route('identity.login') : redirect()->guest(route('identity.login'));
        }

        if ($account->password_changed_at === null || ($account->document_number === null && ! $account->is_support)) {
            return response()->view('identity.confirm', ['account' => $account]);
        }

        return $next($request);
    }
}
