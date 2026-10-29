<?php

namespace App\Private\Models\Treasury\PropertyTax;

use App\Models\Concerns\AuditsChanges;
use App\Private\Casts\Treasury\MoneyCast;
use App\Private\Enums\Treasury\TransactionStatus;
use App\Private\Models\Treasury\ElectronicPayment;
use App\Private\Models\Treasury\Property;
use App\Traits\HasConsecutive;
use App\Traits\SearchesByProperty;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Money\Money;

/**
 * Property Tax Invoice
 *
 * @property string $id
 * @property int $consecutive The consecutive number of the invoice, shared with `AuthorizedInvoice`'s series
 * @property Money $amount The total amount of the invoice
 * @property array<int> $years Years for which the invoice was generated
 * @property CarbonInterface $due_date Due date for the invoice
 * @property string $barcode_string
 * @property string $barcode_bytes
 * @property Collection $assessments Property tax assessments associated with this invoice
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class Invoice extends Model
{
    use AuditsChanges, HasConsecutive, HasFactory, HasUlids, SearchesByProperty, SoftDeletes;

    protected $table = 'property_tax_invoices';

    protected $guarded = [];

    /**
     * The raw GS1-128 string holds FNC1 control bytes that are not valid UTF-8,
     * so serializing it breaks JSON responses (Inertia props, API payloads).
     *
     * @var list<string>
     */
    protected $hidden = ['barcode_bytes'];

    protected function casts(): array
    {
        return [
            'years' => 'array',
            'due_date' => 'datetime',
            'paid_at' => 'datetime',
            'amount' => MoneyCast::class,
            'administrative_charge' => MoneyCast::class,
        ];
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function electronicPayments(): MorphMany
    {
        return $this->morphMany(ElectronicPayment::class, 'payable');
    }

    /**
     * Payment statuses that still allow the payer to complete the transaction.
     *
     * @return array<int, string>
     */
    private static function openPaymentStatuses(): array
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

    public function assessments(): MorphToMany
    {
        return $this->morphToMany(
            Assessment::class,
            'document',
            'property_tax_assessments_documents',
        );
    }
}
