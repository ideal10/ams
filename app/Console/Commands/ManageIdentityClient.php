<?php

namespace App\Console\Commands;

use App\Models\Entity;
use App\Models\OAuthClient;
use App\Services\Identity\IssuerSettings;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Registers (or updates) the OAuth client of one entity's product and prints
 * the settings that product needs. The redirect URIs are derived from the
 * entity's hosts unless given: `Entity::financieroUrl()` for Financiero,
 * `Entity::officeUrl()` for Office. A new client, or --rotate-secret, prints
 * a fresh secret once. An Office client switches the entity's Office to
 * signing in through IDEAL.10; revoking it switches it back.
 */
class ManageIdentityClient extends Command
{
    protected $signature = 'identity:client
        {entity : Entity id, slug or subdomain}
        {--product=financiero : Product the client is for (financiero, office)}
        {--redirect-uri=* : Redirect URIs (default: the Financiero URL + /identity/callback, or the Office URL + /sso/callback)}
        {--post-logout-uri=* : Post-logout redirect URIs (default: the Financiero URL + /auth/login, or the Office URL + /login)}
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

        [$base, $callbackPath, $loginPath] = match ($product) {
            OAuthClient::PRODUCT_FINANCIERO => [$entity->financieroUrl(), '/identity/callback', '/auth/login'],
            OAuthClient::PRODUCT_OFFICE => [$entity->officeUrl(), '/sso/callback', '/login'],
            default => [null, '', ''],
        };
        $redirectUris = $this->option('redirect-uri') ?: ($base === null ? [] : [$base.$callbackPath]);
        $postLogoutUris = $this->option('post-logout-uri') ?: ($base === null ? [] : [$base.$loginPath]);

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

        if ($product === OAuthClient::PRODUCT_OFFICE) {
            // Office redeems its codes in process (IdentitySignInController):
            // it needs no settings and never sends the secret.
            $this->line("The entity's Office now signs in through IDEAL.10 only (no username and password form).");

            return self::SUCCESS;
        }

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
