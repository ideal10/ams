<?php

namespace App\Office\Services\Mipg\DocumentManagement;

use App\Office\Enums\Mipg\DocumentManagement\RetentionAlert;
use App\Office\Models\Mipg\DocumentManagement\ArchiveFile;
use Illuminate\Database\Eloquent\Builder;

/**
 * The inventory of the files the user sees, and what their retention asks
 * for. An eliminated file is only listed when it is asked for.
 */
final readonly class DocumentInventory
{
    public function __construct(private ArchiveFileCatalog $catalog) {}

    /**
     * @return array{rows: list<array<string, mixed>>, total: int, page: int, pages: int}
     */
    public function search(ArchiveFileSearch $search, ?RetentionAlert $alert, int $page): array
    {
        $files = self::ordered($this->query($search, $alert))->paginate(ArchiveFileCatalog::PER_PAGE, page: max(1, $page));

        return ['rows' => $this->catalog->rows($files->getCollection()), 'total' => $files->total(), 'page' => $files->currentPage(), 'pages' => $files->lastPage()];
    }

    /**
     * Every file of the search, to print.
     *
     * @return list<array<string, mixed>>
     */
    public function all(ArchiveFileSearch $search, ?RetentionAlert $alert): array
    {
        return $this->catalog->rows(self::ordered($this->query($search, $alert))->get());
    }

    /**
     * How many files wait for each thing.
     *
     * @return array<string, int> RetentionAlert => files
     */
    public function alerts(): array
    {
        $counts = [];

        foreach (RetentionAlert::cases() as $alert) {
            $counts[$alert->value] = $alert->apply($this->catalog->query(), ArchiveClock::today())->count();
        }

        return $counts;
    }

    /**
     * By office and series, as an inventory is read.
     *
     * @param  Builder<ArchiveFile>  $query
     * @return Builder<ArchiveFile>
     */
    public static function ordered(Builder $query): Builder
    {
        return $query->orderBy('dependency_name')->orderBy('series_code')->orderBy('year')->orderBy('sequence');
    }

    /**
     * @return Builder<ArchiveFile>
     */
    private function query(ArchiveFileSearch $search, ?RetentionAlert $alert): Builder
    {
        $query = $search->apply($this->catalog->query());

        if ($search->status === null) {
            $query->existing();
        }

        return $alert === null ? $query : $alert->apply($query, ArchiveClock::today());
    }
}
