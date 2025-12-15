<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Route;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Model::preventSilentlyDiscardingAttributes(app()->isLocal());

        \Stancl\Tenancy\Middleware\InitializeTenancyByDomain::$onFail = function ($exception, $request, $next) {
            return to_route('admin.welcome');
        };

        Route::macro('trashedToggle', function ($prefix, $controller) {
            $resourceRegistrar = app(\Illuminate\Routing\ResourceRegistrar::class);
            $parameterName = $resourceRegistrar->getResourceWildcard($prefix);

            Route::patch("{$prefix}/{{$parameterName}}/trashed", [$controller, 'trashedToggle'])
                ->name("{$prefix}.trashed_toggle")
                ->withTrashed();
        });

        Relation::enforceMorphMap([
            'property_tax_invoice' => \App\Organization\Models\Treasury\PropertyTaxInvoice::class,
            'property_tax_account_statement' => \App\Organization\Models\Treasury\PropertyTaxAccountStatement::class,
        ]);
    }
}
