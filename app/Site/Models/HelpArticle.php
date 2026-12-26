<?php

namespace App\Site\Models;

use App\Models\Concerns\AuditsChanges;
use App\Site\Models\Concerns\HasEditorImages;
use App\Site\Models\Concerns\HasManualOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * A help article for Financiero's users, written in Markdown in the Admin.
 * Only published articles reach Financiero (the bridge's content API).
 */
class HelpArticle extends Model
{
    use AuditsChanges, CentralConnection, HasEditorImages, HasFactory, HasManualOrder;

    /** Folder (public disk) for images uploaded from the content editor. */
    public const IMAGE_DIRECTORY = 'help-articles';

    protected $fillable = [
        'help_module_id',
        'title',
        'slug',
        'content',
        'published',
        'order',
    ];

    protected $casts = [
        'help_module_id' => 'integer',
        'published' => 'boolean',
        'order' => 'integer',
    ];

    protected static function booted(): void
    {
        // The slug is the article's address in Financiero
        // (/principal/ayuda/{slug}): generated once from the title and never
        // edited, so renaming an article can't break the links to it.
        static::creating(function (HelpArticle $article): void {
            if (blank($article->slug)) {
                $article->slug = static::uniqueSlug($article->title);
            }
        });
    }

    /** @return BelongsTo<HelpModule, $this> */
    public function module(): BelongsTo
    {
        return $this->belongsTo(HelpModule::class, 'help_module_id');
    }

    public static function uniqueSlug(string $title): string
    {
        $base = Str::slug($title) ?: 'articulo';
        $slug = $base;

        for ($i = 2; static::where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * @param  Builder<HelpArticle>  $query
     * @return Builder<HelpArticle>
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->where('published', true);
    }

    /**
     * @param  Builder<HelpArticle>  $query
     * @return Builder<HelpArticle>
     */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('order')->orderBy('id');
    }
}
