<?php

namespace Tests\Private\Unit;

use App\Console\Commands\MigrateDFU;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Unit tests for MigrateDFU's 'firma'/'imagen' value classification: raw base64
 * (with or without a data URI prefix) vs a v0.1 storage-relative path.
 */
class MigrateDFUImageDecodingTest extends TestCase
{
    private function decode(string $raw): ?string
    {
        $method = new ReflectionMethod(MigrateDFU::class, 'decodeTenantImageBinary');

        return $method->invoke(new MigrateDFU, $raw);
    }

    private function extension(string $binary): ?string
    {
        $method = new ReflectionMethod(MigrateDFU::class, 'detectImageExtension');

        return $method->invoke(new MigrateDFU, $binary);
    }

    private function onePixelPng(): string
    {
        return base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='
        );
    }

    public function test_decodes_raw_base64_png(): void
    {
        $binary = $this->decode(base64_encode($this->onePixelPng()));

        $this->assertSame($this->onePixelPng(), $binary);
        $this->assertSame('png', $this->extension($binary));
    }

    public function test_decodes_data_uri_prefixed_base64(): void
    {
        $dataUri = 'data:image/png;base64,'.base64_encode($this->onePixelPng());

        $this->assertSame($this->onePixelPng(), $this->decode($dataUri));
    }

    public function test_storage_path_is_not_treated_as_image_data(): void
    {
        $this->assertNull($this->decode('tenants/9f2c1a/imagen.png'));
    }

    public function test_plain_non_image_string_is_rejected(): void
    {
        $this->assertNull($this->decode('not an image'));
    }
}
