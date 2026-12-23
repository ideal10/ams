<?php

namespace App\Office\Services\Mipg\DocumentManagement;

use App\Office\Enums\Mipg\DocumentManagement\AccessLevel;
use App\Office\Enums\Mipg\DocumentManagement\ArchiveFileStatus;
use App\Office\Enums\Mipg\DocumentManagement\ArchiveLoanStatus;
use App\Office\Exceptions\Mipg\DocumentManagement\DocumentManagementException;
use App\Office\Exceptions\Mipg\DocumentManagement\OrganizationUnavailable;
use App\Office\Models\Mipg\DocumentManagement\ArchiveFile;
use App\Office\Models\Mipg\DocumentManagement\ArchiveLoan;
use App\Office\Services\Financiero\FinancieroOrganization;
use Illuminate\Support\Facades\DB;

/**
 * Lends the paper files: somebody asks for one, whoever keeps it hands it
 * over until a day and receives it back. The Acuerdo AGN 001 de 2024 leaves
 * the terms to the entity, so the day is chosen in each loan.
 */
class ArchiveLoanWriter
{
    public function __construct(private ArchiveAccess $access, private ArchiveProcesses $processes, private FinancieroOrganization $organization) {}

    /**
     * @param  string  $fileNumber  "2026-00012"
     * @param  string  $borrower  who takes it: the user, or any employee when the user keeps the file
     * @param  string  $until  Y-m-d
     *
     * @throws DocumentManagementException|OrganizationUnavailable
     */
    public function request(string $fileNumber, string $borrower, string $reason, string $until): ArchiveLoan
    {
        self::assertDay($until);
        $name = $this->nameOf($borrower);

        return DB::transaction(function () use ($fileNumber, $borrower, $name, $reason, $until): ArchiveLoan {
            $file = ArchiveFile::query()->where('number', $fileNumber)->lockForUpdate()->first();

            if ($file === null || ! ($this->access->keeps($file) || $this->access->reads($file))) {
                throw new DocumentManagementException('loan.file_unknown', ['file' => $fileNumber]);
            }

            if ($borrower !== $this->access->document && ! $this->access->keeps($file)) {
                throw new DocumentManagementException('loan.only_for_oneself');
            }

            $this->assertLendable($file, $borrower);

            if ($file->loans()->where('borrower_identification', $borrower)->whereIn('status', [ArchiveLoanStatus::Requested, ArchiveLoanStatus::Delivered])->exists()) {
                throw new DocumentManagementException('loan.already_asked');
            }

            $year = (int) substr(ArchiveClock::today(), 0, 4);
            $sequence = (int) ArchiveLoan::query()->where('year', $year)->lockForUpdate()->max('sequence') + 1;
            $loan = new ArchiveLoan([
                'year' => $year, 'sequence' => $sequence, 'number' => ArchiveFile::numberOf($year, $sequence), 'archive_file_id' => $file->id,
                'borrower_identification' => $borrower, 'borrower_name' => $name, 'reason' => $reason, 'due_on' => $until, 'requested_by' => $this->access->userId,
            ]);
            $loan->addAuditChanges(['file' => ['old' => null, 'new' => $file->number]]);
            $loan->save();

            return $loan;
        });
    }

    /**
     * @param  string  $until  Y-m-d, which may differ from the one asked for
     *
     * @throws DocumentManagementException|OrganizationUnavailable
     */
    public function deliver(ArchiveLoan $loan, string $until): void
    {
        self::assertDay($until);
        $this->nameOf($loan->borrower_identification);

        DB::transaction(function () use ($loan, $until): void {
            [$loan, $file] = $this->attended($loan, ArchiveLoanStatus::Requested);
            $this->assertLendable($file, $loan->borrower_identification);
            $this->processes->assertNotMoving($file);
            $holder = $file->loans()->where('status', ArchiveLoanStatus::Delivered)->value('borrower_name');

            if ($holder !== null) {
                throw new DocumentManagementException('loan.with_another', ['name' => $holder]);
            }

            $loan->update([
                'status' => ArchiveLoanStatus::Delivered, 'due_on' => $until, 'folios' => (int) $file->documents()->where('withdrawn_reason', '')->sum('folios'),
                'delivered_by' => $this->access->userId, 'delivered_at' => now(),
            ]);
        });
    }

