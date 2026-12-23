<?php

namespace App\Office\Services\Mipg\DocumentManagement;

/**
 * An electronic document already in the disk, with what later proves it did
 * not change.
 */
final readonly class StoredDocument
{
    /**
     * @param  string  $name  the one it is downloaded with
     */
    public function __construct(public string $path, public string $name, public string $mimeType, public int $size, public string $sha256) {}
}
