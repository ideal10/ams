<?php

namespace App\Traits;

use App\Private\Enums\Treasury\TransactionStatus;
use App\Private\Models\Treasury\ElectronicPayment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * An invoice a citizen can pay electronically (`Invoice`, `AuthorizedInvoice`),
 * and the rule for when one of those payments is still in progress.
 */
trait HasElectronicPayments
{
    public function electronicPayments(): MorphMany
    {
        return $this->morphMany(ElectronicPayment::class, 'payable');
    }

    /**
     * Payment statuses that still allow the payer to complete the transaction.
     *
     * @return array<int, string>
     */
    public static function openPaymentStatuses(): array
    {
        return collect(TransactionStatus::cases())
            ->filter(fn (TransactionStatus $status) => $status->isOpen())
            ->map(fn (TransactionStatus $status) => $status->value)
            ->all();
    }

    /**
     * Invoices with an electronic payment that started recently and has not
     * settled yet. Payments left open longer than the grace period are
     * considered abandoned.
     */
    public function scopeWithOpenElectronicPayment(Builder $query, int $graceHours = 24): void
    {
        $query->whereHas('electronicPayments', fn (Builder $payments) => $payments
            ->whereIn('status', self::openPaymentStatuses())
            ->where('updated_at', '>=', now()->subHours($graceHours)));
    }

    public function hasOpenElectronicPayment(int $graceHours = 24): bool
    {
        return static::query()->whereKey($this->getKey())->withOpenElectronicPayment($graceHours)->exists();
    }
}
