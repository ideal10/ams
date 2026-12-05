<?php

namespace App\Site\Models;

use App\Models\Concerns\AuditsChanges;
use App\Site\Models\Concerns\HasManualOrder;
use App\Site\Support\Icons;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProductModule extends Model
{
    use AuditsChanges, HasFactory, HasManualOrder;

    protected $fillable = [
        'slug',
        'name',
        'body',
        'icon',
        'wide',
        'content',
        'order',
    ];

    protected $casts = [
        'wide' => 'boolean',
        'order' => 'integer',
    ];

    protected static function booted(): void
    {
        // The slug is the public URL (/componentes/{slug}): generated once from
        // the name and never edited, so renaming a product module can't break links.
        static::creating(function (ProductModule $productModule) {
            if (blank($productModule->slug)) {
                $productModule->slug = static::uniqueSlug($productModule->name);
            }
        });

        // Images inserted with the editor's "Insertar imagen" live in
        // storage/app/public/product-modules: delete the ones a save drops from the
        // content, and all of them when the product module is deleted.
        static::updated(function (ProductModule $productModule) {
            if ($productModule->wasChanged('content')) {
                $productModule->deleteUnusedImages(array_diff(
                    static::uploadedImages($productModule->getOriginal('content')),
                    static::uploadedImages($productModule->content),
                ));
            }
        });

        static::deleted(function (ProductModule $productModule) {
            $productModule->deleteUnusedImages(static::uploadedImages($productModule->content));
        });
    }

    /** Folder (public disk) for images uploaded from the content editor. */
    public const IMAGE_DIRECTORY = 'product-modules';

    /**
     * URLs of editor-uploaded images (/storage/product-modules/…) in a content.
     * Images elsewhere (e.g. /assets/img/…, part of the codebase) are never
     * touched.
     *
     * @return list<string>
     */
    public static function uploadedImages(?string $content): array
    {
        preg_match_all('#/storage/'.self::IMAGE_DIRECTORY.'/[A-Za-z0-9._-]+#', (string) $content, $matches);

        return array_values(array_unique($matches[0]));
    }

    /**
     * Delete editor-uploaded images no product module uses anymore, e.g. uploaded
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

        foreach ($disk->files(self::IMAGE_DIRECTORY) as $path) {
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
     * Delete these uploaded images unless another product module still shows
     * them (e.g. the Markdown was copied from one product module to another).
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

    public static function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'modulo';
        $slug = $base;

        for ($i = 2; static::where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }

    /**
     * Markdown → HTML for the public page, also used by the admin preview so
     * the preview shows exactly what gets published. Raw HTML is stripped.
     */
    public static function renderMarkdown(?string $markdown): string
    {
        return Str::markdown((string) $markdown, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
        ]);
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * What the Site pages (Vue) need to show and link the product module.
     *
     * @return array{slug: string, name: string, shortName: string, body: ?string, wide: bool, iconSvg: string}
     */
    public function publicData(): array
    {
        return [
            'slug' => $this->slug,
            'name' => $this->name,
            'shortName' => $this->short_name,
            'body' => $this->body,
            'wide' => (bool) $this->wide,
            'iconSvg' => Icons::svg($this->icon),
        ];
    }

    /**
     * Name without the "Componente (de)" prefix, for tight spots such as the
     * home diagram nodes: "Componente de bienes y logística" → "Bienes y logística".
     */
    public function getShortNameAttribute(): string
    {
        return Str::ucfirst(preg_replace('/^Componente (de )?/iu', '', $this->name));
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('order');
    }
}
