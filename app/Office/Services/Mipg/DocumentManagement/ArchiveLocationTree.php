<?php

namespace App\Office\Services\Mipg\DocumentManagement;

use App\Office\Enums\Mipg\DocumentManagement\ArchiveStage;
use App\Office\Enums\Mipg\DocumentManagement\LocationKind;
use App\Office\Models\Mipg\DocumentManagement\ArchiveFile;
use App\Office\Models\Mipg\DocumentManagement\ArchiveLocation;

/**
 * The places of the archive, read once and walked as a tree.
 *
 * @phpstan-type Place array{id: string, number: int, parent_id: string|null, archive: string, archive_label: string, kind: string, kind_label: string, code: string, name: string, label: string, is_active: bool, path: string}
 */
class ArchiveLocationTree
{
    /** @var array<string, Place>|null */
    private ?array $places = null;

    /**
     * Read from top to bottom: each place followed by what is inside it, by
     * kind and code. `level` is 0 for the outermost ones, and `files` counts
     * the files kept in the place and in everything it holds, whoever may
     * open them.
     *
     * @return list<array<string, mixed>>
     */
    public function all(): array
    {
        $inside = [];

        foreach ($this->places() as $place) {
            $inside[$place['parent_id'] ?? $place['archive']][] = $place;
        }

        $files = $this->fileTotals();
        $rows = [];
        $add = function (string $holder, int $level) use (&$add, &$rows, $inside, $files): void {
            foreach (self::sorted($inside[$holder] ?? []) as $place) {
                $rows[] = [...$place, 'level' => $level, 'files' => $files[$place['id']] ?? 0];
                $add($place['id'], $level + 1);
            }
        };

        foreach (array_keys(ArchiveStage::withLocations()) as $archive) {
            $add($archive, 0);
        }

        return $rows;
    }

    /**
     * A place with the ones that hold it, from the outside in, and what is
     * directly inside.
     *
     * @return array<string, mixed>
     */
    public function detail(ArchiveLocation $location): array
    {
        $places = $this->places();
        $files = $this->fileTotals();
        $holders = [];

        for ($id = $location->parent_id; $id !== null; $id = $places[$id]['parent_id']) {
            array_unshift($holders, ['number' => $places[$id]['number'], 'label' => $places[$id]['label']]);
        }

        $counts = array_count_values(array_filter(array_column($places, 'parent_id')));

        return [
            ...$places[$location->id],
            'files' => $files[$location->id] ?? 0,
            'holders' => $holders,
            'inside' => array_map(
                fn (array $place): array => [...$place, 'places' => $counts[$place['id']] ?? 0, 'files' => $files[$place['id']] ?? 0],
                self::sorted(array_filter($places, fn (array $place): bool => $place['parent_id'] === $location->id)),
            ),
        ];
    }

    /**
     * The active ones, for a form to pick from, in the order of the tree.
     *
     * @return list<array{id: string, number: int, archive: string, kind: string, path: string}>
     */
    public function active(): array
    {
        return array_values(array_map(
            fn (array $place): array => ['id' => $place['id'], 'number' => $place['number'], 'archive' => $place['archive'], 'kind' => $place['kind'], 'path' => $place['path']],
            array_filter($this->all(), fn (array $place): bool => $place['is_active']),
        ));
    }

    public function hasActive(ArchiveStage $archive): bool
    {
        return ArchiveLocation::query()->where('archive', $archive)->where('is_active', true)->exists();
    }

    /** "Depósito 1 / Estante 02 / Caja 15", '' when there is none. */
    public function path(?string $id): string
    {
        return $id === null ? '' : ($this->places()[$id]['path'] ?? '');
    }

    /** The code of a box, '' for any other place. */
    public function box(?string $id): string
    {
        $place = $id === null ? null : ($this->places()[$id] ?? null);

        return $place !== null && $place['kind'] === LocationKind::Box->value ? $place['code'] : '';
    }

    /**
     * The files of each place, added to the ones that hold it.
     *
     * @return array<string, int>
     */
    private function fileTotals(): array
    {
        $places = $this->places();
        $totals = [];

        foreach (ArchiveFile::query()->existing()->whereNotNull('location_id')->groupBy('location_id')->toBase()->selectRaw('location_id, count(*) as files')->pluck('files', 'location_id') as $id => $files) {
            for (; $id !== null; $id = $places[$id]['parent_id']) {
                $totals[$id] = ($totals[$id] ?? 0) + (int) $files;
            }
        }

        return $totals;
    }

    /**
     * @return array<string, Place>
     */
    private function places(): array
    {
        if ($this->places !== null) {
            return $this->places;
        }

        $places = [];

        // A place is always created after the one that holds it.
        foreach (ArchiveLocation::query()->orderBy('number')->get() as $location) {
            $own = $location->label().($location->name === '' ? '' : " ({$location->name})");
            $holder = $location->parent_id === null ? '' : $places[$location->parent_id]['path'].' / ';
            $places[$location->id] = [
                'id' => $location->id,
                'number' => $location->number,
                'parent_id' => $location->parent_id,
                'archive' => $location->archive->value,
                'archive_label' => $location->archive->label(),
                'kind' => $location->kind->value,
                'kind_label' => $location->kind->label(),
                'code' => $location->code,
                'name' => $location->name,
                'label' => $location->label(),
                'is_active' => $location->is_active,
                'path' => $holder.$own,
            ];
        }

        return $this->places = $places;
    }

    /**
     * @param  array<array-key, Place>  $places
     * @return list<Place>
     */
    private static function sorted(array $places): array
    {
        usort($places, fn (array $a, array $b): int => LocationKind::from($a['kind'])->level() <=> LocationKind::from($b['kind'])->level() ?: strnatcasecmp($a['code'], $b['code']));

        return $places;
    }
}
