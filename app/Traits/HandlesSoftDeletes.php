<?php

namespace App\Traits;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** @template TModel of Model&SoftDeletes */
trait HandlesSoftDeletes
{
    protected string $trashed_message = 'Successfully trashed.';
    protected string $restored_message = 'Successfully restored.';
    protected string $force_deleted_message = 'Successfully deleted permanently.';

    /** @param TModel $model */
    public function destroy(object $model, Request $request): JsonResponse|RedirectResponse
    {
        $forceDelete = $request->input('force', false);

        if ($forceDelete) {
            $model->forceDelete();
        } elseif ($model->trashed()) {
            $model->restore();
        } else {
            $model->delete();
        }

        if ($request->expectsJson()) {
            return response()->json($forceDelete ? [] : [
                'message' => $model->trashed() ? $this->restored_message : $this->trashed_message,
            ], $forceDelete ? 204 : 200);
        }

        return back()->with('success', $forceDelete ? $this->force_deleted_message : ($model->trashed() ? $this->restored_message : $this->trashed_message));
    }
}
