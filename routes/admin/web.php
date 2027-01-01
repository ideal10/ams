<?php

use App\Http\Controllers\AdminCommandRunController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\ContactMessageController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ElectronicPaymentSettingController;
use App\Http\Controllers\EntityController;
use App\Http\Controllers\EntityDirectoryController;
use App\Http\Controllers\EntityLevelController;
use App\Http\Controllers\FinancieroBridgeController;
use App\Http\Controllers\HelpArticleController;
use App\Http\Controllers\HelpModuleController;
use App\Http\Controllers\IdentityAccessController;
use App\Http\Controllers\InterestLinkController;
use App\Http\Controllers\PrivacyPolicyController;
use App\Http\Controllers\ProductModuleController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PublicationController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\ServiceController;
use App\Http\Controllers\SupportPhoneController;
use App\Http\Controllers\TenantController;
use App\Http\Controllers\TenantFeatureController;
use App\Http\Controllers\UserController;
use App\Http\Middleware\EnsureCommandRunnerIsAvailable;
use Illuminate\Routing\PendingResourceRegistration;
use Illuminate\Support\Facades\Route;

/*
 * Each section is guarded by its permissions from the roles matrix
 * (App\AdminPermissions): "{section}.view|create|update|delete" on
 * the `admin` guard. The Super admin passes every check (Gate::before).
 */

// index → view, create/store → create, edit/update → update, destroy → delete.
$guard = fn (PendingResourceRegistration $resource, string $section) => $resource
    ->middlewareFor('index', "permission:{$section}.view,admin")
    ->middlewareFor(['create', 'store'], "permission:{$section}.create,admin")
    ->middlewareFor(['edit', 'update'], "permission:{$section}.update,admin")
    ->middlewareFor('destroy', "permission:{$section}.delete,admin");

