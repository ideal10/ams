<?php

namespace App\Office\Services\Mipg\DocumentManagement;

use App\Office\Exceptions\Mipg\DocumentManagement\DocumentManagementException;
use App\Office\Services\Financiero\FinancieroTerceros;
use Throwable;

/**
 * The third party of a file, read from Financiero: the file keeps its
 * identification number and the name it had.
 */
class ArchiveParties
{
    public function __construct(private FinancieroTerceros $terceros) {}

    /**
     * The active ones whose document or name has the text, up to 20.
     *
     * @return list<array{identification_number: string, name: string}>
     *
     * @throws DocumentManagementException
     */
    public function search(string $text): array
    {
        return array_map(
            fn (array $row): array => ['identification_number' => (string) $row['identification_number'], 'name' => (string) $row['name']],
            $this->ask(fn (): array => $this->terceros->search($text)),
        );
    }

    /**
     * @throws DocumentManagementException
     */
    public function nameOf(string $identificationNumber): string
    {
        $party = $this->ask(fn (): array => $this->terceros->records([$identificationNumber]))[0] ?? null;

        if ($party === null || ! ($party['is_active'] ?? true)) {
            throw new DocumentManagementException('file.party_unknown');
        }

        return mb_substr((string) $party['name'], 0, 200);
    }

    /**
     * @param  callable(): array<array-key, mixed>  $question
     * @return array<array-key, mixed>
     */
    private function ask(callable $question): array
    {
        try {
            return $question();
        } catch (Throwable $e) {
            report($e);

            throw new DocumentManagementException('file.parties_unavailable');
        }
    }
}
