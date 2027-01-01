<?php

namespace Tests\Admin\Feature\Identity;

use App\Models\Entity;
use App\Models\IdentityAccount;
use App\Models\IdentityFinancieroUser;
use App\Models\OAuthClient;
use Database\Factories\OAuthClientFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ImportFinancieroUsersCommandTest extends TestCase
{
    use RefreshDatabase;

    private const API = 'https://acme.financiero.test/api/identity-users*';

    private const ANA = ['id' => 7, 'document' => '52.123.456', 'username' => 'APEREZ', 'name' => 'Ana pérez', 'email' => 'ana@acme.gov.co', 'active' => true];

    private const CAJA = ['id' => 9, 'document' => '0', 'username' => 'CAJA', 'name' => 'Caja', 'email' => null, 'active' => false];

    private OAuthClient $client;

    /** @var list<array<string, mixed>> what the fake Financiero lists */
    private array $users = [self::ANA, self::CAJA];

    protected function setUp(): void
    {
        parent::setUp();

        // No tenant: an entity without AMS has a Financiero too.
        $entity = Entity::factory()->create(['slug' => 'acme', 'subdomain' => 'acme', 'name' => 'Alcaldía de Acme', 'tenant_id' => null]);
        $this->client = OAuthClient::factory()->create(['entity_id' => $entity->getKey(), 'service_secret' => OAuthClientFactory::SECRET]);

        Http::preventStrayRequests();
        Http::fake([self::API => fn () => Http::response($this->page($this->users))]);
    }

    public function test_it_copies_the_users_and_opens_the_registration(): void
    {
        $this->import()->assertSuccessful();

        $ana = IdentityFinancieroUser::query()->where('financiero_user_id', 7)->sole();
        $this->assertSame(['52.123.456', '52123456', 'APEREZ', 'Ana pérez', 'ana@acme.gov.co', true], [$ana->document, $ana->document_number, $ana->username, $ana->name, $ana->email, $ana->is_active]);
        $caja = IdentityFinancieroUser::query()->where('financiero_user_id', 9)->sole();
        $this->assertSame([null, null, false], [$caja->document_number, $caja->email, $caja->is_active]);
        $this->assertNotNull($this->client->refresh()->users_imported_at);

        Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer '.OAuthClientFactory::SECRET)
            && $request->hasHeader('Accept', 'application/json')
            && str_ends_with($request->url(), '?after=0&limit=500'));

        $this->import()->expectsOutputToContain('new: 0 · changed: 0 · gone: 0')->assertSuccessful();
        $this->assertSame(2, IdentityFinancieroUser::query()->count());
    }

    public function test_it_reads_every_page(): void
    {
        Http::swap(new Factory);
        Http::fake([self::API => Http::sequence()->push($this->page([self::ANA], 7))->push($this->page([self::CAJA], 9))->push($this->page([]))]);

        $this->import()->assertSuccessful();

        $this->assertSame(2, IdentityFinancieroUser::query()->count());
        Http::assertSentCount(3);
    }

    public function test_a_page_that_fails_changes_nothing(): void
    {
        $this->import();
        $this->client->forceFill(['users_imported_at' => null])->save();

        Http::swap(new Factory);
        Http::fake([self::API => Http::sequence()->push($this->page([[...self::ANA, 'name' => 'Otra']], 7))->push([], 500)]);

        $this->import()->expectsOutputToContain('Alcaldía de Acme: Financiero answered 500')->assertFailed();

        $this->assertSame('Ana pérez', IdentityFinancieroUser::query()->where('financiero_user_id', 7)->value('name'));
        $this->assertTrue(IdentityFinancieroUser::query()->where('financiero_user_id', 7)->value('is_active'));
        $this->assertNull($this->client->refresh()->users_imported_at);
    }

    public function test_a_dry_run_counts_and_writes_nothing(): void
    {
        $this->artisan('identity:import-financiero-users', ['entity' => ['acme'], '--dry-run' => true, '--list' => true])
            ->expectsOutputToContain('read: 2 · new: 2')
            ->expectsOutputToContain('without usable number: CAJA')
            ->assertSuccessful();

        $this->assertSame(0, IdentityFinancieroUser::query()->count());
        $this->assertNull($this->client->refresh()->users_imported_at);
    }

    public function test_a_user_that_is_gone_or_disabled_becomes_inactive(): void
    {
        $this->import();
        $this->users = [[...self::CAJA, 'active' => true]];

        $this->import()->expectsOutputToContain('gone: 1')->assertSuccessful();

        $this->assertFalse(IdentityFinancieroUser::query()->where('financiero_user_id', 7)->value('is_active'));
        $this->assertTrue(IdentityFinancieroUser::query()->where('financiero_user_id', 9)->value('is_active'));
    }

    public function test_a_linked_user_is_refreshed_while_the_number_is_the_same(): void
    {
        $this->link($this->account('52123456'));
        $this->users = [[...self::ANA, 'document' => '52123456-1', 'username' => 'ANAP']];

        $this->import()->expectsOutputToContain('changed number: 0')->assertSuccessful();

        $row = IdentityFinancieroUser::query()->where('financiero_user_id', 7)->sole();
        $this->assertSame(['52123456-1', '52123456', 'ANAP'], [$row->document, $row->document_number, $row->username]);
        $this->assertNotNull($row->identity_account_id);
    }

    public function test_a_linked_user_with_another_persons_number_keeps_its_data(): void
    {
        $this->link($this->account('52123456'));
        $this->users = [[...self::ANA, 'document' => '80999888', 'name' => 'Pedro', 'active' => false]];

        $this->import()->expectsOutputToContain('changed number: 1')->assertSuccessful();

        $row = IdentityFinancieroUser::query()->where('financiero_user_id', 7)->sole();
        $this->assertSame(['52.123.456', 'Ana pérez', false], [$row->document, $row->name, $row->is_active]);
    }

    public function test_a_wrong_number_corrected_to_the_accounts_is_refreshed(): void
    {
        $this->users = [[...self::ANA, 'document' => '0']];
        $this->link($this->account('52123456'));
        $this->users = [self::ANA];

        $this->import()->expectsOutputToContain('changed number: 0')->assertSuccessful();

        $this->assertSame('52.123.456', IdentityFinancieroUser::query()->where('financiero_user_id', 7)->value('document'));
    }

    public function test_the_refresh_never_opens_an_entity(): void
    {
        $this->artisan('identity:import-financiero-users', ['--refresh' => true])->assertSuccessful();
        Http::assertNothingSent();

        $this->client->forceFill(['users_imported_at' => now()])->save();
        $this->artisan('identity:import-financiero-users', ['--refresh' => true])->assertSuccessful();
        $this->assertSame(2, IdentityFinancieroUser::query()->count());
    }

    public function test_one_failure_does_not_stop_the_rest(): void
    {
        OAuthClient::factory()->create(['entity_id' => Entity::factory()->create(['name' => 'Aaa sin secreto'])->getKey()]);
        OAuthClient::factory()->revoked()->create(['entity_id' => Entity::factory()->create(['subdomain' => 'revocada'])->getKey()]);

        $this->artisan('identity:import-financiero-users', ['--all' => true])
            ->expectsOutputToContain('Aaa sin secreto: The client has no Financiero address or no readable secret')
            ->assertFailed();
        $this->assertSame(2, IdentityFinancieroUser::query()->count());

        $this->artisan('identity:import-financiero-users', ['entity' => ['revocada', 'nope', 'acme']])
            ->expectsOutputToContain('revocada: no usable Financiero client')
            ->expectsOutputToContain('nope: no usable Financiero client')
            ->assertFailed();
    }

    public function test_it_asks_for_one_way_of_choosing(): void
    {
        $this->artisan('identity:import-financiero-users')->assertExitCode(2);
        $this->artisan('identity:import-financiero-users', ['--all' => true, '--refresh' => true])->assertExitCode(2);
    }

    public function test_an_answer_outside_the_contract_is_a_failure(): void
    {
        foreach ([[...self::ANA, 'id' => 1], [...self::ANA, 'document' => 52123456], array_diff_key(self::ANA, ['active' => 0])] as $user) {
            $this->users = [$user];
            $this->import()->expectsOutputToContain('does not understand')->assertFailed();
        }

        $this->assertSame(0, IdentityFinancieroUser::query()->count());
    }

    private function import(): mixed
    {
        return $this->artisan('identity:import-financiero-users', ['entity' => ['acme']]);
    }

    private function account(string $number): IdentityAccount
    {
        return IdentityAccount::factory()->create(['document_number' => $number]);
    }

    private function link(IdentityAccount $account): void
    {
        $this->import()->run();
        IdentityFinancieroUser::query()->where('financiero_user_id', 7)->update(['identity_account_id' => $account->getKey(), 'linked_at' => now()->subDay(), 'linked_by' => 'password']);
    }

    /**
     * @param  list<array<string, mixed>>  $users
     * @return array<string, mixed>
     */
    private function page(array $users, ?int $next = null): array
    {
        return ['ok' => true, 'outcome' => 'listed', 'code' => null, 'retryable' => false, 'message' => 'Usuarios.', 'users' => $users, 'next' => $next];
    }
}
