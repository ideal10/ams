<?php

namespace App\Office\Models\Treasury\IcaTax;

use App\Models\Concerns\AuditsChanges;
use App\Office\Enums\Treasury\IcaTax\FormType;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * A prompt-payment discount: the percentage that applies when the return is
 * paid on or before `paid_until`. The earliest date not yet past wins.
 *
 * @property int $id
 * @property FormType $form_type
 * @property int $fiscal_year
 * @property CarbonInterface $paid_until
 * @property string $percentage
 * @property string|null $statute_reference
 */
class Discount extends Model
{
    use AuditsChanges;

    protected $table = 'ica_tax_discounts';

    protected $fillable = ['form_type', 'fiscal_year', 'paid_until', 'percentage', 'statute_reference'];

    protected function casts(): array
    {
        return [
            'form_type' => FormType::class,
            'fiscal_year' => 'integer',
            'paid_until' => 'date',
        ];
    }

    public static function forPayment(FormType $formType, int $fiscalYear, CarbonInterface $paidOn): ?self
    {
        return self::query()
            ->where('form_type', $formType)
            ->where('fiscal_year', $fiscalYear)
            ->whereDate('paid_until', '>=', $paidOn->toDateString())
            ->orderBy('paid_until')
            ->first();
    }
}
