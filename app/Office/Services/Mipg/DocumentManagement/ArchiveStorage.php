<?php

namespace App\Office\Services\Mipg\DocumentManagement;

use App\Office\Exceptions\Mipg\DocumentManagement\DocumentManagementException;
use App\Office\Models\Mipg\DocumentManagement\ArchiveDocument;
use App\Office\Models\Mipg\DocumentManagement\ArchiveFile;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The electronic documents of the files, in the tenant's private disk under a
 * random name: they are only read through the controller that checks who asks.
 */
class ArchiveStorage
{
    /** What a file takes: documents, images, mail, audio and video. */
    public const array EXTENSIONS = ['pdf', 'png', 'jpg', 'jpeg', 'tif', 'tiff', 'doc', 'docx', 'odt', 'xls', 'xlsx', 'ods', 'ppt', 'pptx', 'csv', 'txt', 'xml', 'eml', 'msg', 'mp3', 'mp4'];

    /** The ones a browser may show; any other is downloaded, so it never runs as a page of the application. */
    private const array VIEWABLE = ['application/pdf', 'image/png', 'image/jpeg', 'text/plain', 'video/mp4', 'audio/mpeg'];

    private const string ROOT = 'document-management/';

    private const int NAME_LENGTH = 200;

    /** What a request takes, which PHP limits too. */
    public static function maxUploads(): int
    {
        return min(40, (int) ini_get('max_file_uploads') ?: 40);
    }

    public static function isViewable(string $mimeType): bool
    {
        return in_array($mimeType, self::VIEWABLE, true);
    }

    /**
     * @throws DocumentManagementException
     */
    public function store(ArchiveFile $file, UploadedFile $upload): StoredDocument
    {
        return $this->put(self::ROOT.$file->id, $upload);
    }

    /**
     * Stores a file in a folder of the private disk; the other modules of
     * MIPG use it too.
     *
     * @throws DocumentManagementException
     */
    public function put(string $folder, UploadedFile $upload): StoredDocument
    {
        $name = self::safeName($upload->getClientOriginalName());
        $extension = mb_strtolower(pathinfo($name, PATHINFO_EXTENSION));

        if (! in_array($extension, self::EXTENSIONS, true)) {
            throw new DocumentManagementException('document.format', ['name' => $name, 'formats' => implode(', ', self::EXTENSIONS)]);
        }

        $path = $upload->isValid() ? $this->disk()->putFileAs($folder, $upload, Str::random(32).'.'.$extension) : false;

        if (! is_string($path)) {
            throw new DocumentManagementException('document.not_stored', ['name' => $name]);
        }

        return new StoredDocument($path, $name, $this->disk()->mimeType($path) ?: 'application/octet-stream', $this->disk()->size($path), (string) $this->hash($path));
    }

    /**
     * Stores the content of a file brought from Financiero, whatever its
     * format is: one that a browser would run is only ever downloaded.
     *
     * @throws DocumentManagementException
     */
    public function putContents(string $folder, string $name, string $contents): StoredDocument
    {
        $name = self::safeName($name);
        $path = $folder.'/'.Str::random(32).'.'.(preg_replace('/[^a-z0-9]/', '', mb_strtolower(pathinfo($name, PATHINFO_EXTENSION))) ?: 'bin');

        if (! $this->disk()->put($path, $contents)) {
            throw new DocumentManagementException('document.not_stored', ['name' => $name]);
        }

        return new StoredDocument($path, $name, $this->disk()->mimeType($path) ?: 'application/octet-stream', $this->disk()->size($path), (string) $this->hash($path));
    }

    /** Whether the document is in the disk exactly as it was stored. */
    public function isIntact(ArchiveDocument $document): bool
    {
        $hash = $this->hash($document->path);

        return $hash !== null && hash_equals($document->sha256, $hash);
    }

    public function download(ArchiveDocument $document, bool $asAttachment): StreamedResponse
    {
        return $this->serve(new StoredDocument($document->path, $document->original_name, $document->mime_type, $document->size, $document->sha256), $asAttachment);
    }

    public function serve(StoredDocument $document, bool $asAttachment): StreamedResponse
    {
        $isInline = ! $asAttachment && self::isViewable($document->mimeType);
        $headers = [
            'Content-Type' => $isInline ? $document->mimeType : 'application/octet-stream',
            'Content-Length' => (string) $document->size,
            'Content-Disposition' => HeaderUtils::makeDisposition(
                $isInline ? HeaderUtils::DISPOSITION_INLINE : HeaderUtils::DISPOSITION_ATTACHMENT,
                $document->name,
                (string) preg_replace('/[^\x20-\x7E]|[%"\\\\]/u', '_', $document->name),
            ),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-cache',
            'Accept-Ranges' => 'none',
        ];

        // The PDF viewer of the browsers breaks inside a sandboxed document.
        if (! ($isInline && $document->mimeType === 'application/pdf')) {
            $headers['Content-Security-Policy'] = "default-src 'none'; img-src 'self'; media-src 'self'; style-src 'unsafe-inline'; sandbox";
        }

        return response()->stream(function () use ($document): void {
            $stream = $this->disk()->readStream($document->path);
            fpassthru($stream);
            fclose($stream);
        }, 200, $headers);
    }

    /**
     * Removes documents from the disk: those of a save that failed, or of a
     * file whose elimination was approved.
     *
     * @param  list<string>  $paths
     * @return list<string> the ones that could not be removed
     */
    public function delete(array $paths): array
    {
        return array_values(array_filter($paths, fn (string $path): bool => ! rescue(fn (): bool => ! $this->disk()->exists($path) || $this->disk()->delete($path), false)));
    }

    private function hash(string $path): ?string
    {
        $stream = $path === '' ? null : rescue(fn () => $this->disk()->readStream($path), null, false);

        if (! is_resource($stream)) {
            return null;
        }

        $context = hash_init('sha256');
        hash_update_stream($context, $stream);
        fclose($stream);

        return hash_final($context);
    }

    /** Without what a path or a header would read differently, and short enough to be kept. */
    private static function safeName(string $name): string
    {
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F\/\\\\]+/u', '_', mb_scrub($name)));
        $extension = '.'.pathinfo($name, PATHINFO_EXTENSION);

        return mb_strlen($name) <= self::NAME_LENGTH ? $name : mb_substr(pathinfo($name, PATHINFO_FILENAME), 0, max(1, self::NAME_LENGTH - mb_strlen($extension))).$extension;
    }

    private function disk(): Filesystem
    {
        return Storage::disk('local');
    }
}
