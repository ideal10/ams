<?php

namespace App\Office\Services\Mipg\DocumentManagement;

use App\Office\Enums\Mipg\DocumentManagement\ArchiveFileStatus;
use App\Office\Enums\Mipg\DocumentManagement\ArchiveStage;
use App\Office\Enums\Mipg\DocumentManagement\ArchiveSupport;
use App\Office\Models\Mipg\DocumentManagement\ArchiveFile;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * The filters of the search of files and of the inventory. An unknown value
 * of a list filters nothing.
 */
final readonly class ArchiveFileSearch
{
    /**
     * @param  string  $text  in the number, the subject, the code, the series or the third party
     * @param  string  $from  Y-m-d, of the opening; '' for any
     */
    public function __construct(
        public string $text = '',
        public ?int $dependency = null,
        public string $series = '',
        public ?ArchiveFileStatus $status = null,
        public ?ArchiveStage $stage = null,
        public ?ArchiveSupport $support = null,
        public string $from = '',
        public string $to = '',
    ) {}

    /**
     * @param  array<string, mixed>  $input
     */
    public static function fromInput(array $input): self
    {
        $text = fn (string $key): string => is_scalar($input[$key] ?? null) ? trim((string) $input[$key]) : '';
        $date = function (string $key) use ($text): string {
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $text($key));

            return $date !== false && $date->format('Y-m-d') === $text($key) ? $text($key) : '';
        };

        return new self(
            $text('search'),
            ctype_digit($text('dependency')) ? (int) $text('dependency') : null,
            $text('series'),
            ArchiveFileStatus::tryFrom($text('status')),
            ArchiveStage::tryFrom($text('stage')),
            ArchiveSupport::tryFrom($text('support')),
            $date('from'),
            $date('to'),
        );
    }

    /**
     * What the form of filters shows.
     *
     * @return array<string, string>
     */
    public function toArray(): array
    {
        return [
            'search' => $this->text, 'dependency' => (string) $this->dependency, 'series' => $this->series, 'status' => $this->status->value ?? '',
            'stage' => $this->stage->value ?? '', 'support' => $this->support->value ?? '', 'from' => $this->from, 'to' => $this->to,
        ];
    }

    /**
     * @param  Builder<ArchiveFile>  $query
     * @return Builder<ArchiveFile>
     */
    public function apply(Builder $query): Builder
    {
        $like = '%'.addcslashes($this->text, '%_\\').'%';

        return $query
            ->when($this->text !== '', fn (Builder $found): Builder => $found->whereAny(['subject', 'series_code', 'series_name', 'party_identification', 'party_name', 'number'], 'like', $like))
            ->when($this->dependency !== null, fn (Builder $found): Builder => $found->where('dependency_code', $this->dependency))
            ->when($this->series !== '', fn (Builder $found): Builder => $found->where('series_code', $this->series))
            ->when($this->status, fn (Builder $found): Builder => $found->where('status', $this->status))
            ->when($this->stage, fn (Builder $found): Builder => $found->where('stage', $this->stage))
            ->when($this->support, fn (Builder $found): Builder => $found->where('support', $this->support))
            ->when($this->from !== '', fn (Builder $found): Builder => $found->where('opened_on', '>=', $this->from))
            ->when($this->to !== '', fn (Builder $found): Builder => $found->where('opened_on', '<=', $this->to));
    }
}
