<?php

namespace Tests\Private\Feature;

use App\Private\Models\PrivateUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

class EmbedLoginTest extends TenantTestCase
{
    use RefreshDatabase;

    private PrivateUser $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = PrivateUser::create([
            'name' => 'Embed User',
            'username' => 'embed-user',
            'password' => 'irrelevant',
        ]);
    }

    public function test_valid_token_logs_in_and_redirects_to_the_requested_page(): void
    {
        $token = $this->user->createToken('financiero-embed', ['embed-login'], now()->addMinutes(2));

        $this->get('/private/embed/login?token='.urlencode($token->plainTextToken).'&redirect=/private/treasury')
            ->assertRedirect('/private/treasury');

        $this->assertAuthenticatedAs($this->user, 'private');
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_unknown_token_explains_that_the_access_link_is_invalid(): void
    {
        $this->get('/private/embed/login?token=bogus&redirect=/private/treasury')
            ->assertForbidden()
            ->assertSee(__('private.embed_login.invalid_token'));

        $this->assertGuest('private');
    }

    public function test_expired_token_explains_that_the_access_link_is_invalid(): void
    {
        $token = $this->user->createToken('financiero-embed', ['embed-login'], now()->subMinute());

        $this->get('/private/embed/login?token='.urlencode($token->plainTextToken).'&redirect=/private/treasury')
            ->assertForbidden()
            ->assertSee(__('private.embed_login.invalid_token'));

        $this->assertGuest('private');
    }

    public function test_token_without_embed_login_ability_is_rejected(): void
    {
        $token = $this->user->createToken('other', ['property-tax:read'], now()->addMinutes(2));

        $this->get('/private/embed/login?token='.urlencode($token->plainTextToken).'&redirect=/private/treasury')
            ->assertForbidden();

        $this->assertGuest('private');
    }

    public function test_token_is_single_use(): void
    {
        $token = $this->user->createToken('financiero-embed', ['embed-login'], now()->addMinutes(2));
        $url = '/private/embed/login?token='.urlencode($token->plainTextToken).'&redirect=/private/treasury';

        $this->get($url)->assertRedirect('/private/treasury');

        auth('private')->logout();

        $this->get($url)->assertForbidden();
    }
}
