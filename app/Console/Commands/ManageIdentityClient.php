<?php

namespace App\Console\Commands;

use App\Models\Entity;
use App\Models\OAuthClient;
use App\Services\Identity\IssuerSettings;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Registers the OAuth client of one product for one or more entities and
 * prints the settings that product needs. A new client's addresses are
 * derived from the entity's hosts unless given: `Entity::financieroUrl()` for
 * Financiero, `Entity::officeUrl()` for Office. Running it again changes
 * nothing that is not asked for: the addresses, the secret and a revocation
 * stay. A new client, or --rotate-secret, prints a fresh secret once.
 *
 * An Office client switches the entity's Office to signing in through
 * IDEAL.10; revoking it switches it back. There is no option for every
 * entity: one without a Financiero would be offered when people register.
 */
class ManageIdentityClient extends Command
{
    protected $signature = 'identity:client
        {entity* : Entity ids, slugs or subdomains}
        {--product=financiero : Product the client is for (financiero, office)}
        {--redirect-uri=* : Redirect URIs (new client: the Financiero URL + /identity/callback, or the Office URL + /sso/callback)}
        {--post-logout-uri=* : Post-logout redirect URIs (new client: the Financiero URL + /auth/login, or the Office URL + /login)}
        {--rotate-secret : Issue a new secret for an existing client, and restore it if it was revoked}
        {--revoke : Revoke the client}';

    protected $description = 'Register the product of one or more entities as a client of the identity issuer and print its settings';

    /** Options that mean something for one entity only. */
    private const SINGLE = ['redirect-uri', 'post-logout-uri', 'rotate-secret', 'revoke'];

    public function handle(): int
    {
        /** @var list<string> $keys */
        $keys = array_values(array_unique($this->argument('entity')));
        $single = array_filter(self::SINGLE, fn (string $option): bool => (bool) $this->option($option));

        if (count($keys) > 1 && $single !== []) {
            $this->error('Give one entity with --'.implode(', --', $single).'.');

            return self::FAILURE;
        }

        // One that fails does not stop the rest.
        $failed = array_filter($keys, fn (string $key): bool => ! $this->register($key));

        return $failed === [] ? self::SUCCESS : self::FAILURE;
    }

    private function register(string $key): bool
    {
        $entity = Entity::findByKey($key);

        if ($entity === null) {
            $this->error("No entity matches [{$key}].");

            return false;
        }

        $product = Str::lower((string) $this->option('product'));
        $client = OAuthClient::query()->firstOrNew(['entity_id' => $entity->getKey(), 'product' => $product]);

        if ($this->option('revoke')) {
            return $this->revoke($client);
        }

        if ($client->revoked_at !== null && ! $this->option('rotate-secret')) {
            $this->warn("Client [{$client->getKey()}] for {$entity->name} ({$product}) is revoked and stays so: --rotate-secret restores it with a new secret.");

            return true;
        }

        [$base, $callbackPath, $loginPath] = $client->exists ? [null, '', ''] : match ($product) {
            OAuthClient::PRODUCT_FINANCIERO => [$entity->financieroUrl(), '/identity/callback', '/auth/login'],
            OAuthClient::PRODUCT_OFFICE => [$entity->officeUrl(), '/sso/callback', '/login'],
            default => [null, '', ''],
        };
        $redirectUris = $this->option('redirect-uri') ?: ($base === null ? [] : [$base.$callbackPath]);
        $postLogoutUris = $this->option('post-logout-uri') ?: ($base === null ? [] : [$base.$loginPath]);

        if ($redirectUris === [] && ! $client->exists) {
            $this->error("Give --redirect-uri: none can be derived for [{$key}] and this product.");

            return false;
        }

        $secret = null;

        if (! $client->exists || $this->option('rotate-secret')) {
            $secret = Str::random(48);
            $client->secret = $secret;
            $client->service_secret = $secret;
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

            return true;
        }

        if ($secret === null) {
            $this->line('Secret unchanged (use --rotate-secret for a new one).');

            return true;
        }

        $this->newLine();
        $this->line('Settings for the product (the secret is shown only now):');
        $this->line('IDENTITY_ISSUER='.IssuerSettings::url());
        $this->line('IDENTITY_CLIENT_ID='.$client->getKey());
        $this->line('IDENTITY_CLIENT_SECRET='.$secret);
        $this->line('IDENTITY_REDIRECT_URI='.$client->redirect_uris[0]);
        $this->line('IDENTITY_ENTITY_ID='.$entity->getKey());

        if ($product === OAuthClient::PRODUCT_FINANCIERO && filled($entity->subdomain)) {
            $this->newLine();
            $this->line('In its Financiero (it reads the secret from standard input):');
            $this->line("php identity-configure --tenant={$entity->subdomain} --client-id={$client->getKey()} --client-secret=- --redirect-uri={$client->redirect_uris[0]} --entity-id={$entity->getKey()}");
        }

        $this->newLine();

        return true;
    }

    private function revoke(OAuthClient $client): bool
    {
        if (! $client->exists) {
            $this->error('The entity has no client for this product.');

            return false;
        }

        $client->forceFill(['revoked_at' => now()])->save();
        $this->info("Client [{$client->getKey()}] revoked.");

        return true;
    }
}
