<?php

namespace App\Private\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Private\Models\PrivateUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;

class EmbedLoginController extends Controller
{
    /**
     * Exchange a short-lived embed token (minted by EmbedTokenController for
     * the financiero bridge) for a `private` guard session, then redirect
     * into the actual page. Keeps token-exchange logic in one place instead
     * of every embeddable page having to check for a `token` param itself.
     */
    public function __invoke(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'token' => 'required|string',
            'redirect' => 'required|string',
        ]);

        $accessToken = PersonalAccessToken::findToken($validated['token']);

        abort_unless(
            $accessToken
                && $accessToken->tokenable instanceof PrivateUser
                && $accessToken->can('embed-login')
                && ! $accessToken->expires_at?->isPast(),
            403,
            __('private.embed_login.invalid_token')
        );

        Auth::guard('private')->login($accessToken->tokenable);
        $accessToken->delete();

        return redirect($validated['redirect']);
    }
}
