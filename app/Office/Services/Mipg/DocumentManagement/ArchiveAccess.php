<?php

namespace App\Office\Services\Mipg\DocumentManagement;

use App\Office\Enums\Authorization\Permission;
use App\Office\Enums\Mipg\DocumentManagement\AccessLevel;
use App\Office\Enums\Mipg\DocumentManagement\ArchiveStage;
use App\Office\Exceptions\Mipg\DocumentManagement\OrganizationUnavailable;
use App\Office\Models\Mipg\DocumentManagement\ArchiveFile;
use App\Office\Models\Mipg\DocumentManagement\ArchiveLoan;
use App\Office\Models\OfficeUser;
use App\Office\Services\Financiero\FinancieroOrganization;
use Illuminate\Database\Eloquent\Builder;

/**
 * Which files of the archive a user sees, manages and reads:
 *
 * - whoever keeps the archive (`archive.keep`) sees and manages all of them;
 * - an employee, those of the dependencies of their active positions in
 *   Financiero, the ones they opened and the ones they were given access to;
 * - a reserved one is only seen by who opened it and who was given access.
 *   Who keeps the archive sees that it exists, to move and dispose of it, but
 *   reads its documents only with access, like anybody else.
 *
 * Access given to somebody from another dependency is only to read. While
 * Financiero does not say where people work, nobody is of any dependency.
 */
final readonly class ArchiveAccess
{
    /**
     * @param  string  $document  the user's identification number, '' when it has none
     * @param  list<int>  $dependencies  of their active positions
     * @param  bool  $isOrganizationKnown  whether Financiero answered
     */
    public function __construct(
        public string $userId,
        public string $document,
        public bool $isKeeper,
        public array $dependencies,
        public bool $isOrganizationKnown = true,
    ) {}

    public static function of(OfficeUser $user): self
    {
        $document = (string) $user->identification_number;
        $isKeeper = $user->can(Permission::ArchiveKeep->value);

        try {
            return new self($user->id, $document, $isKeeper, app(FinancieroOrganization::class)->dependenciesOf($document));
        } catch (OrganizationUnavailable) {
            return new self($user->id, $document, $isKeeper, [], false);
        }
    }

    /**
     * Why the user sees less than expected, '' when nothing is missing.
     */
    public function notice(): string
    {
        return match (true) {
            $this->isKeeper || $this->dependencies !== [] => '',
            ! $this->isOrganizationKnown => 'Financiero no responde y de allí sale su dependencia: por ahora solo ve los expedientes que abrió o le compartieron.',
            $this->document === '' => 'Su usuario no tiene número de documento, así que no se sabe de qué dependencia es: solo ve los expedientes que abrió. Pida que se lo escriban en Administración › Usuarios.',
            default => 'No tiene un cargo activo en Financiero, así que no pertenece a ninguna dependencia: solo ve los expedientes que abrió o le compartieron. El cargo se asigna en Financiero, en Parametrización › MIPG › Asignación de Cargos.',
        };
    }

    /**
     * Leaves in a query of files the ones the user sees.
     *
     * @param  Builder<ArchiveFile>  $query
     * @return Builder<ArchiveFile>
     */
    public function scope(Builder $query): Builder
    {
        if ($this->isKeeper) {
            return $query;
        }

        return $query->where(fn (Builder $seen): Builder => $seen
            ->where('archive_files.created_by', $this->userId)
            ->when($this->document !== '', fn (Builder $seen): Builder => $seen->orWhereHas('grants', fn (Builder $grants): Builder => $grants->where('identification_number', $this->document)))
            ->orWhere(fn (Builder $own): Builder => $own->whereIn('archive_files.dependency_code', $this->dependencies)->where('archive_files.access_level', '!=', AccessLevel::Reserved)));
    }

    /** Whether the user changes the file and its documents. */
    public function manages(ArchiveFile $file): bool
    {
        return $this->isKeeper
            || $file->created_by === $this->userId
            || ($this->isOf($file->dependency_code) && $this->reads($file));
    }

    /** Whether the user opens its documents. */
    public function reads(ArchiveFile $file): bool
    {
        if ($file->created_by === $this->userId || $this->isGranted($file)) {
            return true;
        }

        return $file->access_level !== AccessLevel::Reserved && ($this->isKeeper || $this->isOf($file->dependency_code));
    }

    /**
     * Whether the user hands the paper over and receives it back: in the
     * central archive, only its keeper.
     */
    public function keeps(ArchiveFile $file): bool
    {
        return $this->isKeeper || ($file->stage === ArchiveStage::Management && $this->manages($file));
    }

    /** Whether the user asked for the loan, or it is for them. */
    public function askedFor(ArchiveLoan $loan): bool
    {
        return $loan->requested_by === $this->userId || ($this->document !== '' && $loan->borrower_identification === $this->document);
    }

    /** Whether the user may open files for a dependency. */
    public function worksFor(int $dependency): bool
    {
        return $this->isKeeper || $this->isOf($dependency);
    }

    private function isOf(int $dependency): bool
    {
        return in_array($dependency, $this->dependencies, true);
    }

    private function isGranted(ArchiveFile $file): bool
    {
        if ($this->document === '') {
            return false;
        }

        return $file->relationLoaded('grants')
            ? $file->grants->contains('identification_number', $this->document)
            : $file->grants()->where('identification_number', $this->document)->exists();
    }
}
