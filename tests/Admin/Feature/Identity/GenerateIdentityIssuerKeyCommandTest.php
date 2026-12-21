<?php

namespace Tests\Admin\Feature\Identity;

use App\Services\Identity\SigningKey;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Writes keys under a fresh directory in the system temp dir per test; the
 * test leaves them there (the OS cleans the temp dir).
 */
class GenerateIdentityIssuerKeyCommandTest extends TestCase
{
    private string $path;

    protected function setUp(): void
    {
        parent::setUp();

        $this->path = sys_get_temp_dir().'/identity-key-test-'.bin2hex(random_bytes(8)).'/issuer.pem';
        config(['identity.issuer.private_key' => null, 'identity.issuer.private_key_path' => $this->path]);
    }

    public function test_it_writes_a_key_the_issuer_can_sign_with(): void
    {
        $this->artisan('identity:keys')->assertSuccessful();

        $this->assertFileExists($this->path);
        $key = new SigningKey;
        $this->assertSame(['sub' => 'x'], $key->verify($key->sign(['sub' => 'x'])));
    }

    public function test_an_existing_key_is_kept_unless_forced(): void
    {
        $this->artisan('identity:keys')->assertSuccessful();
        $before = File::get($this->path);

        $this->artisan('identity:keys')->assertSuccessful();
        $this->assertSame($before, File::get($this->path));

        $this->artisan('identity:keys', ['--force' => true])->assertSuccessful();
        $this->assertNotSame($before, File::get($this->path));
    }
}
