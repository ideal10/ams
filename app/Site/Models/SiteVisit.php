<?php

namespace App\Site\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/** One page view or WhatsApp click on the public site (see App\Site\Support\VisitTracker). */
class SiteVisit extends Model
{
    use HasFactory, MassPrunable;

    public const UPDATED_AT = null;

    /** Months of history kept; `model:prune` (scheduled daily) drops older rows. */
    public const KEEP_MONTHS = 13;

    protected $fillable = ['kind', 'path', 'referrer_host', 'device', 'visitor', 'visited_on'];

    protected $casts = [
        'visited_on' => 'date',
    ];

    public function prunable(): Builder
    {
        return static::where('visited_on', '<', now()->subMonths(self::KEEP_MONTHS)->startOfDay());
    }
}
