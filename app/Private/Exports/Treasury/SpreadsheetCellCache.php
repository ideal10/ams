<?php

namespace App\Private\Exports\Treasury;

use DateInterval;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;
use Psr\SimpleCache\CacheInterface;

/**
 * PSR-16 cache backing PhpSpreadsheet's cell collection, used to offload
 * cell objects to disk instead of holding every one in PHP memory for the
 * whole workbook. Without this, PhpSpreadsheet defaults to an in-memory-only
 * cache, and a mass export spanning thousands of properties can exceed the
 * queue worker's memory limit (see MassPersuasiveInvoiceExport,
 * MassAccountStatementExport).
 *
 * Backed by the dedicated 'spreadsheet' file cache store (config/cache.php),
 * not the app's general-purpose store — PhpSpreadsheet may call clear() when
 * disposing of a workbook, which would otherwise wipe unrelated cached data.
 */
class SpreadsheetCellCache implements CacheInterface
{
    protected Repository $store;

    public function __construct()
    {
        $this->store = Cache::store('spreadsheet');
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->store->get($key, $default);
    }

    public function set(string $key, mixed $value, null|int|DateInterval $ttl = null): bool
    {
        return $this->store->put($key, $value, $ttl);
    }

    public function delete(string $key): bool
    {
        return $this->store->forget($key);
    }

    public function clear(): bool
    {
        return $this->store->flush();
    }

    public function getMultiple(iterable $keys, mixed $default = null): iterable
    {
        $result = [];

        foreach ($keys as $key) {
            $result[$key] = $this->get($key, $default);
        }

        return $result;
    }

    public function setMultiple(iterable $values, null|int|DateInterval $ttl = null): bool
    {
        foreach ($values as $key => $value) {
            $this->set($key, $value, $ttl);
        }

        return true;
    }

    public function deleteMultiple(iterable $keys): bool
    {
        foreach ($keys as $key) {
            $this->delete($key);
        }

        return true;
    }

    public function has(string $key): bool
    {
        return $this->store->has($key);
    }
}
