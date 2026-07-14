<?php

namespace App\Private\Http\Controllers\Api\Financiero;

use App\Http\Controllers\Controller;
use App\Private\Models\PrivateUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EmbedTokenController extends Controller
{
    /**
     * Mint a short-lived token financiero can hand to the browser (via the
     * embed-login-bridge route) to establish an embedded `private` guard
     * session for the given legacy username, without ever passing a
     * password across the bridge.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'username' => 'required|string',
        ]);

        $user = PrivateUser::where('username', $validated['username'])->firstOrFail();

        $token = $user->createToken('financiero-embed', ['embed-login'], now()->addMinutes(2));

        return response()->json(['token' => $token->plainTextToken]);
    }
}
