<?php

namespace App\Office\Services\Financiero;

use App\Office\Services\Financiero\Bridge\BridgeAnswer;
use App\Office\Services\Financiero\Bridge\BridgeException;
use App\Office\Services\Financiero\Bridge\BridgeHealth;
use App\Office\Services\Financiero\Bridge\Messages\TercerosSave;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;

/**
 * Financiero's third parties (`terceros`), through the endpoints it has for
 * `parties` (`api/terceros-save.php`, `api/terceros-records.php`,
 * `api/terceros-fingerprints.php`) and its search (`api/terceros-search.php`).
 * Callers of the first three check `isAvailable()` first: an old Financiero
 * has none of them. A read that fails is thrown, never turned into an empty
 * answer, so an outage is not read as "no such third party".
 *
 * A third party comes back with `financiero_id`, its shared fields (see
 * `TerceroMapper`), `name` and `fingerprint`.
 */
class FinancieroTerceros
{
    public function __construct(private FinancieroApiClient $client, private BridgeHealth $health) {}

    /**
     * Whether the entity's Financiero shares its third parties.
     */
    public function isAvailable(): bool
    {
        return $this->health->ensureKnown()->supports(TercerosSave::CAPABILITY);
    }

    /**
     * Creates or updates the third party of the message's document. Done, or
     * refused by `data.conflict` (changed there, or another document type),
     * the body has it in `tercero`.
     */
    public function save(TercerosSave $tercero): BridgeAnswer
    {
        return $this->client->send($tercero);
    }

    /**
     * The ones whose document or name has the text, as its screens find them.
     *
     * @return list<array<string, mixed>>
     *
     * @throws BridgeException|RequestException|ConnectionException
     */
    public function search(string $text): array
    {
        return array_values($this->client->get('/terceros-search', ['q' => $text]));
    }

    /**
     * @param  list<string>  $identificationNumbers  at most 1000
     * @return list<array<string, mixed>> the ones found
     *
     * @throws BridgeException|RequestException|ConnectionException
     */
    public function records(array $identificationNumbers): array
    {
        if ($identificationNumbers === []) {
            return [];
        }

        return $this->client->get('/terceros-records', ['identification_numbers' => array_values($identificationNumbers)])['items'] ?? [];
    }

    /**
     * One page of every third party's fingerprint, in document order.
     *
     * @return array{items: list<array{identification_number: string, fingerprint: string}>, next_after: string|null}
     *
     * @throws BridgeException|RequestException|ConnectionException
     */
    public function fingerprints(?string $after, int $limit = 500): array
    {
        $page = $this->client->get('/terceros-fingerprints', array_filter(['after' => $after, 'limit' => $limit], fn (mixed $value): bool => $value !== null));

        return ['items' => $page['items'] ?? [], 'next_after' => $page['next_after'] ?? null];
    }
}
