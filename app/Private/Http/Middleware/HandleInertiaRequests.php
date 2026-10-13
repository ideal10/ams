<?php

namespace App\Private\Http\Middleware;

use App\Http\Middleware\HandleInertiaRequestsBase as Middleware;
use App\Private\Enums\Authorization\Permission;
use App\Private\Models\PrivateUser;
use App\Private\Navigation\NavigationBuilder;
use Illuminate\Http\Request;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'private';

    protected string $flashPrefix = 'private.';

    /**
     * Every catalog permission the user holds (super admins hold them all
     * through `Gate::before`), so the frontend can hide controls the server
     * would refuse. Authorization itself always stays on the server.
     *
     * @return list<string>
     */
    private function permissionsOf(?PrivateUser $user): array
    {
        if ($user === null) {
            return [];
        }

        return array_values(array_filter(Permission::values(), fn (string $permission): bool => $user->can($permission)));
    }

    public function share(Request $request): array
    {
        return array_merge(parent::share($request), [
            // Add any additional shared data specific to the private subapp here.
            'isEmbedded' => $request->has('embedded'),
            'auth' => [
                'user' => $request->user('private'),
                'permissions' => fn (): array => $this->permissionsOf($request->user('private')),
            ],
            'navigation' => fn (): array => app(NavigationBuilder::class)->build($request->user('private')),
        ]);
    }
}
