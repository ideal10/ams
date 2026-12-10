<?php

namespace App\Admin\Services\PropertyHealth\Repairs;

use App\Admin\Services\PropertyHealth\Checks\TextChecks;
use App\Admin\Services\PropertyHealth\ProposesRepair;
use App\Admin\Services\PropertyHealth\RowWriter;
use Illuminate\Support\Facades\DB;

/**
 * Corrects one text value. The subject is `{row id}:{column}` and the table
 * comes from the finding, limited to the columns the text checks scan.
 *
 * Modes: `clean` (spaces and control characters), `decode-mojibake` (text that
 * was UTF-8 decoded as Windows-1252), `convert-latin1` (bytes that are
 * Windows-1252 and not UTF-8) and `set-value` (what the reviewer types).
 */
class CorrectText implements ProposesRepair
{
    public const MODES = [
        'clean' => ['text.clean', 'Clean spaces and control characters', 'Trims, turns non-breaking spaces into spaces, collapses repeated spaces and removes control characters.'],
        'decode-mojibake' => ['text.decode-mojibake', 'Undo double encoding', 'Reads the text back as Windows-1252 bytes and decodes it as UTF-8 ("Ã±" becomes "ñ"). Refused when the result is not valid text.'],
        'convert-latin1' => ['text.convert-latin1', 'Convert from Windows-1252', 'Treats the damaged bytes as Windows-1252 text and converts them to UTF-8 ("Mu\xF1oz" becomes "Muñoz").'],
        'set-value' => ['text.set-value', 'Type the correct text', 'Replaces the value with the text you enter.'],
    ];

    public function __construct(private readonly string $mode) {}

    public function key(): string
    {
        return self::MODES[$this->mode][0];
    }

    public function proposal(string $subjectType, string $subjectId): array
    {
        [, $label, $description] = self::MODES[$this->mode];

        return [
            'label' => $label,
            'description' => $description,
            'fields' => $this->mode === 'set-value'
                ? [['name' => 'value', 'label' => 'Correct text', 'type' => 'text', 'required' => true, 'value' => null]]
                : [],
        ];
    }

    public function apply(array $params, RowWriter $writer): array
    {
        [$table, $id, $column] = $this->target($params);
        $current = DB::table($table)->where('id', $id)->value($column);

        if (! is_string($current)) {
            throw Subject::invalid('subject_id', 'There is no text to correct here.');
        }

        $corrected = $this->correct($current, $params);

        if ($corrected === $current) {
            throw Subject::invalid('mode', 'This correction would not change the value.');
        }

        if (! mb_check_encoding($corrected, 'UTF-8') || str_contains($corrected, "\u{FFFD}")) {
            throw Subject::invalid('mode', 'The result is not valid text, so nothing was changed.');
        }

        if ($table === 'properties' && $column === 'cadastral_code' && DB::table('properties')->where('cadastral_code', $corrected)->where('id', '<>', $id)->exists()) {
            throw Subject::invalid('mode', 'Another property already has this cadastral code. Merge the two properties instead.');
        }

        $writer->update($table, $id, [$column => $corrected]);

        return ['table' => $table, 'id' => $id, 'column' => $column, 'mode' => $this->mode];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array{0: string, 1: string, 2: string}
     */
    private function target(array $params): array
    {
        $table = (string) ($params['subject_type'] ?? '');
        [$id, $column] = array_pad(explode(':', (string) ($params['subject_id'] ?? ''), 2), 2, '');

        if (! in_array($column, TextChecks::COLUMNS[$table] ?? [], true) || $id === '') {
            throw Subject::invalid('subject_id', 'That is not a text column this tool can correct.');
        }

        return [$table, $id, $column];
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function correct(string $value, array $params): string
    {
        return match ($this->mode) {
            'clean' => trim((string) preg_replace('/ {2,}/', ' ', str_replace("\u{00A0}", ' ', (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $value)))),
            'decode-mojibake' => mb_convert_encoding($value, 'Windows-1252', 'UTF-8'),
            'convert-latin1' => mb_convert_encoding($value, 'UTF-8', 'Windows-1252'),
            'set-value' => trim((string) ($params['value'] ?? '')) !== '' ? trim((string) $params['value']) : throw Subject::invalid('value', 'Enter the correct text.'),
        };
    }
}
