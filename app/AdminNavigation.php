<?php

namespace App;

use App\Http\Middleware\EnsureCommandRunnerIsAvailable;
use App\Models\AdminUser;
use App\Models\Entity;
use App\Models\EntityLevel;
use App\Models\IdentityAccessRequest;
use App\Models\Tenant;
use App\Site\Models\Client;
use App\Site\Models\ContactMessage;
use App\Site\Models\HelpArticle;
use App\Site\Models\InterestLink;
use App\Site\Models\PrivacyPolicyVersion;
use App\Site\Models\ProductModule;
use App\Site\Models\Publication;
use App\Site\Models\Service;
use App\Site\Models\SupportPhone;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\PermissionRegistrar;

/**
 * Grouped Admin sidebar sections (ported from ideal-10.com). Single source of
 * truth for the sidebar, the dashboard quick links and counts, and the
 * sections of the roles matrix (`AdminPermissions`).
 *
 * Each item holds route NAMES, never URLs, so building the structure needs
 * no route to exist; `href()` resolves an item's URL when it is rendered.
 *
 * Item keys:
 * - `label`, `icon`: what the sidebar shows (labels follow the request locale);
 * - `index`: route name the item opens; `pattern`: route name pattern(s) that
 *   mark it active;
 * - `edit` (optional): route a recent change opens, when it is not the index
 *   route with ".edit";
 * - `model` (optional): counted on the dashboard and source of its recent
 *   changes; `recent` => false leaves it out of the recent changes;
 * - `badge` (optional): closure giving a count shown next to the label;
 * - `external` (optional): a page outside the Admin's Inertia bundle (full
 *   page load);
 * - `permission`: the section's key in the roles matrix, with the `actions`
 *   it offers (view, create, update and delete by default); an item with
 *   `superAdmin` => true is for the Super admin only and stays out of the
 *   matrix; an item reusing an earlier item's key (Tenants, under the
 *   entities' permissions) adds no row of its own;
 * - `available` (instead of `permission`): closure deciding who may open the
 *   item, for a section gated by configuration rather than by role (the
 *   command runner); it stays out of the matrix.
 */
