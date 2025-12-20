<?php

namespace App\Traits;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Symfony\Component\HttpFoundation\RedirectResponse;

/**
 * @template TModel of Model & SoftDeletes
 */
trait HandlesTrashedToggle
{
    /**
     * @param TModel $model
     */
    public function trashedToggle(object $model): RedirectResponse
    {
        if ($model->trashed()) {
            $model->restore();
        } else {
            $model->delete();
        }

        return back();
    }
}
