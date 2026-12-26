<?php

namespace App\Site\Models\Concerns;

use App\Site\Support\Markdown;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Images inserted with the Markdown editor's "Insertar imagen" (see
 * App\Http\Controllers\Concerns\UploadsEditorImages). They live on the
 * public disk, in the model's IMAGE_DIRECTORY, and are referenced from its
 * `content` as /storage/{IMAGE_DIRECTORY}/…: the ones a save drops from the
 * content are deleted, and all of them when the record is deleted, unless
 * another record of the same model still shows them.
 *
 * The model defines `public const IMAGE_DIRECTORY`.
 */
trait HasEditorImages
{
    protected static function bootHasEditorImages(): void
    {
        static::updated(function (self $model): void {
            if ($model->wasChanged('content')) {
                $model->deleteUnusedImages(array_diff(
                    static::uploadedImages($model->getOriginal('content')),
                    static::uploadedImages($model->content),
                ));
            }
        });

        static::deleted(function (self $model): void {
            $model->deleteUnusedImages(static::uploadedImages($model->content));
        });
    }

    /**
     * The content as HTML for Financiero (App\Site\Support\Markdown, raw HTML
     * stripped). Uploaded images (/storage/{IMAGE_DIRECTORY}/…) get the
     * central address (app.url), since Financiero shows them from another host.
     */
    public function contentHtml(): string
    {
        $directory = '/storage/'.static::IMAGE_DIRECTORY.'/';

        return str_replace('="'.$directory, '="'.rtrim(config('app.url'), '/').$directory, Markdown::render($this->content));
    }

    /**
     * URLs of editor-uploaded images (/storage/{IMAGE_DIRECTORY}/…) in a
     * content. Images elsewhere (e.g. /assets/img/…, part of the codebase)
     * are never touched.
     *
     * @return list<string>
     */
    public static function uploadedImages(?string $content): array
    {
        preg_match_all('#/storage/'.static::IMAGE_DIRECTORY.'/[A-Za-z0-9._-]+#', (string) $content, $matches);

        return array_values(array_unique($matches[0]));
    }

    /**
     * Delete editor-uploaded images no record uses anymore, e.g. uploaded
     * and then never saved. Only files older than `$minAgeHours`, so an image
     * someone just inserted in a form they haven't saved yet is left alone.
     *
     * @return int how many files were deleted
     */
    public static function pruneUnusedImages(int $minAgeHours = 24): int
    {
        $disk = Storage::disk('public');
        $cutoff = now()->subHours($minAgeHours)->getTimestamp();
        $deleted = 0;

        foreach ($disk->files(static::IMAGE_DIRECTORY) as $path) {
            if ($disk->lastModified($path) > $cutoff) {
                continue;
            }

            $used = static::query()->where('content', 'like', '%/storage/'.$path.'%')->exists();

            if (! $used && $disk->delete($path)) {
                $deleted++;
            }
        }

        return $deleted;
    }

    /**
     * Delete these uploaded images unless another record still shows them
     * (e.g. the Markdown was copied from one record to another).
     *
     * @param  list<string>  $urls
     */
    private function deleteUnusedImages(array $urls): void
    {
        foreach ($urls as $url) {
            $usedElsewhere = static::query()
                ->whereKeyNot($this->getKey())
                ->where('content', 'like', '%'.$url.'%')
                ->exists();

            if (! $usedElsewhere) {
                Storage::disk('public')->delete(Str::after($url, '/storage/'));
            }
        }
    }
}
