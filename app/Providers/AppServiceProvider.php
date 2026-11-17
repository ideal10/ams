<?php

namespace App\Providers;

use App\Services\Pdf\DomPdfDriver;
use App\Services\PiiRedactor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\ServiceProvider;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(PiiRedactor::class);

        // Resolved here, before tenancy suffixes storage_path(), so every tenant shares one font cache.
        $fontCachePath = storage_path('fonts');

        $this->app->singleton('laravel-pdf.driver.dompdf', fn (): DomPdfDriver => new DomPdfDriver(
            config('laravel-pdf.dompdf', []),
            $fontCachePath,
            resource_path('fonts'),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Model::preventSilentlyDiscardingAttributes(app()->isLocal() || app()->runningUnitTests());

        InitializeTenancyByDomain::$onFail = function (\Exception $e) {
            return to_route('admin.welcome')->with('error', 'No tenant identified for the current domain, '.$e->getMessage());
        };
    }
}
