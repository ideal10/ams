<?php

namespace App\Office\Models\Treasury\IcaTax;

use App\Models\Concerns\AuditsChanges;
use App\Office\Casts\Treasury\MoneyCast;
use App\Office\Enums\Treasury\IcaTax\ActivityType;
use App\Office\Enums\Treasury\IcaTax\CalculationMode;
use App\Office\Enums\Treasury\IcaTax\DeclarationStatus;
use App\Office\Enums\Treasury\IcaTax\FiledVia;
use App\Office\Enums\Treasury\IcaTax\FormLine;
use App\Office\Enums\Treasury\IcaTax\FormType;
use App\Office\Enums\Treasury\IcaTax\InterestMode;
use App\Office\Models\OfficeUser;
use App\Office\Support\Money\MoneyFactory;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Money\Money;

/**
 * An ICA return: one version of a taxpayer's filing for a form, fiscal year
 * and period. A correction is a new version that `replaces` the one in
 * force; once filed, the one it replaces is superseded. Only one version is
 * in force at a time (`in_force_key`, set while filed). Every amount lives
 * on its lines; the totals here are copies for lists and reports.
 *
 * `inputs` keeps what was typed (`IcaDeclarationInput::toArray()`) and
 * `rules_snapshot` the rules the engine used, so a filed return can always be
 * explained as it was calculated.
 *
 * @property string $id
 * @property string $taxpayer_id
 * @property FormType $form_type
 * @property int $fiscal_year
 * @property int|null $period
 * @property int|null $number
 * @property int $version
 * @property string|null $replaces_id
 * @property DeclarationStatus $status
 * @property CalculationMode $calculation_mode
 * @property InterestMode $interest_mode
 * @property ActivityType $activity_type
 * @property int $installments
 * @property CarbonInterface|null $due_on
 * @property CarbonInterface|null $filed_on
 * @property CarbonInterface|null $filed_at
 * @property string|null $filed_by
 * @property FiledVia $filed_via
 * @property string|null $counter_user_id the Counter user who prepared and signed it
 * @property CarbonInterface|null $voided_at
 * @property string|null $voided_by
 * @property string|null $void_reason
 * @property string $taxpayer_identification
 * @property string $taxpayer_name
 * @property Money $tax_due
 * @property Money $balance_due
 * @property Money $favor_balance
 * @property Money $total_payable
 * @property Money $rounding_adjustment The line 38 rounding, booked apart
 * @property array<string, mixed> $inputs
 * @property array<string, mixed>|null $rules_snapshot
 * @property list<array{line: int, financiero_code: string|null, ledger_concept: string, amount: string, label: string}>|null $posting_components
 * @property string|null $in_force_key
 * @property string|null $legacy_id
 * @property string|null $verification_code random code the PDF's QR links to (public verification)
 * @property Taxpayer $taxpayer
 * @property Declaration|null $replaces
 * @property Collection<int, DeclarationLine> $lines
 * @property Collection<int, DeclarationActivity> $activities
 * @property Collection<int, DeclarationSanction> $sanctions
 * @property Collection<int, WithholdingDetail> $withholdingDetails
 */
class Declaration extends Model
{
    use AuditsChanges, HasUlids;

    protected $table = 'ica_tax_declarations';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'form_type' => FormType::class,
            'fiscal_year' => 'integer',
            'period' => 'integer',
            'number' => 'integer',
            'version' => 'integer',
            'status' => DeclarationStatus::class,
            'calculation_mode' => CalculationMode::class,
            'interest_mode' => InterestMode::class,
            'activity_type' => ActivityType::class,
            'filed_via' => FiledVia::class,
            'installments' => 'integer',
            'due_on' => 'date',
            'filed_on' => 'date',
            'filed_at' => 'datetime',
            'voided_at' => 'datetime',
            'tax_due' => MoneyCast::class,
            'balance_due' => MoneyCast::class,
            'favor_balance' => MoneyCast::class,
            'total_payable' => MoneyCast::class,
            'rounding_adjustment' => MoneyCast::class,
            'inputs' => 'array',
            'rules_snapshot' => 'array',
            'posting_components' => 'array',
        ];
    }

    /**
     * The typed inputs and the rules are kept for recalculation, not for the
     * activity log; the lines they produced are what changes matter.
     *
     * @return list<string>
     */
    protected function auditExcludedAttributes(): array
    {
        return ['inputs', 'rules_snapshot', 'posting_components'];
    }

    /**
     * What makes two versions the same return.
     */
    public function returnKey(): string
    {
        return implode(':', [$this->taxpayer_id, $this->form_type->value, $this->fiscal_year, $this->period ?? 0]);
    }

    public function taxpayer(): BelongsTo
    {
        return $this->belongsTo(Taxpayer::class);
    }

    public function replaces(): BelongsTo
    {
        return $this->belongsTo(self::class, 'replaces_id');
    }

    public function replacement(): HasOne
    {
        return $this->hasOne(self::class, 'replaces_id');
    }

    public function filer(): BelongsTo
    {
        return $this->belongsTo(OfficeUser::class, 'filed_by');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(DeclarationLine::class)->orderBy('line');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(DeclarationActivity::class);
    }

    public function sanctions(): HasMany
    {
        return $this->hasMany(DeclarationSanction::class);
    }

    public function withholdingDetails(): HasMany
    {
        return $this->hasMany(WithholdingDetail::class);
    }

    public function paymentSlips(): HasMany
    {
        return $this->hasMany(PaymentSlip::class);
    }

    public function signatures(): HasMany
    {
        return $this->hasMany(DeclarationSignature::class);
    }

    /**
     * The amount of a line, zero when the declaration has none.
     */
    public function lineAmount(FormLine $line): Money
    {
        return $this->lines->firstWhere('line', $line)?->amount ?? MoneyFactory::zero();
    }
}
