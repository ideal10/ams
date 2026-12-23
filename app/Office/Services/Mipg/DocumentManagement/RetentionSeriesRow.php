<?php

namespace App\Office\Services\Mipg\DocumentManagement;

use App\Office\Enums\Mipg\DocumentManagement\ArchiveSupport;
use App\Office\Enums\Mipg\DocumentManagement\FinalDisposition;
use App\Office\Exceptions\Mipg\DocumentManagement\DocumentManagementException;
use App\Office\Models\Mipg\DocumentManagement\RetentionSeries;

/**
 * A row of a retention table as the form or the Excel template sends it.
 */
final readonly class RetentionSeriesRow
{
    public const int MAX_YEARS = 100;

    /**
     * @param  list<string>  $documentTypes  in order
     */
    public function __construct(
        public int $dependencyCode,
        public string $officeCode,
        public string $seriesCode,
        public string $seriesName,
        public string $subseriesCode,
        public string $subseriesName,
        public array $documentTypes,
        public ArchiveSupport $support,
        public int $managementYears,
        public int $centralYears,
        public FinalDisposition $disposition,
        public string $procedure,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws DocumentManagementException
     */
    public static function fromInput(array $input): self
    {
        $dependency = self::number($input['dependency_code'] ?? null);

        if ($dependency === null || $dependency < 1) {
            throw self::refusal('dependency_missing');
        }

        $seriesCode = self::code($input, 'series_code');
        $seriesName = self::name($input, 'series_name');

        if ($seriesCode === '' || $seriesName === '') {
            throw self::refusal('series_missing');
        }

        $subseriesCode = self::code($input, 'subseries_code');
        $subseriesName = self::name($input, 'subseries_name');

        if (($subseriesCode === '') !== ($subseriesName === '')) {
            throw self::refusal('subseries_incomplete');
        }

        $types = [];

        foreach (is_array($input['document_types'] ?? null) ? $input['document_types'] : [] as $type) {
            $type = self::squish(is_scalar($type) ? (string) $type : '');

            if (mb_strlen($type) > 200) {
                throw self::refusal('document_type_too_long');
            }

            if ($type !== '' && ! in_array($type, $types, true)) {
                $types[] = $type;
            }
        }

        $office = self::code($input, 'office_code');
        $procedure = self::text($input, 'procedure');

        if (mb_strlen($procedure) > 5000) {
            throw self::refusal('procedure_too_long');
        }

        return new self(
            $dependency,
            $office === '' ? (string) $dependency : $office,
            $seriesCode,
            $seriesName,
            $subseriesCode,
            $subseriesName,
            $types,
            ArchiveSupport::fromText(self::text($input, 'support')) ?? throw self::refusal('support_unknown'),
            self::years($input, 'management_years'),
            self::years($input, 'central_years'),
            FinalDisposition::tryFrom(mb_strtoupper(self::text($input, 'disposition'))) ?? throw self::refusal('disposition_unknown'),
            $procedure,
        );
    }

    /**
     * The rows as series: each valid, none repeated, and one office code per
     * dependency.
     *
     * @param  list<mixed>  $rows
     * @return list<self>
     *
     * @throws DocumentManagementException naming the row
     */
    public static function list(array $rows): array
    {
        $series = [];
        $offices = [];

        foreach (array_values($rows) as $index => $row) {
            try {
                self::add($series, $offices, self::fromInput(is_array($row) ? $row : []));
            } catch (DocumentManagementException $e) {
                throw new DocumentManagementException('series.at_row', ['row' => $index + 1, 'reason' => $e->getMessage()]);
            }
        }

        return array_values($series);
    }

    /**
     * Adds a row to the ones already read, when it fits with them.
     *
     * @param  array<string, self>  $series
     * @param  array<int, string>  $offices  the office code of each dependency
     *
     * @throws DocumentManagementException
     */
    public static function add(array &$series, array &$offices, self $row): void
    {
        if (isset($series[$row->key()])) {
            throw self::refusal('repeated', ['code' => $row->fullCode()]);
        }

        if (($offices[$row->dependencyCode] ??= $row->officeCode) !== $row->officeCode) {
            throw self::refusal('two_office_codes', ['dependency' => $row->dependencyCode, 'first' => $offices[$row->dependencyCode], 'second' => $row->officeCode]);
        }

        $series[$row->key()] = $row;
    }

    /** What makes the row unique in its version. */
    public function key(): string
    {
        return mb_strtolower(implode('|', [$this->dependencyCode, $this->seriesCode, $this->subseriesCode]));
    }

    public function fullCode(): string
    {
        return RetentionSeries::joinCode($this->officeCode, $this->seriesCode, $this->subseriesCode);
    }

    /**
     * @return array<string, mixed> as `RetentionSeries::toRow()`
     */
    public function toArray(string $dependencyName = ''): array
    {
        return [
            'dependency_code' => $this->dependencyCode,
            'dependency_name' => $dependencyName,
            'office_code' => $this->officeCode,
            'series_code' => $this->seriesCode,
            'series_name' => $this->seriesName,
            'subseries_code' => $this->subseriesCode,
            'subseries_name' => $this->subseriesName,
            'management_years' => $this->managementYears,
            'central_years' => $this->centralYears,
            'code' => $this->fullCode(),
            'document_types' => $this->documentTypes,
            'support' => $this->support->value,
            'disposition' => $this->disposition->value,
            'procedure' => $this->procedure,
        ];
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public static function refusal(string $key, array $params = []): DocumentManagementException
    {
        return new DocumentManagementException('series.'.$key, $params);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private static function years(array $input, string $key): int
    {
        $years = self::number($input[$key] ?? null);

        return $years !== null && $years <= self::MAX_YEARS ? $years : throw self::refusal($key, ['max' => self::MAX_YEARS]);
    }

    /**
     * A whole number written as such, or as Excel gives it ("2.0"); null when
     * it is not one.
     */
    private static function number(mixed $value): ?int
    {
        $text = is_scalar($value) ? trim((string) $value) : '';

        return preg_match('/^\d{1,9}(\.0+)?$/', $text) === 1 ? (int) $text : null;
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private static function code(array $input, string $key): string
    {
        $code = self::text($input, $key);

        return preg_match('/^[\p{L}\d.\-]{0,20}$/u', $code) === 1 ? $code : throw self::refusal($key);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private static function name(array $input, string $key): string
    {
        $name = self::squish(self::text($input, $key));

        return mb_strlen($name) <= 200 ? $name : throw self::refusal($key);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private static function text(array $input, string $key): string
    {
        return is_scalar($input[$key] ?? null) ? trim((string) $input[$key]) : '';
    }

    private static function squish(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}
