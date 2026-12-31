<?php

namespace Tests\Office\Feature\Concerns;

/**
 * The example files of the contract with Financiero (see `Bridge\Contract`).
 */
trait ReadsBridgeExamples
{
    private static function examplesPath(string $file = ''): string
    {
        return dirname(__DIR__, 3)."/Fixtures/FinancieroBridge/v1/{$file}";
    }

    /**
     * @return array<string, mixed>
     */
    private static function example(string $message): array
    {
        return json_decode(file_get_contents(self::examplesPath("{$message}.json")), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * The keys, nesting and value types of a body, without its values. A list
     * is described by its first element.
     */
    private static function shape(mixed $value): mixed
    {
        return match (true) {
            ! is_array($value) => gettype($value),
            $value !== [] && array_is_list($value) => [self::shape($value[0])],
            default => array_map(self::shape(...), $value),
        };
    }
}
