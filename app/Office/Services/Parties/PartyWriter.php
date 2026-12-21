<?php

namespace App\Office\Services\Parties;

use App\Enums\TenantFeature;
use App\Office\Exceptions\Parties\PartyWriteBlocked;
use App\Office\Models\Parties\Party;
use App\Office\Services\Financiero\Bridge\BridgeAnswer;
use App\Office\Services\Financiero\Bridge\BridgeException;
use App\Office\Services\Financiero\FinancieroTerceros;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * The only writer of `parties` besides `PartySynchronizer`.
 *
 * Financiero's `terceros` is the primary copy of the shared fields
 * (`Party::SHARED`), so save() writes there first, copies back what
 * Financiero answers, and only then saves the fields only AMS keeps
 * (`Party::LOCAL`). If Financiero cannot take the write, nothing is written
 * in AMS and `PartyWriteBlocked` says why; reads keep working.
 *
 * saveLocal() is the property tax path: it never calls Financiero, and on a
 * party already linked to Financiero it only changes the AMS-only fields.
 *
 * Everything needs `TenantFeature::Parties`; calls to Financiero also need a
 * Financiero that shares its third parties (`FinancieroTerceros::isAvailable()`).
 */
class PartyWriter
{
    public function __construct(private FinancieroTerceros $terceros) {}

    /**
     * Creates or updates a party in Financiero, then in AMS. Shared fields
     * left null are not sent, so Financiero keeps them.
     *
     * @param  array<string, mixed>  $attributes  Party::SHARED and Party::LOCAL fields
     * @param  string|null  $userDocument  the staff member's document, for Financiero's audit
     *
     * @throws PartyWriteBlocked
     */
    public function save(array $attributes, ?Party $party = null, ?string $userDocument = null): Party
    {
        $this->ensureFinancieroWritable();

        $number = IdentificationNumber::normalize($attributes['identification_number'] ?? $party?->identification_number);
        $party ??= Party::query()->where('identification_number', $number)->first();
        $this->ensureNumberIsFree($number, $party);

        $answer = $this->terceros->save(TerceroMapper::toTercero([
            // A new party is a taxpayer unless told otherwise: Financiero needs at least one type.
            ...($party !== null ? TerceroMapper::shared($party) : ['is_taxpayer' => true]),
            ...Arr::only($attributes, Party::SHARED),
            'identification_number' => $number,
        ], $party?->isLinkedToFinanciero() ? $party->financiero_fingerprint : null, $userDocument));
        $tercero = $answer->body['tercero'] ?? null;

        if (! $answer->isDone() || ! is_array($tercero)) {
            $this->refuse($answer, $number, $party);
        }

        return DB::transaction(function () use ($party, $tercero, $attributes): Party {
            $party = $this->copy($party ?? new Party, $tercero);
            $local = Arr::only($attributes, Party::LOCAL);

            if ($local !== []) {
                $party->fill($local)->save();
            }

            return $party;
        });
    }

    /**
     * Makes sure Financiero has the party, as ICA needs it there: a linked
     * party is returned as it is; an unlinked one Financiero already has (by
     * number) is linked to it and takes its data; any other is created there.
     *
     * @throws PartyWriteBlocked
     */
    public function ensureInFinanciero(Party $party, ?string $userDocument = null): Party
    {
        $this->ensureFinancieroWritable();

        if ($party->isLinkedToFinanciero()) {
            return $party;
        }

        try {
            $found = $this->terceros->records([$party->identification_number])[0] ?? null;
        } catch (BridgeException|RequestException|ConnectionException $e) {
            throw new PartyWriteBlocked('exceptions.office.parties.financiero_unreachable', previous: $e);
        }

        if ($found !== null) {
            return $this->copy($party, $found);
        }

        return $this->save([], $party, $userDocument);
    }

    /**
     * Creates or updates a party in AMS only (property tax). On a party
     * already linked to Financiero only the AMS-only fields change: the
     * shared ones are Financiero's.
     *
     * @param  array<string, mixed>  $attributes  Party::SHARED and Party::LOCAL fields; `identification_number` is required
     *
     * @throws PartyWriteBlocked
     */
    public function saveLocal(array $attributes, ?Party $party = null): Party
    {
        $this->ensureFeature();

        $number = IdentificationNumber::normalize($attributes['identification_number'] ?? $party?->identification_number);
        $party ??= Party::query()->firstOrNew(['identification_number' => $number]);
        $this->ensureNumberIsFree($number, $party->exists ? $party : null);

        $fields = $party->isLinkedToFinanciero()
            ? Arr::only($attributes, Party::LOCAL)
            : [...Arr::only($attributes, [...Party::SHARED, ...Party::LOCAL]), 'identification_number' => $number];

        $party->fill($fields)->save();

        return $party;
    }

    /**
     * Copies a Financiero third party onto the party and links it.
     *
     * @param  array<string, mixed>  $tercero
     */
    public function copy(Party $party, array $tercero): Party
    {
        $party->fill(TerceroMapper::toParty($tercero, $party->identification_type));
        $party->forceFill([
            'financiero_id' => isset($tercero['financiero_id']) ? (int) $tercero['financiero_id'] : $party->financiero_id,
            'financiero_linked_at' => $party->financiero_linked_at ?? now(),
            'financiero_fingerprint' => $tercero['fingerprint'] ?? null,
            'financiero_synced_at' => now(),
        ])->save();

        return $party;
    }

    /**
     * @throws PartyWriteBlocked
     */
    private function ensureFeature(): void
    {
        if (! TenantFeature::Parties->active()) {
            throw new PartyWriteBlocked('exceptions.office.parties.feature_off');
        }
    }

    /**
     * @throws PartyWriteBlocked
     */
    private function ensureFinancieroWritable(): void
    {
        $this->ensureFeature();

        if (! $this->terceros->isAvailable()) {
            throw new PartyWriteBlocked('exceptions.office.parties.financiero_without_terceros');
        }
    }

    /**
     * @throws PartyWriteBlocked
     */
    private function ensureNumberIsFree(string $number, ?Party $party): void
    {
        $taken = Party::query()
            ->where('identification_number', $number)
            ->when($party?->exists, fn ($query) => $query->whereKeyNot($party->getKey()))
            ->exists();

        if ($taken) {
            throw new PartyWriteBlocked('exceptions.office.parties.identification_taken', ['number' => $number]);
        }
    }

    /**
     * Turns what Financiero answered instead of saving into PartyWriteBlocked. A third party that
     * changed there first is copied before refusing, so the next try starts
     * from Financiero's data.
     *
     * @throws PartyWriteBlocked
     */
    private function refuse(BridgeAnswer $answer, string $number, ?Party $party): never
    {
        $current = $answer->body['tercero'] ?? null;

        if ($answer->code === 'data.conflict' && is_array($current)) {
            $this->copy($party ?? new Party, $current);

            throw new PartyWriteBlocked('exceptions.office.parties.financiero_changed', ['number' => $number]);
        }

        if ($answer->isDone() || $answer->isTemporary()) {
            throw new PartyWriteBlocked('exceptions.office.parties.financiero_unreachable');
        }

        throw new PartyWriteBlocked('exceptions.office.parties.financiero_rejected', ['number' => $number, 'reason' => $answer->message]);
    }
}
