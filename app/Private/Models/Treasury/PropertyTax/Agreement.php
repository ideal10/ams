<?php

namespace App\Private\Models\Treasury\PropertyTax;

use App\Private\Casts\Treasury\MoneyCast;
use App\Private\Models\Treasury\Property;
use App\Traits\HasConsecutive;
use App\Traits\SearchesByProperty;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Property Tax Agreement ("acuerdo de pago")
 *
 * Spreads one property's multi-year tax debt across installments instead of
 * a single lump payment. Reuses already-computed `Assessment` totals the
 * same way `AuthorizedInvoice` does (via the shared `document`/
 * `property_tax_assessments_documents` pivot) — it does not recompute any
 * interest/discount math itself.
 *
 * @property string $id
 * @property string|null $property_id
 * @property string|null $account_statement_id
 * @property int $consecutive
 * @property float $total_amount
 * @property array<int> $years
 * @property CarbonInterface $agreed_at
 * @property CarbonInterface|null $annulled_at
 * @property CarbonInterface|null $paid_at
 * @property string|null $ip
 * @property Collection $assessments
 * @property Collection<AgreementInstallment> $installments
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class Agreement extends Model
{
    use HasConsecutive, HasFactory, HasUlids, LogsActivity, SearchesByProperty, SoftDeletes;

    protected $table = 'property_tax_agreements';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'years' => 'array',
            'agreed_at' => 'datetime',
            'annulled_at' => 'datetime',
            'paid_at' => 'datetime',
            'total_amount' => MoneyCast::class,
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['annulled_at', 'paid_at'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function accountStatement(): BelongsTo
    {
        return $this->belongsTo(AccountStatement::class);
    }

    public function installments(): HasMany
    {
        return $this->hasMany(AgreementInstallment::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(AgreementPayment::class);
    }

    public function assessments(): MorphToMany
    {
        return $this->morphToMany(
            Assessment::class,
            'document',
            'property_tax_assessments_documents',
        );
    }

    public function annul(): void
    {
        if ($this->annulled_at !== null) {
            return;
        }

        foreach ($this->installments as $installment) {
            $payments = $installment->payments()
                ->whereNull('property_tax_agreement_payments.reversed_at')
                ->get();

            foreach ($payments as $payment) {
                $payment->reverse();
            }
        }

        $this->annulled_at = now();
        $this->save();
    }
}
