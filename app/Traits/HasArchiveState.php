<?php

namespace App\Traits;

use Illuminate\Database\Eloquent\Builder;

/**
 * Lifecycle trait for transactional records managed with SoftDeletes.
 * Provides semantic archive/restore scopes alongside SoftDeletes.
 *
 * @property bool $is_trashed
 */
trait HasArchiveState
{
    public function scopeArchived(Builder $query): Builder
    {
        return $query->onlyTrashed();
    }

    public function scopeNotArchived(Builder $query): Builder
    {
        return $query->withoutTrashed();
    }
}
