<?php

namespace App\Office\Models\Treasury\PropertyTax\Concerns;

use App\Office\Exceptions\Treasury\DocumentAnnulmentException;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * A document that can be annulled, which keeps its number and stays on record.
 *
 * Annulled documents are ordinary rows: every query and relation returns them
 * unless it asks for `notAnnulled()`. Being annulled is not being deleted.
 *
 * @property CarbonInterface|null $annulled_at
 *
 * @method static Builder<static> annulled()
 * @method static Builder<static> notAnnulled()
 *
 * @mixin Model
 */
trait HasAnnulment
{
    protected function initializeHasAnnulment(): void
    {
        $this->mergeCasts(['annulled_at' => 'datetime']);
    }

    public function scopeAnnulled(Builder $query): void
    {
        $query->whereNotNull($this->qualifyColumn('annulled_at'));
    }

    public function scopeNotAnnulled(Builder $query): void
    {
        $query->whereNull($this->qualifyColumn('annulled_at'));
    }

    public function isAnnulled(): bool
    {
        return $this->annulled_at !== null;
    }

    /**
     * Annul the document. The row is locked first, so a payment that is being
     * recorded at the same moment is either seen here or finds it annulled.
     * Tried again when the worker that sends its copy to Financiero writes on
     * that copy's posting meanwhile.
     *
     * @return bool Whether it was annulled now; false when it already was.
     *
     * @throws DocumentAnnulmentException
     */
    public function annul(): bool
    {
        return DB::transaction(function (): bool {
            $this->refreshLocked();

            if ($this->isAnnulled()) {
                return false;
            }

            $this->assertCanBeAnnulled();

            $this->annulled_at = now();
            $this->save();
            $this->annulmentChanged();

            return true;
        }, attempts: 3);
    }

    /**
     * Undo the annulment.
     */
    public function reinstate(): void
    {
        DB::transaction(function (): void {
            $this->refreshLocked();

            $this->annulled_at = null;
            $this->save();
            $this->annulmentChanged();
        }, attempts: 3);
    }

    /**
     * What else follows from annulling it or undoing that, in the same
     * transaction.
     */
    protected function annulmentChanged(): void {}

    /**
     * @throws DocumentAnnulmentException
     */
    public function assertCanBeAnnulled(): void
    {
        $reason = $this->annulmentBlockedReason();

        if ($reason !== null) {
            throw new DocumentAnnulmentException($reason);
        }
    }

    /**
     * Take the row's lock and its current values. Only holds inside a
     * transaction.
     */
    public function refreshLocked(): void
    {
        $current = $this->newQueryWithoutScopes()->whereKey($this->getKey())->lockForUpdate()->firstOrFail();

        $this->setRawAttributes($current->getAttributes(), true);
    }

    /**
     * The translation key of the reason it cannot be annulled, if any.
     */
    protected function annulmentBlockedReason(): ?string
    {
        return ($this->getAttributes()['paid_at'] ?? null) !== null
            ? 'exceptions.office.treasury.property_tax.cannot_annul_paid_invoice'
            : null;
    }
}
