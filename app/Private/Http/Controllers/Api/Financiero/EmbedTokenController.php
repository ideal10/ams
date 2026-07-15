<?php

namespace App\Private\Http\Controllers\Api\Financiero;

use App\Http\Controllers\Controller;
use App\Private\Models\PrivateUser;
use App\Private\Services\Financiero\FinancieroApiClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EmbedTokenController extends Controller
{
    /**
     * Mint a short-lived token financiero can hand to the browser (via the
     * embed-login-bridge route) to establish an embedded `private` guard
     * session for the given legacy username.
     *
     * financiero's `usuarios` table is authoritative for this identity;
     * `private_users` is a mirror. If the mirror is missing the user, the
     * caller must supply the password so we can challenge financiero's
     * `/verify-credentials` endpoint and create the mirror row on success,
     * rather than trusting a bare username.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'username' => 'required|string',
            'password' => 'nullable|string',
        ]);

        $user = PrivateUser::where('username', $validated['username'])->first()
            ?? $this->syncFromFinanciero($validated['username'], $validated['password'] ?? null);

        $token = $user->createToken('financiero-embed', ['embed-login'], now()->addMinutes(2));

        return response()->json(['token' => $token->plainTextToken]);
    }

    private function syncFromFinanciero(string $username, ?string $password): PrivateUser
    {
        if (! $password) {
            throw ValidationException::withMessages([
                'password' => 'Required to sync an unmirrored user from financiero.',
            ]);
        }

        try {
            $verified = app(FinancieroApiClient::class)->post('/verify-credentials', [
                'username' => $username,
                'password' => $password,
            ]);
        } catch (\Throwable) {
            abort(401, 'Unable to verify credentials with financiero.');
        }

        return PrivateUser::create([
            'name' => $verified['name'],
            'username' => $verified['username'],
            'password' => Str::random(40),
        ]);
    }
}
