<?php

namespace App\Office\Enums\Mipg\DocumentManagement;

/**
 * What the documents of a series, or of one of its files, are kept on.
 */
enum ArchiveSupport: string
{
    case Physical = 'physical';
    case Electronic = 'electronic';
    case Hybrid = 'hybrid';

    public function label(): string
    {
        return match ($this) {
            self::Physical => 'Físico',
            self::Electronic => 'Electrónico',
            self::Hybrid => 'Híbrido',
        };
    }

    /**
     * From what a person writes in the template: the name with or without
     * accents, or its first letter.
     */
    public static function fromText(string $text): ?self
    {
        return self::tryFrom($text) ?? match (mb_strtolower(strtr(trim($text), ['í' => 'i', 'Í' => 'i', 'ó' => 'o', 'Ó' => 'o']))) {
            'f', 'fisico', 'papel', 'p' => self::Physical,
            'e', 'electronico', 'digital' => self::Electronic,
            'h', 'hibrido' => self::Hybrid,
            default => null,
        };
    }

    /**
     * @return array<string, string> value => label
     */
    public static function labels(): array
    {
        return array_column(array_map(fn (self $case): array => [$case->value, $case->label()], self::cases()), 1, 0);
    }
}
