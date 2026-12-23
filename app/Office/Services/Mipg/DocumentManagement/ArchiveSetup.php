<?php

namespace App\Office\Services\Mipg\DocumentManagement;

use App\Office\Enums\Authorization\Permission;
use App\Office\Enums\Mipg\DocumentManagement\ArchiveStage;
use App\Office\Enums\Mipg\DocumentManagement\RetentionScheduleStatus;
use App\Office\Models\Mipg\DocumentManagement\RetentionSchedule;
use App\Office\Models\OfficeUser;

/**
 * What an entity that starts has not set up yet for a screen to be of use:
 * the retention table, without which no file can be opened, and the places
 * of the paper.
 *
 * @phpstan-type Notice array{key: string, is_required: bool, message: string, url: string|null, button: string}
 */
class ArchiveSetup
{
    public const string SCHEDULE = 'schedule';

    public const string OFFICE_PLACES = 'office_places';

    public const string CENTRAL_PLACES = 'central_places';

    public function __construct(private ArchiveLocationTree $locations) {}

    /**
     * What is missing among the needs of a screen, in their order. `url` is
     * null for who may not set it up.
     *
     * @param  list<string>  $needs  constants of this class
     * @return list<Notice>
     */
    public function missing(array $needs, OfficeUser $user): array
    {
        return array_values(array_filter(array_map(fn (string $need): ?array => match ($need) {
            self::SCHEDULE => $this->schedule($user),
            self::OFFICE_PLACES => $this->places($need, ArchiveStage::Management, 'No hay ubicaciones en el archivo de gestión: los expedientes en papel quedan sin ubicar.', $user),
            self::CENTRAL_PLACES => $this->places($need, ArchiveStage::Central, 'No hay ubicaciones en el archivo central: lo que se reciba en papel queda sin ubicar.', $user),
        }, $needs)));
    }

    /**
     * @return Notice|null
     */
    private function schedule(OfficeUser $user): ?array
    {
        if (RetentionSchedule::query()->inForceOn(ArchiveClock::today())->exists()) {
            return null;
        }

        $draft = RetentionSchedule::query()->where('status', RetentionScheduleStatus::Draft)->orderByDesc('number')->first();

        return $draft === null
            ? self::notice(self::SCHEDULE, true, 'No hay una Tabla de Retención Documental: sin ella no se pueden crear expedientes.', $user->can(Permission::RetentionSchedulesCreate->value) ? route('office.mipg.document_management.retention_schedules.create') : null, 'Cargar la tabla')
            : self::notice(self::SCHEDULE, true, "La Tabla de Retención Documental «{$draft->name}» está en borrador: póngala en vigencia para poder crear expedientes.", $user->can(Permission::RetentionSchedulesManage->value) ? route('office.mipg.document_management.retention_schedules.show', $draft) : null, 'Abrir la tabla');
    }

    /**
     * @return Notice|null
     */
    private function places(string $key, ArchiveStage $archive, string $message, OfficeUser $user): ?array
    {
        return $this->locations->hasActive($archive)
            ? null
            : self::notice($key, false, $message, $user->can(Permission::ArchiveLocationsCreate->value) ? route('office.mipg.document_management.locations.create', ['archive' => $archive->value]) : null, 'Crear ubicaciones');
    }

    /**
     * @return Notice
     */
    private static function notice(string $key, bool $isRequired, string $message, ?string $url, string $button): array
    {
        return ['key' => $key, 'is_required' => $isRequired, 'message' => $message, 'url' => $url, 'button' => $button];
    }
}
