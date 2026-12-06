<?php

namespace Tests\Office\Feature;

use App\Office\Models\OfficeUser;
use Tests\TenantTestCase;

class EmbedLoginTest extends TenantTestCase
{
    private OfficeUser $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = OfficeUser::create([
            'name' => 'Embed User',
            'username' => 'embed-user',
            'password' => 'irrelevant',
        ]);
    }

    public function test_valid_token_logs_in_and_redirects_to_the_requested_page(): void
    {
        $token = $this->user->createToken('financiero-embed', ['embed-login'], now()->addMinutes(2));

        $this->get('/office/embed/login?token='.urlencode($token->plainTextToken).'&redirect=/office/treasury')
            ->assertRedirect('/office/treasury');

        $this->assertAuthenticatedAs($this->user, 'office');
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_unknown_token_explains_that_the_access_link_is_invalid(): void
    {
        $this->get('/office/embed/login?token=bogus&redirect=/office/treasury')
            ->assertForbidden()
            ->assertSee(__('office.embed_login.invalid_token'));

        $this->assertGuest('office');
    }

    public function test_expired_token_explains_that_the_access_link_is_invalid(): void
    {
        $token = $this->user->createToken('financiero-embed', ['embed-login'], now()->subMinute());

        $this->get('/office/embed/login?token='.urlencode($token->plainTextToken).'&redirect=/office/treasury')
            ->assertForbidden()
            ->assertSee(__('office.embed_login.invalid_token'));

        $this->assertGuest('office');
    }

    public function test_token_without_embed_login_ability_is_rejected(): void
    {
        $token = $this->user->createToken('other', ['property-tax:read'], now()->addMinutes(2));

        $this->get('/office/embed/login?token='.urlencode($token->plainTextToken).'&redirect=/office/treasury')
            ->assertForbidden();

        $this->assertGuest('office');
    }

    public function test_token_is_single_use(): void
    {
        $token = $this->user->createToken('financiero-embed', ['embed-login'], now()->addMinutes(2));
        $url = '/office/embed/login?token='.urlencode($token->plainTextToken).'&redirect=/office/treasury';

        $this->get($url)->assertRedirect('/office/treasury');

        auth('office')->logout();

        $this->get($url)->assertForbidden();
    }
}
