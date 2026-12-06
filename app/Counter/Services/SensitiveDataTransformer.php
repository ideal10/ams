<?php

namespace App\Counter\Services;

use Illuminate\Support\Collection;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;


class SensitiveDataTransformer
{
    /** @var array<string> */
    protected array $fields = [];

    public function __construct(array $fields)
    {
        $this->fields = $fields;
    }

    public function transform(mixed $data)
    {
        if (is_array($data)) {
            return $this->transformArray($data);
        } elseif ($data instanceof Collection) {

        } elseif ($data instanceof EloquentCollection) {

        } elseif ($data instanceof LengthAwarePaginator) {

        } elseif ($data instanceof CursorPaginator) {

        }
    }

    protected function transformArray(array $data)
    {
        return array_map([$this, 'transform'], $data);
    }
}
