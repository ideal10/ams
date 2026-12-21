<?php

namespace App\Office\Services\Parties;

use App\Enums\TenantFeature;
use App\Office\Models\Parties\Party;
use App\Office\Services\Financiero\Bridge\BridgeException;
use App\Office\Services\Financiero\FinancieroTerceros;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Log;

/**
 * Keeps parties in step with Financiero's `terceros`, the primary copy of
 * their shared fields:
 * - synchronize() (scheduled, `parties:sync`) pages through every third
 *   party's fingerprint and copies the ones that differ from the party's,
 *   linking the local parties Financiero turns out to have;
 * - refresh() (on use) does the same for one party, and keeps the copy it has
 *   when Financiero cannot answer.
 *
 * Both need `TenantFeature::Parties` and a Financiero that shares its third
 * parties; without them they do nothing. Third parties AMS has no party for
 * are not copied: parties are created by AMS, not imported.
 */
class PartySynchronizer
{
    /** Fingerprints read per page, and third parties fetched per call. */
    public const int PAGE = 500;

    public function __construct(private FinancieroTerceros $terceros, private PartyWriter $writer) {}

    public function isAvailable(): bool
    {
        return TenantFeature::Parties->active() && $this->terceros->isAvailable();
    }

    /**
     * The party with Financiero's current data, when it changed there.
     */
    public function refresh(Party $party): Party
    {
        if (! $this->isAvailable()) {
            return $party;
        }

        try {
            $tercero = $this->terceros->records([$party->identification_number])[0] ?? null;
        } catch (BridgeException|RequestException|ConnectionException $e) {
            Log::warning('Could not refresh a party from Financiero; keeping its copy.', ['party_id' => $party->id, 'exception' => $e->getMessage()]);

            return $party;
        }

        if ($tercero === null) {
            return $party;
        }

        if ($party->isLinkedToFinanciero() && $party->financiero_fingerprint === ($tercero['fingerprint'] ?? null)) {
            $party->forceFill(['financiero_synced_at' => now()])->save();

            return $party;
        }

        return $this->writer->copy($party, $tercero);
    }

    /**
     * Compares every third party's fingerprint with its party's and copies
     * the changed ones.
     *
     * @return array{checked: int, updated: int, linked: int}
     *
     * @throws BridgeException|RequestException|ConnectionException when Financiero cannot answer (nothing after the failing page is compared)
     */
    public function synchronize(): array
    {
        $summary = ['checked' => 0, 'updated' => 0, 'linked' => 0];

        if (! $this->isAvailable()) {
            return $summary;
        }

        $after = null;

        do {
            $page = $this->terceros->fingerprints($after, self::PAGE);
            $fingerprints = collect($page['items'])->pluck('fingerprint', 'identification_number');
            $parties = Party::query()->whereIn('identification_number', $fingerprints->keys()->all())->get()->keyBy('identification_number');
            $summary['checked'] += $parties->count();

            $changed = $parties->filter(fn (Party $party): bool => $party->financiero_fingerprint !== $fingerprints->get($party->identification_number));

            if ($changed->isNotEmpty()) {
                foreach ($this->terceros->records($changed->keys()->map(fn (mixed $number): string => (string) $number)->values()->all()) as $tercero) {
                    $party = $changed->get($tercero['identification_number'] ?? '');

                    if ($party === null) {
                        continue;
                    }

                    $summary[$party->isLinkedToFinanciero() ? 'updated' : 'linked']++;
                    $this->writer->copy($party, $tercero);
                }
            }

            $after = $page['next_after'];
        } while ($after !== null);

        return $summary;
    }
}
