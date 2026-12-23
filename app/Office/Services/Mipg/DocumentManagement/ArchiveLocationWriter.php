<?php

namespace App\Office\Services\Mipg\DocumentManagement;

use App\Office\Enums\Mipg\DocumentManagement\ArchiveStage;
use App\Office\Enums\Mipg\DocumentManagement\LocationKind;
use App\Office\Exceptions\Mipg\DocumentManagement\DocumentManagementException;
use App\Office\Models\Mipg\DocumentManagement\ArchiveLocation;
use Illuminate\Support\Facades\DB;

/**
 * Writes the places of the archive.
 */
class ArchiveLocationWriter
{
    /**
     * @param  int|null  $holder  the number of the place that holds it
     *
     * @throws DocumentManagementException
     */
    public function create(ArchiveStage $archive, LocationKind $kind, ?int $holder, string $code, string $name): ArchiveLocation
    {
        return DB::transaction(function () use ($archive, $kind, $holder, $code, $name): ArchiveLocation {
            $number = (int) ArchiveLocation::query()->lockForUpdate()->max('number') + 1;
            $parent = $holder === null ? null : ArchiveLocation::query()->where('number', $holder)->lockForUpdate()->first();

            if ($holder !== null && ($parent === null || $parent->archive !== $archive || ! $parent->is_active || ! $kind->fitsIn($parent->kind))) {
                throw new DocumentManagementException('location.wrong_holder');
            }

            $location = new ArchiveLocation(['number' => $number, 'parent_id' => $parent?->id, 'archive' => $archive, 'kind' => $kind, 'code' => $code, 'name' => $name]);
            $this->assertUnique($location);
            $location->save();

            return $location;
        });
    }

    /**
     * @throws DocumentManagementException
     */
    public function update(ArchiveLocation $location, string $code, string $name): void
    {
        DB::transaction(function () use ($location, $code, $name): void {
            $locked = $this->locked($location)->fill(['code' => $code, 'name' => $name]);
            $this->assertUnique($locked);
            $locked->save();
        });
    }

    public function changeStatus(ArchiveLocation $location, bool $isActive): void
    {
        DB::transaction(fn () => $this->locked($location)->update(['is_active' => $isActive]));
    }

    /**
     * @throws DocumentManagementException
     */
    private function assertUnique(ArchiveLocation $location): void
    {
        $exists = ArchiveLocation::query()->whereKeyNot($location->id)
            ->where('archive', $location->archive)->where('parent_id', $location->parent_id)->where('kind', $location->kind)->where('code', $location->code)->exists();

        if ($exists) {
            throw new DocumentManagementException('location.repeated');
        }
    }

    private function locked(ArchiveLocation $location): ArchiveLocation
    {
        return ArchiveLocation::query()->lockForUpdate()->findOrFail($location->id);
    }
}
