<?php

namespace App\Office\Services\Mipg\DocumentManagement;

/**
 * A file as the documentary inventory lists it. The columns are the ones of
 * the Formato Único de Inventario Documental; they were not checked against
 * the annex of the Acuerdo AGN 001 de 2024 that fixes them.
 */
final readonly class InventoryRow
{
    private function __construct(
        public string $number,
        public string $code,
        public string $series,
        public string $subject,
        public string $from,
        public string $to,
        public string $box,
        public string $folder,
        public int $folios,
        public string $support,
        public string $notes,
    ) {}

    /**
     * @param  array<string, mixed>  $file  a row of ArchiveFileCatalog
     */
    public static function of(array $file): self
    {
        $electronic = match ($file['electronic_count']) {
            0 => '',
            1 => '1 documento electrónico ('.self::size($file['size']).')',
            default => "{$file['electronic_count']} documentos electrónicos (".self::size($file['size']).')',
        };

        return new self(
            $file['number'],
            $file['series_code'],
            $file['series_name'],
            $file['subject'].($file['party_name'] === '' ? '' : " · {$file['party_name']}"),
            $file['first_date'] ?? $file['opened_on'],
            $file['last_date'] ?? $file['closed_on'] ?? '',
            $file['box'],
            $file['folder'],
            $file['folios'],
            $file['support_label'],
            implode('. ', array_filter([$electronic, $file['notes']])),
        );
    }

    public static function size(int $bytes): string
    {
        return $bytes >= 1048576 ? number_format($bytes / 1048576, 1).' MB' : max(1, (int) round($bytes / 1024)).' KB';
    }

    /**
     * What the files add up to by series, for the records that go with an
     * inventory.
     *
     * @param  iterable<array<string, mixed>>  $files  rows of ArchiveFileCatalog
     * @return array<string, array{name: string, files: int, folios: int, electronic: int, size: int, from: string, to: string}> by code
     */
    public static function bySeries(iterable $files): array
    {
        $groups = [];

        foreach ($files as $file) {
            $row = self::of($file);
            $group = $groups[$row->code] ?? ['name' => $row->series, 'files' => 0, 'folios' => 0, 'electronic' => 0, 'size' => 0, 'from' => '9999', 'to' => ''];
            $groups[$row->code] = [
                'name' => $group['name'], 'files' => $group['files'] + 1, 'folios' => $group['folios'] + $row->folios,
                'electronic' => $group['electronic'] + $file['electronic_count'], 'size' => $group['size'] + $file['size'],
                'from' => min($group['from'], $row->from), 'to' => max($group['to'], $row->to),
            ];
        }

        return $groups;
    }
}
