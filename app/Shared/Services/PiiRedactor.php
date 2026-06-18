<?php

namespace App\Shared\Services;

use App\Shared\Contracts\HasPiiFields;
use App\Shared\Enums\PiiMaskType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\AbstractPaginator;
use Illuminate\Support\Collection;

class PiiRedactor
{
    protected bool $redacting = false;

    public function startRedacting(): void
    {
        $this->redacting = true;
    }

    public function isRedacting(): bool
    {
        return $this->redacting;
    }

    /**
     * Recursively redact PII fields in models, collections, paginators, and arrays.
     * Returns the input unchanged when redaction is not active.
     */
    public function redact(mixed $data): mixed
    {
        if (! $this->redacting) {
            return $data;
        }

        if ($data instanceof AbstractPaginator) {
            $data->setCollection($this->redactCollection($data->getCollection()));

            return $data;
        }

        if ($data instanceof Collection) {
            return $this->redactCollection($data);
        }

        if (is_array($data)) {
            return array_map(fn (mixed $item) => $this->redact($item), $data);
        }

        if ($data instanceof HasPiiFields && $data instanceof Model) {
            return $this->redactModel($data);
        }

        return $data;
    }

    public function mask(string $value, PiiMaskType $type): string
    {
        return match ($type) {
            PiiMaskType::FULL => '***',
            PiiMaskType::PARTIAL_END => '***-'.substr($value, -4),
            PiiMaskType::PARTIAL_START => substr($value, 0, 3).'***',
        };
    }

    protected function redactCollection(Collection $collection): Collection
    {
        return $collection->map(fn (mixed $item) => $this->redact($item));
    }

    protected function redactModel(HasPiiFields&Model $model): Model
    {
        $clone = clone $model;

        foreach ($model->piiFields() as $field => $maskType) {
            $rawValue = $clone->getRawOriginal($field) ?? $clone->getAttribute($field);

            if ($rawValue !== null) {
                $clone->setAttribute($field, $this->mask((string) $rawValue, $maskType));
            }
        }

        return $clone;
    }
}
