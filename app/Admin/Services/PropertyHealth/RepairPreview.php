<?php

namespace App\Admin\Services\PropertyHealth;

/**
 * What a repair would do, computed by running it in a rolled-back transaction.
 *
 * `token` identifies this exact set of changes: the reviewer types it to
 * confirm, and applying is refused if the data has moved on since the preview
 * and the token no longer matches.
 */
final class RepairPreview
{
    /**
     * @param  list<array{table: string, id: string, operation: string, before: array<string, mixed>|null, after: array<string, mixed>|null}>  $changes
     * @param  array<string, mixed>  $summary
     */
    public function __construct(
        public readonly array $changes,
        public readonly array $summary,
    ) {}

    /**
     * Rows created, updated and deleted, per table.
     *
     * @return array<string, array{created: int, updated: int, deleted: int}>
     */
    public function countsByTable(): array
    {
        $counts = [];

        foreach ($this->changes as $change) {
            $counts[$change['table']] ??= ['created' => 0, 'updated' => 0, 'deleted' => 0];
            $counts[$change['table']][$change['operation']]++;
        }

        return $counts;
    }

    public function token(): string
    {
        $payload = array_map(
            fn (array $change) => [
                $change['table'],
                $change['id'],
                $change['operation'],
                $change['before'] === null ? null : RowCodec::encode($change['before']),
                $change['after'] === null ? null : RowCodec::encode($this->withoutDeletionTime($change)),
            ],
            $this->changes,
        );

        return strtoupper(substr(hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR)), 0, 6));
    }

    /**
     * A soft-delete stamps the current time, which differs between the preview
     * and the apply, so that stamp must not count towards the token.
     *
     * @param  array{before: array<string, mixed>|null, after: array<string, mixed>|null}  $change
     * @return array<string, mixed>
     */
    private function withoutDeletionTime(array $change): array
    {
        $after = $change['after'];

        if (($change['before']['deleted_at'] ?? null) === null && ($after['deleted_at'] ?? null) !== null) {
            $after['deleted_at'] = '(deleted now)';
        }

        return $after;
    }

    public function isEmpty(): bool
    {
        return $this->changes === [];
    }
}
