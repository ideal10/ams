<?php

namespace App\Office\Http\Controllers\Mipg\DocumentManagement;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The records before and after the open one, for the arrows of its header.
 */
final class Neighbors
{
    /**
     * @param  Builder<Model>|null  $among  the ones the person may open; all by default
     * @return array{previous: int|string|null, next: int|string|null} by their route key
     */
    public static function of(Model $record, ?Builder $among = null): array
    {
        $key = $record->getRouteKeyName();
        $among ??= $record->newQuery();

        return [
            'previous' => (clone $among)->where($key, '<', $record->{$key})->orderByDesc($key)->value($key),
            'next' => (clone $among)->where($key, '>', $record->{$key})->orderBy($key)->value($key),
        ];
    }
}
