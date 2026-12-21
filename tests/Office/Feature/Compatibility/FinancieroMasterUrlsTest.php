<?php

namespace Tests\Office\Feature\Compatibility;

use App\Office\Models\OfficeUser;
use Database\Factories\FinancieroServicePrincipalFactory;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Str;
use Tests\TenantTestCase;

/**
 * Financiero's released code still calls AMS under `/private`: its bridge
 * client prefixes every call with `/private/api/financiero`, and its embedded
 * pages go through `/private/embed/login` with `redirect=/private/...`. These
 * tests replay those calls so the Office rename can ship before Financiero
 * moves to the `/office` URLs.
 */
class FinancieroMasterUrlsTest extends TenantTestCase
{
    /**
     * Paths Financiero passes to `Embed::create()`.
     *
     * @var list<string>
     */
    private const EMBEDDED_PATHS = [
        'private/human_resources/payroll_sheets',
        'private/treasury',
        'private/treasury/account_statements',
        'private/treasury/authorized_invoices',
        'private/treasury/clearance_certificates',
        'private/treasury/forgiveness',
        'private/treasury/invoices',
        'private/treasury/mass_account_statement_generations',
        'private/treasury/persuasive_invoice_generations',
        'private/treasury/persuasive_invoices',
        'private/treasury/predial_igac_updates',
        'private/treasury/property_tax',
        'private/treasury/property_tax/settings/statutes',
        'private/treasury/update_igac',
    ];

    public function test_every_bridge_route_is_also_served_under_private(): void
    {
        $routes = collect(app('router')->getRoutes()->getRoutes());
        $bridge = $routes->filter(fn (Route $route): bool => str_starts_with((string) $route->getName(), 'office.api.financiero.'));

        $this->assertNotEmpty($bridge);

        foreach ($bridge as $route) {
            $alias = app('router')->getRoutes()->getByName(Str::replaceFirst('office.api.', 'office.api.legacy.', $route->getName()));

            $this->assertNotNull($alias, "No /private alias for {$route->getName()}.");
            $this->assertSame(Str::replaceFirst('office/', 'private/', $route->uri()), $alias->uri());
            $this->assertSame($route->methods(), $alias->methods());
            $this->assertSame($route->getActionName(), $alias->getActionName());
            $this->assertSame($route->gatherMiddleware(), $alias->gatherMiddleware());
        }
    }

    public function test_bridge_requires_the_service_token_under_private(): void
    {
        $this->getJson('/private/api/financiero/health')->assertUnauthorized();
    }

    public function test_bridge_answers_the_service_token_under_private(): void
    {
        $token = FinancieroServicePrincipalFactory::new()
            ->create(['tenant_id' => $this->tenant->id])
            ->createToken('financiero', [])->plainTextToken;

        $this->withToken($token)->getJson('/private/api/financiero/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('tenant', $this->tenant->id);
    }

    public function test_embedded_page_opens_through_the_private_login_link(): void
    {
        OfficeUser::create(['name' => 'Embed User', 'username' => 'embed-user', 'password' => 'irrelevant']);

        $token = FinancieroServicePrincipalFactory::new()
            ->create(['tenant_id' => $this->tenant->id])
            ->createToken('financiero', ['embed-login:write'])->plainTextToken;

        $embedToken = $this->withToken($token)
            ->postJson('/private/api/financiero/embed-tokens', ['username' => 'embed-user', 'name' => 'Embed User'])
            ->assertOk()
            ->json('token');

        $query = http_build_query(['token' => $embedToken, 'redirect' => '/private/treasury?embedded=1']);

        $this->get('/private/embed/login?'.$query)
            ->assertRedirect(url('/office/embed/login?'.$query));

        $this->get('/office/embed/login?'.$query)
            ->assertRedirect('/private/treasury?embedded=1');

        $this->get('/private/treasury?embedded=1')
            ->assertRedirect(url('/office/treasury?embedded=1'));

        $this->assertAuthenticated('office');
    }

    public function test_every_embedded_path_redirects_to_an_office_page(): void
    {
        foreach (self::EMBEDDED_PATHS as $path) {
            $officePath = Str::replaceFirst('private/', 'office/', $path);

            $this->get("/{$path}?embedded=1")->assertRedirect(url("/{$officePath}?embedded=1"));

            $route = app('router')->getRoutes()->match(Request::create(url("/{$officePath}")));

            $this->assertStringStartsWith('office.', (string) $route->getName(), "/{$officePath} has no Office page.");
        }
    }

    public function test_bare_private_redirects_to_the_office_root(): void
    {
        $this->get('/private')->assertRedirect(url('/office'));
    }
}
