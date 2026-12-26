<?php

namespace Tests\Office\Feature\Api\Financiero\Content;

use App\Models\FinancieroServicePrincipal;
use App\Models\Tenant;
use App\Office\Services\Financiero\MintFinancieroServiceToken;
use App\Site\Models\HelpModule;
use Database\Factories\TenantFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TenantTestCase;

/**
 * Who may read the content through the bridge, with real tokens.
 */
class ContentAccessTest extends TenantTestCase
{
    private const string BASE = '/office/api/financiero/content/';

    /** @return array<string, array{string}> */
    public static function endpoints(): array
    {
        return [
            'help modules' => ['help/modules'],
            'help article' => ['help/articles/guia'],
            'help search' => ['help/search?q=guia'],
            'publications' => ['publications'],
            'publication' => ['publications/1'],
        ];
    }

    /** @param  list<string>  $abilities */
    private function token(array $abilities, ?Tenant $tenant = null): string
    {
        return FinancieroServicePrincipal::factory()->create(['tenant_id' => ($tenant ?? $this->tenant)->id])->createToken('financiero', $abilities)->plainTextToken;
    }

    #[DataProvider('endpoints')]
    public function test_it_needs_a_bridge_token(string $endpoint): void
    {
        $this->getJson(self::BASE.$endpoint)->assertUnauthorized();
    }

    #[DataProvider('endpoints')]
    public function test_the_token_needs_the_ability(string $endpoint): void
    {
        $this->withToken($this->token(['property-tax:read', 'payroll:read']))->getJson(self::BASE.$endpoint)->assertForbidden();
    }

    #[DataProvider('endpoints')]
    public function test_the_token_of_another_tenant_is_refused(string $endpoint): void
    {
        $otherTenant = Tenant::withoutEvents(fn () => TenantFactory::new()->create(['id' => (string) Str::ulid()]));
        $this->withToken($this->token(['content:read'], $otherTenant))->getJson(self::BASE.$endpoint)->assertForbidden();
    }

    public function test_the_entity_token_reads_the_central_content(): void
    {
        HelpModule::create(['name' => 'General'])->articles()->create(['title' => 'Guía', 'published' => true]);
        $this->assertFalse(Schema::hasTable('help_modules'), 'the tenant database has no help');

        $this->withToken(app(MintFinancieroServiceToken::class)($this->tenant))
            ->getJson(self::BASE.'help/modules')
            ->assertOk()
            ->assertJsonPath('data.0.articles.0.slug', 'guia');
    }

    public function test_the_content_does_not_use_up_the_allowance_of_the_other_endpoints(): void
    {
        $this->withToken($this->token(['content:read', 'property-tax:read']));

        for ($request = 1; $request <= 3; $request++) {
            $this->getJson(self::BASE.'publications')->assertOk();
        }

        $this->getJson(self::BASE.'publications')->assertOk()->assertHeader('X-RateLimit-Limit', 600)->assertHeader('X-RateLimit-Remaining', 596);
        $this->getJson('/office/api/financiero/health')->assertOk()->assertHeader('X-RateLimit-Limit', 600)->assertHeader('X-RateLimit-Remaining', 599);
    }

    public function test_the_tokens_minted_before_gain_the_ability(): void
    {
        $this->token(['property-tax:read', 'embed-login:write']);
        $this->token(['*']);
        $this->token(['content:read']);
        $central = DB::connection(config('tenancy.database.central_connection'))->table('personal_access_tokens');
        $central->clone()->insert(['tokenable_type' => 'user', 'tokenable_id' => '1', 'name' => 'otro', 'token' => 'x', 'abilities' => '["read"]']);
        $abilities = fn (): array => $central->clone()->orderBy('id')->pluck('abilities')->map(fn (string $json): array => json_decode($json, true))->all();
        $migration = require database_path('migrations/2026_12_26_190100_grant_content_read_to_financiero_tokens.php');

        $migration->up();
        $migration->up();
        $this->assertSame([['property-tax:read', 'embed-login:write', 'content:read'], ['*'], ['content:read'], ['read']], $abilities());

        $migration->down();
        $this->assertSame([['property-tax:read', 'embed-login:write'], ['*'], [], ['read']], $abilities());
    }
}
