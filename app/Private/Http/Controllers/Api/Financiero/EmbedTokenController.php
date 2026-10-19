<?php

namespace App\Private\Http\Controllers\Api\Financiero;

use App\Enums\IdType;
use App\Http\Controllers\Controller;
use App\Private\Models\Authorization\Role;
use App\Private\Models\PrivateUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EmbedTokenController extends Controller
{
    /**
     * Mint a short-lived token financiero can hand to the browser (via the
     * embed-login-bridge route) to establish an embedded `private` guard
     * session for the given legacy username.
     *
     * financiero tells AMS who is logging in; AMS finds that user (creating
     * it without a password the first time, since financiero owns the
     * credentials) and answers with the roles and permissions AMS holds for
     * them. Those permissions are what AMS enforces inside the session.
     *
     * financiero's `usuarios` table is authoritative for this identity and
     * for authentication itself; `private_users` is only a mirror kept for
     * AMS's own logs and its roles and permissions. financiero is already
     * an authenticated server-to-server caller here (the `financiero_service`
     * guard), so its assertion of who just logged in is trusted directly —
     * no credential challenge back to financiero is needed.
     */
    public function store(Request $request): JsonResponse
    {
        $request->user()->tokenCan('embed-login:write') || abort(403);

        $validated = $request->validate([
            'username' => 'required|string',
            'name' => 'required|string',
            'identification_number' => 'nullable|string',
            'email' => 'nullable|string',
        ]);

        $user = PrivateUser::where('username', $validated['username'])->first();

        if ($user === null) {
            $user = PrivateUser::create([
                'name' => $validated['name'],
                'username' => $validated['username'],
                'identification_type' => IdType::BLANK,
                'identification_number' => $validated['identification_number'] ?? null,
                'email' => $validated['email'] ?? null,
            ]);

            $this->assignDefaultRole($user);
        }

        $token = $user->createToken('financiero-embed', ['embed-login'], now()->addMinutes(2));

        return response()->json([
            'token' => $token->plainTextToken,
            'user' => ['id' => $user->id, 'username' => $user->username, 'name' => $user->name],
            'roles' => $user->getRoleNames()->values(),
            'permissions' => $user->catalogPermissions(),
        ]);
    }

    /**
     * Roles are managed in AMS, so a user created from an embed starts with
     * the configured default role (see `config/private.php`).
     */
    private function assignDefaultRole(PrivateUser $user): void
    {
        $role = config('private.embed_default_role');

        if ($role !== null && Role::where('name', $role)->where('guard_name', 'private')->exists()) {
            $user->assignRole($role);
        }
    }
}