    /**
     * @param  string  $note  how it came back
     *
     * @throws DocumentManagementException
     */
    public function receive(ArchiveLoan $loan, string $note): void
    {
        DB::transaction(function () use ($loan, $note): void {
            [$loan] = $this->attended($loan, ArchiveLoanStatus::Delivered);
            $loan->update(['status' => ArchiveLoanStatus::Returned, 'note' => $note, 'finished_by' => $this->access->userId, 'finished_at' => now()]);
        });
    }

    /**
     * Refuses a request.
     *
     * @throws DocumentManagementException
     */
    public function reject(ArchiveLoan $loan, string $reason): void
    {
        DB::transaction(function () use ($loan, $reason): void {
            [$loan] = $this->attended($loan, ArchiveLoanStatus::Requested);
            $this->refuse($loan, $reason);
        });
    }

    /**
     * Takes back the user's own request.
     *
     * @throws DocumentManagementException
     */
    public function withdraw(ArchiveLoan $loan, string $reason): void
    {
        DB::transaction(function () use ($loan, $reason): void {
            [$loan] = $this->locked($loan);

            if (! $this->access->askedFor($loan)) {
                throw new DocumentManagementException('loan.not_own');
            }

            self::assertStatus($loan, ArchiveLoanStatus::Requested);
            $this->refuse($loan, $reason);
        });
    }

    private function refuse(ArchiveLoan $loan, string $reason): void
    {
        $loan->update(['status' => ArchiveLoanStatus::Rejected, 'note' => $reason, 'finished_by' => $this->access->userId, 'finished_at' => now()]);
    }

    /**
     * The loan in the status it must have, and its file, which the user
     * keeps, both locked.
     *
     * @return array{ArchiveLoan, ArchiveFile}
     *
     * @throws DocumentManagementException
     */
    private function attended(ArchiveLoan $loan, ArchiveLoanStatus $status): array
    {
        [$loan, $file] = $this->locked($loan);

        if (! $this->access->keeps($file)) {
            throw new DocumentManagementException('loan.not_attended');
        }

        self::assertStatus($loan, $status);

        return [$loan, $file];
    }

    /**
     * The file is locked first, as every other process does.
     *
     * @return array{ArchiveLoan, ArchiveFile}
     */
    private function locked(ArchiveLoan $loan): array
    {
        $file = ArchiveFile::query()->lockForUpdate()->findOrFail($loan->archive_file_id);

        return [ArchiveLoan::query()->lockForUpdate()->findOrFail($loan->id), $file];
    }

    /**
     * @throws DocumentManagementException
     */
    private static function assertStatus(ArchiveLoan $loan, ArchiveLoanStatus $status): void
    {
        if ($loan->status !== $status) {
            throw new DocumentManagementException('loan.status_changed');
        }
    }

    /**
     * @throws DocumentManagementException
     */
    private function assertLendable(ArchiveFile $file, string $borrower): void
    {
        if ($file->status === ArchiveFileStatus::Eliminated || ! $file->hasPaper()) {
            throw new DocumentManagementException('loan.without_paper');
        }

        if ($file->access_level === AccessLevel::Reserved && $borrower !== (string) $file->creator->identification_number && ! $file->grants()->where('identification_number', $borrower)->exists()) {
            throw new DocumentManagementException('loan.reserved');
        }
    }

    /**
     * @throws DocumentManagementException
     */
    private static function assertDay(string $until): void
    {
        if ($until < ArchiveClock::today()) {
            throw new DocumentManagementException('loan.past_day');
        }
    }

    /**
     * @throws DocumentManagementException|OrganizationUnavailable
     */
    private function nameOf(string $borrower): string
    {
        return $this->organization->personName($borrower) ?? throw new DocumentManagementException('file.employee_unknown');
    }
}
