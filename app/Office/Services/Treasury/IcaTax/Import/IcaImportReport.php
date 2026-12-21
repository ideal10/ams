<?php

namespace App\Office\Services\Treasury\IcaTax\Import;

/**
 * What one `dfu:ica-tax` run did for one tenant: counts per section, the
 * findings staff must review (warnings), and the differences `--verify`
 * found between Financiero and AMS. Warnings never fail a run; a
 * verification difference does.
 */
final class IcaImportReport
{
    /** @var array<string, array<string, int>> */
    public array $counts = [];

    /** @var list<array{section: string, entity: string, legacy_id: string|null, message: string}> */
    public array $warnings = [];

    /** @var list<array{check: string, key: string, financiero: string, ams: string}> */
    public array $differences = [];

    /** @var list<string> */
    public array $verified = [];

    public function count(string $section, string $key, int $by = 1): void
    {
        $this->counts[$section][$key] = ($this->counts[$section][$key] ?? 0) + $by;
    }

    public function warn(string $section, string $entity, string|int|null $legacyId, string $message): void
    {
        $this->warnings[] = ['section' => $section, 'entity' => $entity, 'legacy_id' => $legacyId === null ? null : (string) $legacyId, 'message' => $message];
    }

    public function compare(string $check, string $key, string $financiero, string $ams): void
    {
        if ($financiero !== $ams) {
            $this->differences[] = compact('check', 'key', 'financiero', 'ams');
        }

        $this->verified[] = "{$check}:{$key}";
    }

    public function hasDifferences(): bool
    {
        return $this->differences !== [];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'counts' => $this->counts,
            'warnings' => $this->warnings,
            'differences' => $this->differences,
            'checks' => count($this->verified),
        ];
    }
}
