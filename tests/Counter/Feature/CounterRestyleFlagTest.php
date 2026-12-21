<?php

namespace Tests\Counter\Feature;

use App\Counter\Http\Middleware\HandleInertiaRequests;
use App\Enums\TenantFeature;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Tests\TenantTestCase;

/**
 * The Counter keeps its Bootstrap layout and pages until the tenant turns on
 * `counter-restyle`; then the same pages render from the Tailwind bundle.
 */
class CounterRestyleFlagTest extends TenantTestCase
{
    public function test_the_flag_is_off_by_default(): void
    {
        $this->assertFalse(TenantFeature::CounterRestyle->active());
    }

    public function test_with_the_flag_off_the_counter_keeps_the_bootstrap_root_view(): void
    {
        Http::fake();
        Http::preventStrayRequests();

        foreach (['counter.home' => 'Home', 'counter.login' => 'auth/Login', 'counter.register' => 'auth/Register', 'counter.help.index' => 'help/Index', 'counter.property-tax.index' => 'property-tax/Index'] as $route => $component) {
            $this->get(route($route))
                ->assertOk()
                ->assertViewIs('counter')
                ->assertInertia(fn ($page) => $page->component($component, false));
        }

        Http::assertNothingSent();
    }

    public function test_with_the_flag_on_the_same_pages_render_from_the_tailwind_root_view(): void
    {
        $this->enableTenantFeatures(TenantFeature::CounterRestyle);

        foreach (['counter.home' => 'Home', 'counter.login' => 'auth/Login', 'counter.register' => 'auth/Register', 'counter.help.index' => 'help/Index', 'counter.property-tax.index' => 'property-tax/Index'] as $route => $component) {
            $this->get(route($route))
                ->assertOk()
                ->assertViewIs('counter-tailwind')
                ->assertInertia(fn ($page) => $page->component($component, false));
        }
    }

    public function test_switching_the_flag_changes_the_asset_version_so_open_pages_reload(): void
    {
        $middleware = new HandleInertiaRequests;
        $request = Request::create('/');
        $off = $middleware->version($request);

        $this->enableTenantFeatures(TenantFeature::CounterRestyle);

        $this->assertNotSame($off, $middleware->version($request));
        $this->assertStringEndsWith('-restyle', (string) $middleware->version($request));
    }

    public function test_forcing_the_flag_off_keeps_the_bootstrap_root_view(): void
    {
        $this->enableTenantFeatures(TenantFeature::CounterRestyle);
        config(['features.force_off' => [TenantFeature::CounterRestyle->value]]);

        $this->get(route('counter.home'))->assertOk()->assertViewIs('counter');
    }
}
