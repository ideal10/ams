<?php

namespace App\Office\Models\Treasury\IcaTax;

use App\Models\Concerns\AuditsChanges;
use App\Office\Enums\Treasury\IcaTax\FormType;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * When a return is due: by form, fiscal year and period, optionally only for
 * identification numbers whose last digit falls in a range.
 *
 * @property int $id
 * @property FormType $form_type
 * @property int $fiscal_year
 * @property int|null $period
 * @property int|null $last_digit_from
 * @property int|null $last_digit_to
 * @property CarbonInterface $due_on
 */
class DueDate extends Model
{
    use AuditsChanges;

    protected $table = 'ica_tax_due_dates';

    protected $fillable = ['form_type', 'fiscal_year', 'period', 'last_digit_from', 'last_digit_to', 'due_on'];

    protected function casts(): array
    {
        return [
            'form_type' => FormType::class,
            'fiscal_year' => 'integer',
            'period' => 'integer',
            'last_digit_from' => 'integer',
            'last_digit_to' => 'integer',
            'due_on' => 'date',
        ];
    }

    /**
     * The due date of a return, or null when the calendar has none.
     */
    public static function resolve(FormType $formType, int $fiscalYear, ?int $period, string $identificationNumber): ?CarbonInterface
    {
        $digits = preg_replace('/\D/', '', $identificationNumber);
        $lastDigit = $digits === '' ? null : (int) substr($digits, -1);

        return self::query()
            ->where('form_type', $formType)
            ->where('fiscal_year', $fiscalYear)
            ->when($period === null, fn ($query) => $query->whereNull('period'), fn ($query) => $query->where('period', $period))
            ->get()
            ->first(fn (self $row): bool => $row->last_digit_from === null
                || ($lastDigit !== null && $lastDigit >= $row->last_digit_from && $lastDigit <= ($row->last_digit_to ?? $row->last_digit_from)))
            ?->due_on;
    }
}
