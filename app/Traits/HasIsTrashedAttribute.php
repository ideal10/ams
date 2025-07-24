<?php

namespace App\Traits;

use Illuminate\Database\Eloquent\Casts\Attribute;

/**
 * Adds an `is_trashed` attribute to models that use soft deletes.
 *
 * @property bool $is_trashed
 */
trait HasIsTrashedAttribute
{
    protected function initializeHasIsTrashedAttribute()
    {
        $this->appends[] = 'is_trashed';
    }

    protected function isTrashed(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->deleted_at !== null
        );
    }

    public function setTrashed(bool $trashed): void
    {
        if ($trashed) {
            $this->delete();
        } else {
            $this->restore();
        }
    }
}
