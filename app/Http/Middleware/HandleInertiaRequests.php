<?php

namespace App\Http\Middleware;

use App\AdminNavigation;
use App\AdminTranslations;
use App\Http\Middleware\HandleInertiaRequestsBase as Middleware;
use App\Models\AdminUser;
use Illuminate\Http\Request;

/**
 * Inertia for the Admin (resources/js/admin.ts): the panel, sign-in and
 * profile, rendered in the browser only.
 *
 * The user-dependent props are closures: they run after the route's
 * `user.locale` middleware has switched to the user's language.
 */
class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'admin';

    protected string $flashPrefix = 'admin.';

    /**
     * The Admin has its own bundle, so an Inertia visit that crosses to or
     * from another subapp (the Site, after signing out) becomes a full page
     * load instead of failing to resolve the page component.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request).'-admin';
    }

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $shared = parent::share($request);

        // Plain confirmations ("Guardado.", "Primero cambia tu clave temporal."),
        // next to the base error/warning/success/info.
        $shared['flash']['status'] = fn () => $request->session()->get('admin.status');

        return array_merge($shared, [
            'auth' => fn (): array => $this->authProps($request->user('admin')),
            'locale' => fn (): string => SetUserLocale::language(app()->getLocale()),
            'translations' => fn (): array => AdminTranslations::for(app()->getLocale()),
            // Sidebar, only on signed-in pages.
            'adminNav' => fn (): ?array => $request->user('admin') ? $this->adminNav($request, $request->user('admin')) : null,
            // Shown once after creating a user or generating their temporary password.
            'temporaryPassword' => fn () => $request->session()->get('admin.temporaryPassword'),
            'commandRunnerAvailable' => fn (): bool => EnsureCommandRunnerIsAvailable::allows($request->user('admin')),
        ]);
    }

    /**
     * The signed-in user, and what they may do: `can()` in Vue
     * (resources/js/admin/lib/can.ts) hides what they can't use. ['*'] for
     * the Super admin.
     *
     * @return array{user: array<string, mixed>|null, can: list<string>}
     */
    private function authProps(?AdminUser $user): array
    {
        if ($user === null) {
            return ['user' => null, 'can' => []];
        }

        $isSuperAdmin = $user->isSuperAdmin();

        return [
            'user' => [
                ...$user->only('id', 'name', 'username', 'email', 'locale'),
                // Signed in with a temporary password: the panel asks for a
                // new one before anything else (ChangeTemporaryPasswordModal).
                'mustChangePassword' => $user->must_change_password,
                'isSuperAdmin' => $isSuperAdmin,
            ],
            'can' => $isSuperAdmin ? ['*'] : $user->getAllPermissions()->pluck('name')->values()->all(),
        ];
    }

    /**
     * The sidebar (App\AdminNavigation): the sections this user may
     * open whose pages exist, with their URL, active state and badge.
     *
     * @return array{home: array{href: string, active: bool}, groups: list<array{label: string, items: list<array<string, mixed>>}>}
     */
    private function adminNav(Request $request, AdminUser $user): array
    {
        $groups = [];

        foreach (AdminNavigation::groupsFor($user) as $group) {
            $items = [];

            foreach ($group['items'] as $item) {
                $href = AdminNavigation::href($item);

                if ($href === null) {
                    continue;
                }

                $items[] = [
                    'label' => $item['label'],
                    'icon' => $item['icon'],
                    'href' => $href,
                    'active' => $request->routeIs(...(array) $item['pattern']),
                    // A count next to the label (unread messages); 0 shows nothing.
                    'badge' => AdminNavigation::badge($item) ?: null,
                    // Outside the Admin's Inertia bundle (Pulse): a full page load.
                    'external' => (bool) ($item['external'] ?? false),
                ];
            }

            if ($items !== []) {
                $groups[] = ['label' => $group['label'], 'items' => $items];
            }
        }

        return [
            'home' => [
                'href' => route('admin.dashboard'),
                'active' => $request->routeIs('admin.dashboard'),
            ],
            'groups' => $groups,
        ];
    }
}
