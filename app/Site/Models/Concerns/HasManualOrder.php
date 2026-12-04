<?php

namespace App\Site\Models\Concerns;

use Illuminate\Database\Eloquent\Model;

/**
 * Records ordered by hand in the admin (the ↑↓ arrows): a new record goes to
 * the end of the list. Editing a record never moves it.
 */
trait HasManualOrder
{
    protected static function bootHasManualOrder(): void
    {
        static::creating(function (Model $model) {
            if (! $model->order) {
                $model->order = (int) static::max('order') + 1;
            }
        });
    }
}
