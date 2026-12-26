<?php

namespace App\Site\Models;

use App\Models\Concerns\AuditsChanges;
use App\Site\Models\Concerns\HasEditorImages;
use App\Site\Models\Concerns\HasManualOrder;
use App\Site\Support\Icons;
use App\Site\Support\Markdown;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class ProductModule extends Model
{
    use AuditsChanges, HasEditorImages, HasFactory, HasManualOrder;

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
    }

    /** Folder (public disk) for images uploaded from the content editor. */
    public const IMAGE_DIRECTORY = 'product-modules';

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
        return Markdown::render($markdown);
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