Route::prefix('admin')->group(function () use ($guard) {
    require __DIR__.'/auth.php';

    Route::middleware(['auth:admin', 'user.locale', 'password.temporary'])->group(function () use ($guard) {
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

        Route::get('profile', [ProfileController::class, 'edit'])->name('profile.edit');
        Route::patch('profile', [ProfileController::class, 'update'])->name('profile.update');

        // Site content.
        Route::post('services/reorder', [ServiceController::class, 'reorder'])->name('services.reorder')->middleware('permission:services.update,admin');
        $guard(Route::resource('services', ServiceController::class)->except('show'), 'services');

        Route::post('clients/reorder', [ClientController::class, 'reorder'])->name('clients.reorder')->middleware('permission:clients.update,admin');
        $guard(Route::resource('clients', ClientController::class)->except('show'), 'clients');

        Route::post('product-modules/images', [ProductModuleController::class, 'uploadImage'])->name('product-modules.images.store')->middleware('permission:product-modules.create|product-modules.update,admin');
        Route::post('product-modules/reorder', [ProductModuleController::class, 'reorder'])->name('product-modules.reorder')->middleware('permission:product-modules.update,admin');
        $guard(Route::resource('product-modules', ProductModuleController::class)->except('show'), 'product-modules');

        Route::middleware('permission:interest-links.update,admin')->group(function () {
            Route::post('interest-links/reorder', [InterestLinkController::class, 'reorder'])->name('interest-links.reorder');
            Route::post('interest-links/sort-by-title', [InterestLinkController::class, 'sortByTitle'])->name('interest-links.sort-by-title');
            Route::patch('interest-links/{interest_link}/toggle', [InterestLinkController::class, 'toggle'])->name('interest-links.toggle');
        });
        $guard(Route::resource('interest-links', InterestLinkController::class)->except('show'), 'interest-links');

        Route::middleware('permission:support-phones.update,admin')->group(function () {
            Route::post('support-phones/reorder', [SupportPhoneController::class, 'reorder'])->name('support-phones.reorder');
            Route::patch('support-phones/{support_phone}/toggle', [SupportPhoneController::class, 'toggle'])->name('support-phones.toggle');
        });
        $guard(Route::resource('support-phones', SupportPhoneController::class)->except('show'), 'support-phones');

        // Financiero: the help its users read (modules, each with its articles)
        // and the general publications of its home page, served by the bridge.
        Route::post('help-modules/reorder', [HelpModuleController::class, 'reorder'])->name('help-modules.reorder')->middleware('permission:help.update,admin');
        $guard(Route::resource('help-modules', HelpModuleController::class)->except('show'), 'help');
        Route::get('help-modules/{help_module}', [HelpArticleController::class, 'index'])->name('help-modules.show')->middleware('permission:help.view,admin');
        Route::post('help-articles/images', [HelpArticleController::class, 'uploadImage'])->name('help-articles.images.store')->middleware('permission:help.create|help.update,admin');
        Route::middleware('permission:help.update,admin')->group(function () {
            Route::post('help-articles/reorder', [HelpArticleController::class, 'reorder'])->name('help-articles.reorder');
            Route::patch('help-articles/{help_article}/toggle', [HelpArticleController::class, 'toggle'])->name('help-articles.toggle');
        });
        $guard(Route::resource('help-articles', HelpArticleController::class)->except(['index', 'show']), 'help');

        Route::post('publications/images', [PublicationController::class, 'uploadImage'])->name('publications.images.store')->middleware('permission:publications.create|publications.update,admin');
        $guard(Route::resource('publications', PublicationController::class)->except('show'), 'publications');

        // Financiero: who may enter each entity's (requests, accounts and their links).
        Route::prefix('acceso-financiero')->name('identity-access.')->group(function () {
            Route::middleware('permission:identity-access.view,admin')->group(function () {
                Route::get('/', [IdentityAccessController::class, 'index'])->name('index');
                Route::get('solicitudes/{accessRequest}', [IdentityAccessController::class, 'show'])->name('show');
                Route::get('cuentas/{account}', [IdentityAccessController::class, 'account'])->name('account');
            });
            Route::middleware('permission:identity-access.update,admin')->group(function () {
                Route::post('solicitudes/{accessRequest}/actualizar', [IdentityAccessController::class, 'refresh'])->name('refresh');
                Route::post('solicitudes/{accessRequest}/aprobar', [IdentityAccessController::class, 'approve'])->name('approve');
                Route::post('solicitudes/{accessRequest}/rechazar', [IdentityAccessController::class, 'refuse'])->name('refuse');
                Route::patch('cuentas/{account}/numero', [IdentityAccessController::class, 'updateNumber'])->name('number');
                Route::delete('vinculos/{user}', [IdentityAccessController::class, 'unlink'])->name('unlink');
            });
        });

        // Contact: messages from the Site's form (Spanish URLs, as on ideal-10.com).
        Route::get('mensajes-contacto', [ContactMessageController::class, 'index'])->name('contact-messages.index')->middleware('permission:contact-messages.view,admin');
        Route::get('mensajes-contacto/{contactMessage}', [ContactMessageController::class, 'show'])->name('contact-messages.show')->middleware('permission:contact-messages.view,admin');
        Route::patch('mensajes-contacto/{contactMessage}/read', [ContactMessageController::class, 'toggleRead'])->name('contact-messages.toggle-read')->middleware('permission:contact-messages.update,admin');
        Route::delete('mensajes-contacto/{contactMessage}', [ContactMessageController::class, 'destroy'])->name('contact-messages.destroy')->middleware('permission:contact-messages.delete,admin');

        // Contact: the data policy (versions, the draft, publishing and withdrawing confirmed by a code).
        Route::get('politica-datos', [PrivacyPolicyController::class, 'index'])->name('privacy-policy.index')->middleware('permission:privacy-policy.view,admin');
        Route::get('politica-datos/versiones/{version}', [PrivacyPolicyController::class, 'show'])->name('privacy-policy.show')->middleware('permission:privacy-policy.view,admin');
        Route::middleware('permission:privacy-policy.update,admin')->group(function () {
            Route::get('politica-datos/borrador', [PrivacyPolicyController::class, 'edit'])->name('privacy-policy.edit');
            Route::put('politica-datos/borrador', [PrivacyPolicyController::class, 'update'])->name('privacy-policy.update');
            Route::delete('politica-datos/borrador', [PrivacyPolicyController::class, 'discard'])->name('privacy-policy.discard');
        });
        Route::middleware('permission:privacy-policy.publish,admin')->group(function () {
            Route::post('politica-datos/publicar/codigo', [PrivacyPolicyController::class, 'sendCode'])->name('privacy-policy.send-code')->middleware('throttle:policy-code');
            Route::post('politica-datos/publicar', [PrivacyPolicyController::class, 'publish'])->name('privacy-policy.publish')->middleware('throttle:policy-publish');
            Route::post('politica-datos/retirar/codigo', [PrivacyPolicyController::class, 'sendWithdrawCode'])->name('privacy-policy.send-withdraw-code')->middleware('throttle:policy-code');
            Route::post('politica-datos/retirar', [PrivacyPolicyController::class, 'withdraw'])->name('privacy-policy.withdraw')->middleware('throttle:policy-publish');
        });

        // Entities: the directory is the index (as on ideal-10.com); tenants
        // (with their domains, portals and modules) are part of the section:
        // they are listed on their own page (ids, features) but edited from
        // their entity, so only the tenant update remains and the old tenant
        // pages lead to the entity.
        Route::get('directorio-entidades', [EntityDirectoryController::class, 'index'])->name('entity-directory.index')->middleware('permission:entities.view,admin');
        // Only GET: Route::redirect() takes every method, and with cached routes
        // (production) it would win over the POST that creates an entity.
        Route::get('entities', fn () => redirect('/admin/directorio-entidades'));
        $guard(Route::resource('entities', EntityController::class)->except(['index', 'show']), 'entities');

        Route::get('tenants', [TenantController::class, 'index'])->name('tenants.index')->middleware('permission:entities.view,admin');
        Route::redirect('tenants/create', '/admin/entities/create');
        $guard(Route::resource('tenants', TenantController::class)->only(['edit', 'update']), 'entities');

        $guard(Route::resource('entity-levels', EntityLevelController::class)->only(['index', 'store', 'update', 'destroy']), 'entity-levels');

        $guard(Route::resource('electronic-payment-settings', ElectronicPaymentSettingController::class)->except('show'), 'electronic-payment-settings');

        // Limited to the users in ADMIN_COMMAND_RUNNER_USERS when set; see config/admin.php.
        Route::middleware(EnsureCommandRunnerIsAvailable::class)->group(function () {
            Route::resource('command-runs', AdminCommandRunController::class)->only(['index', 'store', 'show']);
        });

        Route::prefix('financiero-bridge')->name('financiero-bridge.')->group(function () {
            Route::get('/', [FinancieroBridgeController::class, 'index'])->name('index')->middleware('permission:financiero-bridge.view,admin');
            Route::middleware('permission:financiero-bridge.update,admin')->group(function () {
                Route::put('{tenant}/api-token', [FinancieroBridgeController::class, 'updateApiToken'])->name('api-token');
                Route::post('{tenant}/check', [FinancieroBridgeController::class, 'checkConnectivity'])->name('check');
                Route::post('{tenant}/token', [FinancieroBridgeController::class, 'mintToken'])->name('mint-token');
            });
        });

        // System. Who may manage whom (users) and which roles (roles) is decided in the controllers.
        Route::post('users/{user}/temporary-password', [UserController::class, 'resetPassword'])->name('users.reset-password')->middleware('permission:users.password,admin');
        $guard(Route::resource('users', UserController::class)->except('show'), 'users');

        $guard(Route::resource('roles', RoleController::class)->except('show'), 'roles');

        // Tenant features (TenantFeature), switched per tenant or in batches.
        Route::get('funcionalidades', [TenantFeatureController::class, 'index'])->name('tenant-features.index')->middleware('permission:tenant-features.view,admin');
        Route::put('funcionalidades', [TenantFeatureController::class, 'update'])->name('tenant-features.update')->middleware('permission:tenant-features.update,admin');

        Route::get('auditoria', [AuditLogController::class, 'index'])->name('audit-logs.index')->middleware('permission:audit-logs.view,admin');
    });
});
