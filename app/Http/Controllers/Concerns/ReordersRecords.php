<?php

namespace App\Http\Controllers\Concerns;

use App\AdminActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Saves the order set with the ↑↓ arrows of an Admin list (ReorderArrows):
 * `ids` lists every record in the new order, stored as 1…n (which also
 * cleans up gaps and duplicates). The rows are updated without model events,
 * so the audit log gets a single "Reordenó" entry instead of one per row.
 */
trait ReordersRecords
{
    /**
     * @param  class-string<Model>  $model
     */
    protected function saveManualOrder(Request $request, string $model): void
    {
        $ids = $request->validate([
            'ids' => ['required', 'array'],
            'ids.*' => ['integer'],
        ])['ids'];

        DB::transaction(function () use ($ids, $model): void {
            foreach (array_values($ids) as $position => $id) {
                $model::query()->whereKey($id)->update(['order' => $position + 1]);
            }
        });

        AdminActivity::section('reordered', $model, 'Orden manual', $request->user());
    }
}
