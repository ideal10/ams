<?php

namespace Database\Factories;

use App\Models\Entity;
use App\Models\OAuthClient;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OAuthClient>
 */
class OAuthClientFactory extends Factory
{
    protected $model = OAuthClient::class;

    /** The plain secret every factory client gets. */
    public const SECRET = 'client-secret';

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'entity_id' => Entity::factory(),
            'product' => OAuthClient::PRODUCT_FINANCIERO,
            'name' => 'Financiero',
            'secret' => self::SECRET,
            'redirect_uris' => ['https://acme.financiero.test/identity/callback'],
            'post_logout_redirect_uris' => ['https://acme.financiero.test/auth/login'],
            'revoked_at' => null,
        ];
    }

    /** Its Financiero's users were imported, so people can register. */
    public function open(): static
    {
        return $this->state(fn (): array => ['service_secret' => self::SECRET, 'users_imported_at' => now()]);
    }

    public function revoked(): static
    {
        return $this->state(fn (): array => ['revoked_at' => now()]);
    }
}
