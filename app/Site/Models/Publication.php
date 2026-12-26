<?php

namespace App\Site\Models;

use App\Models\Concerns\AuditsChanges;
use App\Site\Models\Concerns\HasEditorImages;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * A general publication for Financiero's home page, written in Markdown in
 * the Admin and read by every entity through the bridge. It shows
 * between starts_on and ends_on (inclusive; no end date keeps it up), those
 * days counted in the user time zone. There are no drafts: what is saved
 * goes to Financiero.
 */
class Publication extends Model
{
    use AuditsChanges, CentralConnection, HasEditorImages, HasFactory;

    /** Folder (public disk) for images uploaded from the content editor. */
    public const IMAGE_DIRECTORY = 'publications';

    /**
     * How much a publication matters: an urgent one is also announced in a
     * dialog when a user logs in to Financiero.
     */
    public const IMPORTANCES = ['normal', 'important', 'urgent'];

    /** Folder (public disk) for the cover images. */
    public const COVER_DIRECTORY = 'publications/covers';

    protected $fillable = [
        'title',
        'content',
        'image',
        'original_name',
        'link',
        'starts_on',
        'ends_on',
        'importance',
    ];

    protected $attributes = [
        'importance' => 'normal',
    ];

    protected $casts = [
        'starts_on' => 'date',
        'ends_on' => 'date',
    ];

    /** Today in the user time zone, the day publications start and end on. */
    public static function today(): Carbon
    {
        return now(config('app.user_timezone'))->startOfDay();
    }

    /**
     * Within its dates today.
     *
     * @param  Builder<Publication>  $query
     * @return Builder<Publication>
     */
    public function scopeActive(Builder $query): Builder
    {
        $today = static::today()->toDateString();

        return $query->whereDate('starts_on', '<=', $today)
            ->where(fn (Builder $query) => $query->whereNull('ends_on')->orWhereDate('ends_on', '>=', $today));
    }

    /**
     * Newest first.
     *
     * @param  Builder<Publication>  $query
     * @return Builder<Publication>
     */
    public function scopeLatestFirst(Builder $query): Builder
    {
        return $query->orderByDesc('starts_on')->orderByDesc('id');
    }

    /**
     * Where the publication stands today, for the Admin's list.
     *
     * @return 'scheduled'|'expired'|'active'
     */
    public function status(): string
    {
        $today = static::today();

        return match (true) {
            $this->starts_on->gt($today) => 'scheduled',
            $this->ends_on !== null && $this->ends_on->lt($today) => 'expired',
            default => 'active',
        };
    }

    /** The cover image's absolute address, since Financiero shows it from another domain. */
    public function imageUrl(): ?string
    {
        return $this->image ? rtrim(config('app.url'), '/').'/storage/'.$this->image : null;
    }

    public function deleteImageFile(): void
    {
        if ($this->image) {
            Storage::disk('public')->delete($this->image);
        }
    }
}
