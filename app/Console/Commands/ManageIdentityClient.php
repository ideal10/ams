<?php

namespace App\Console\Commands;

use App\Models\Entity;
use App\Models\OAuthClient;
use App\Services\Identity\IssuerSettings;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Registers (or updates) the OAuth client of one entity's product and prints
 * the settings that product needs. For Financiero the redirect URIs are
 * derived from the entity's subdomain (`Entity::financieroUrl()`) unless
 * given. A new client, or --rotate-secret, prints a fresh secret once.
 */
class ManageIdentityClient extends Command
{
    protected $signature = 'identity:client
        {entity : Entity id, slug or subdomain}
        {--product=financiero : Product the client is for}
        {--redirect-uri=* : Redirect URIs (default for Financiero: {financiero URL}/identity/callback)}
        {--post-logout-uri=* : Post-logout redirect URIs (default for Financiero: {financiero URL}/auth/login)}
        {--rotate-secret : Issue a new secret for an existing client}
        {--revoke : Revoke the client}';

    protected $description = "Register an entity's product as a client of the identity issuer and print its settings";

    public function handle(): int
    {
        $key = (string) $this->argument('entity');
        $entity = Entity::query()->whereKey($key)->orWhere('slug', $key)->orWhere('subdomain', $key)->first();

        if ($entity === null) {
            $this->error("No entity matches [{$key}].");

            return self::FAILURE;
        }

        $product = Str::lower((string) $this->option('product'));
        $client = OAuthClient::query()->firstOrNew(['entity_id' => $entity->getKey(), 'product' => $product]);

        if ($this->option('revoke')) {
            if (! $client->exists) {
                $this->error('The entity has no client for this product.');

                return self::FAILURE;
            }

            $client->forceFill(['revoked_at' => now()])->save();
            $this->info("Client [{$client->getKey()}] revoked.");

            return self::SUCCESS;
        }

        $base = $product === OAuthClient::PRODUCT_FINANCIERO ? $entity->financieroUrl() : null;
        $redirectUris = $this->option('redirect-uri') ?: ($base === null ? [] : [$base.'/identity/callback']);
        $postLogoutUris = $this->option('post-logout-uri') ?: ($base === null ? [] : [$base.'/auth/login']);

        if ($redirectUris === [] && ! $client->exists) {
            $this->error('Give --redirect-uri: none can be derived for this entity and product.');

            return self::FAILURE;
        }

        $secret = null;

        if (! $client->exists || $this->option('rotate-secret')) {
            $secret = Str::random(48);
            $client->secret = $secret;
        }

        $client->fill([
            'name' => $client->name ?? Str::headline($product).' · '.$entity->name,
            'redirect_uris' => $redirectUris === [] ? $client->redirect_uris : array_values($redirectUris),
            'post_logout_redirect_uris' => $postLogoutUris === [] ? $client->post_logout_redirect_uris : array_values($postLogoutUris),
            'revoked_at' => null,
        ])->save();

        $this->info("Client [{$client->getKey()}] for {$entity->name} ({$product}).");
        $this->line('Redirect URIs: '.implode(', ', $client->redirect_uris));

        if ($secret === null) {
            $this->line('Secret unchanged (use --rotate-secret for a new one).');

            return self::SUCCESS;
        }

        $this->newLine();
        $this->line('Settings for the product (the secret is shown only now):');
        $this->line('IDENTITY_ISSUER='.IssuerSettings::url());
        $this->line('IDENTITY_CLIENT_ID='.$client->getKey());
        $this->line('IDENTITY_CLIENT_SECRET='.$secret);
        $this->line('IDENTITY_REDIRECT_URI='.$client->redirect_uris[0]);
        $this->line('IDENTITY_ENTITY_ID='.$entity->getKey());

        return self::SUCCESS;
    }
}