class AdminNavigation
{
    /**
     * @return list<array{label: string, items: list<array<string, mixed>>}>
     */
    public static function groups(): array
    {
        return [
            [
                'label' => __('Entidades'),
                'items' => [
                    // The directory is the index: tenant, domains, portals and modules are edited from each entity.
                    ['label' => __('Directorio de entidades'), 'icon' => 'squares', 'index' => 'admin.entity-directory.index', 'edit' => 'admin.entities.edit', 'pattern' => ['admin.entity-directory.*', 'admin.entities.*'], 'model' => Entity::class, 'permission' => 'entities'],
                    // The tenants list shares the entities' permissions; a tenant is edited from its entity.
                    ['label' => __('Tenants'), 'icon' => 'circle-stack', 'index' => 'admin.tenants.index', 'pattern' => 'admin.tenants.*', 'model' => Tenant::class, 'recent' => false, 'permission' => 'entities'],
                    ['label' => __('Niveles de entidad'), 'icon' => 'layers', 'index' => 'admin.entity-levels.index', 'pattern' => 'admin.entity-levels.*', 'model' => EntityLevel::class, 'recent' => false, 'permission' => 'entity-levels'],
                ],
            ],
            [
                'label' => __('Contenido'),
                'items' => [
                    ['label' => __('Servicios'), 'icon' => 'briefcase', 'index' => 'admin.services.index', 'pattern' => 'admin.services.*', 'model' => Service::class, 'permission' => 'services'],
                    ['label' => __('Clientes'), 'icon' => 'users', 'index' => 'admin.clients.index', 'pattern' => 'admin.clients.*', 'model' => Client::class, 'permission' => 'clients'],
                    ['label' => __('Componentes'), 'icon' => 'cube', 'index' => 'admin.product-modules.index', 'pattern' => 'admin.product-modules.*', 'model' => ProductModule::class, 'permission' => 'product-modules'],
                    ['label' => __('Enlaces de interés'), 'icon' => 'link', 'index' => 'admin.interest-links.index', 'pattern' => 'admin.interest-links.*', 'model' => InterestLink::class, 'permission' => 'interest-links'],
                    ['label' => __('Teléfonos de contacto'), 'icon' => 'phone', 'index' => 'admin.support-phones.index', 'pattern' => 'admin.support-phones.*', 'model' => SupportPhone::class, 'permission' => 'support-phones'],
                ],
            ],
            [
                'label' => __('Contacto'),
                'items' => [
                    ['label' => __('Mensajes de contacto'), 'icon' => 'envelope', 'index' => 'admin.contact-messages.index', 'pattern' => 'admin.contact-messages.*', 'model' => ContactMessage::class, 'recent' => false, 'permission' => 'contact-messages', 'actions' => ['view', 'update', 'delete', 'notify'], 'badge' => fn (): int => ContactMessage::unread()->count()],
                    ['label' => __('Política de datos'), 'icon' => 'document-text', 'index' => 'admin.privacy-policy.index', 'pattern' => 'admin.privacy-policy.*', 'model' => PrivacyPolicyVersion::class, 'recent' => false, 'permission' => 'privacy-policy', 'actions' => ['view', 'update', 'publish']],
                ],
            ],
            [
                // Help and publications are written here for every Financiero, which reads them through the bridge (routes/office/financiero.php).
                'label' => __('Financiero'),
                'items' => [
                    // The list of help modules; each opens its articles.
                    ['label' => __('Ayuda'), 'icon' => 'question-mark-circle', 'index' => 'admin.help-modules.index', 'edit' => 'admin.help-articles.edit', 'pattern' => ['admin.help-modules.*', 'admin.help-articles.*'], 'model' => HelpArticle::class, 'permission' => 'help'],
                    ['label' => __('Publicaciones'), 'icon' => 'megaphone', 'index' => 'admin.publications.index', 'pattern' => 'admin.publications.*', 'model' => Publication::class, 'permission' => 'publications'],
                    // Whoever may update here can give access to any entity's Financiero.
                    ['label' => __('Acceso a Financiero'), 'icon' => 'key', 'index' => 'admin.identity-access.index', 'pattern' => 'admin.identity-access.*', 'permission' => 'identity-access', 'actions' => ['view', 'update'], 'badge' => fn (): int => IdentityAccessRequest::query()->open()->count()],
                ],
            ],
            [
                'label' => __('Integraciones'),
                'items' => [
                    ['label' => __('Pagos electrónicos'), 'icon' => 'credit-card', 'index' => 'admin.electronic-payment-settings.index', 'pattern' => 'admin.electronic-payment-settings.*', 'permission' => 'electronic-payment-settings'],
                    ['label' => __('Puente Financiero'), 'icon' => 'arrows-right-left', 'index' => 'admin.financiero-bridge.index', 'pattern' => 'admin.financiero-bridge.*', 'permission' => 'financiero-bridge', 'actions' => ['view', 'update']],
                ],
            ],
            [
                'label' => __('Sistema'),
                'items' => [
                    ['label' => __('Usuarios'), 'icon' => 'shield-check', 'index' => 'admin.users.index', 'pattern' => 'admin.users.*', 'model' => AdminUser::class, 'permission' => 'users', 'actions' => ['view', 'create', 'update', 'delete', 'password']],
                    ['label' => __('Roles'), 'icon' => 'key', 'index' => 'admin.roles.index', 'pattern' => 'admin.roles.*', 'model' => app(PermissionRegistrar::class)->getRoleClass(), 'recent' => false, 'permission' => 'roles'],
                    ['label' => __('Auditoría'), 'icon' => 'clipboard', 'index' => 'admin.audit-logs.index', 'pattern' => 'admin.audit-logs.*', 'model' => Activity::class, 'recent' => false, 'permission' => 'audit-logs', 'actions' => ['view']],
                    ['label' => __('Funcionalidades'), 'icon' => 'adjustments', 'index' => 'admin.tenant-features.index', 'pattern' => 'admin.tenant-features.*', 'permission' => 'tenant-features', 'actions' => ['view', 'update']],
                    ['label' => __('Monitoreo'), 'icon' => 'chart-bar', 'index' => 'pulse', 'pattern' => ['pulse', 'telescope'], 'external' => true, 'permission' => 'monitoring', 'actions' => ['view']],
                    // Off unless ADMIN_COMMAND_RUNNER_ENABLED, and limited to ADMIN_COMMAND_RUNNER_USERS (config/admin.php).
                    ['label' => __('Ejecutar comandos'), 'icon' => 'command-line', 'index' => 'admin.command-runs.index', 'pattern' => 'admin.command-runs.*', 'available' => fn (AdminUser $user): bool => EnsureCommandRunnerIsAvailable::allows($user)],
                ],
            ],
        ];
    }

    /**
     * The groups with only the items this user may open; empty groups are
     * dropped. What the sidebar and the dashboard show.
     *
     * @return list<array{label: string, items: list<array<string, mixed>>}>
     */
    public static function groupsFor(?AdminUser $user): array
    {
        $groups = array_map(fn (array $group): array => [
            ...$group,
            'items' => array_values(array_filter($group['items'], fn (array $item): bool => static::canOpen($user, $item))),
        ], static::groups());

        return array_values(array_filter($groups, fn (array $group): bool => $group['items'] !== []));
    }

    /**
     * @param  array<string, mixed>  $item
     */
    public static function canOpen(?AdminUser $user, array $item): bool
    {
        if ($user === null) {
            return false;
        }

        if (($item['available'] ?? null) instanceof Closure) {
            return ($item['available'])($user);
        }

        return ($item['superAdmin'] ?? false)
            ? $user->isSuperAdmin()
            : $user->can($item['permission'].'.view');
    }

    /**
     * The URL an item opens, or null while its route is not registered (a
     * section whose pages are not built yet, or Pulse when it is disabled).
     *
     * @param  array<string, mixed>  $item
     */
    public static function href(array $item): ?string
    {
        return Route::has($item['index']) ? route($item['index']) : null;
    }

    /**
     * The item's badge count, if it has one.
     *
     * @param  array<string, mixed>  $item
     */
    public static function badge(array $item): ?int
    {
        return ($item['badge'] ?? null) instanceof Closure ? ($item['badge'])() : null;
    }

    /**
     * Every item, flattened, in sidebar order.
     *
     * @return list<array<string, mixed>>
     */
    public static function items(): array
    {
        return array_merge(...array_map(fn (array $group): array => $group['items'], static::groups()));
    }

    /**
     * The item whose `model` is this class, if any.
     *
     * @param  class-string<Model>  $model
     * @return array<string, mixed>|null
     */
    public static function itemFor(string $model): ?array
    {
        foreach (static::items() as $item) {
            if (($item['model'] ?? null) === $model) {
                return $item;
            }
        }

        return null;
    }
}
