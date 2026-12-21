<?php

namespace App\Console\Commands;

use App\Services\Identity\SigningKey;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Writes the identity issuer's RSA signing key to
 * `identity.issuer.private_key_path` (gitignored under storage/app).
 * Replacing the key invalidates ID tokens already handed out, so an existing
 * file is kept unless --force is given.
 */
class GenerateIdentityIssuerKey extends Command
{
    protected $signature = 'identity:keys {--force : Replace an existing key}';

    protected $description = 'Create the RSA key the identity issuer signs ID tokens with';

    public function handle(): int
    {
        $path = (string) config('identity.issuer.private_key_path');

        if ($path === '') {
            $this->error('identity.issuer.private_key_path is empty.');

            return self::FAILURE;
        }

        if (File::exists($path) && ! $this->option('force')) {
            $this->warn("A key already exists at [{$path}]. Use --force to replace it.");

            return self::SUCCESS;
        }

        File::ensureDirectoryExists(dirname($path), 0700);
        File::put($path, SigningKey::generatePem());
        chmod($path, 0600);

        $this->info("Identity issuer key written to [{$path}].");

        return self::SUCCESS;
    }
}
