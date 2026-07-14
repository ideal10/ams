<?php

namespace App\Providers;

use App\Models\PersonalAccessToken;
use App\Shared\Services\PiiRedactor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(PiiRedactor::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Model::preventSilentlyDiscardingAttributes(app()->isLocal());

        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);

        InitializeTenancyByDomain::$onFail = function (\Exception $e) {
            return to_route('admin.welcome')->with('error', 'No tenant identified for the current domain, '.$e->getMessage());
        };
    }
}
