<?php

namespace Tests\Admin\Feature\Identity;

use App\Http\Controllers\Identity\AuthorizeController;
use App\Models\Entity;
use App\Models\IdentityAccount;
use App\Models\IdentityFinancieroUser;
use App\Models\OAuthClient;
use Database\Factories\OAuthClientFactory;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

/**
 * An entity open for registration, whose Financiero answers what each test
 * says (the JSON of the contract), and Ana, registered with her ID number.
 */
abstract class EntityAccessTestCase extends IdentityIssuerTestCase
{
    protected const ANA = ['id' => 7, 'document' => '52.123.456', 'username' => 'APEREZ', 'name' => 'Ana pérez', 'email' => 'apérez@acme.gov.co', 'active' => true];

    protected function setUp(): void
    {
        parent::setUp();

        $this->client->forceFill(['service_secret' => OAuthClientFactory::SECRET, 'users_imported_at' => now()])->save();
        $this->account->forceFill(['document_number' => '52123456', 'password_changed_at' => now()])->save();
        $this->link->delete();
        Http::preventStrayRequests();
    }

    protected function signInAs(IdentityAccount $account): static
    {
        return $this->actingAs($account, 'identity')->withSession([AuthorizeController::SESSION_AUTH_TIME => now()->getTimestamp()]);
    }

    protected function person(string $number = '52123456'): IdentityAccount
    {
        return IdentityAccount::factory()->create(['document_number' => $number, 'password_changed_at' => now()]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function openEntity(array $attributes = []): Entity
    {
        $entity = Entity::factory()->create($attributes);
        OAuthClient::factory()->open()->create(['entity_id' => $entity->getKey()]);

        return $entity;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function financieroUser(array $attributes = [], ?IdentityAccount $account = null): IdentityFinancieroUser
    {
        $factory = IdentityFinancieroUser::factory();

        return ($account === null ? $factory : $factory->linkedTo($account))->create([
            'entity_id' => $this->entity->getKey(), 'financiero_user_id' => 7, 'document' => '52.123.456', 'username' => 'APEREZ', ...$attributes,
        ]);
    }

    /**
     * What `identity-verify` answers; null is "no coinciden".
     *
     * @param  array<string, mixed>|null  $user
     */
    protected function financieroVerifies(?array $user): void
    {
        $this->financieroAnswers('identity-verify', $user === null
            ? ['ok' => true, 'outcome' => 'not_verified', 'code' => null, 'retryable' => false, 'message' => 'El usuario o la contraseña no coinciden.', 'user' => null]
            : ['ok' => true, 'outcome' => 'verified', 'code' => null, 'retryable' => false, 'message' => 'Usuario verificado.', 'user' => $user]);
    }

    /**
     * @param  array<string, mixed>|string  $body
     * @param  array<string, string>  $headers
     */
    protected function financieroAnswers(string $endpoint, array|string $body, int $status = 200, array $headers = []): void
    {
        Http::swap(new HttpFactory);
        Http::preventStrayRequests();
        Http::fake(["https://acme.financiero.test/api/{$endpoint}*" => Http::response($body, $status, $headers)]);
    }

    protected function verify(?Entity $entity = null, string $username = 'aperez'): TestResponse
    {
        return $this->post($this->issuer('entities/'.($entity ?? $this->entity)->getKey().'/verify'), ['username' => $username, 'password' => 'su clave vieja']);
    }
}
