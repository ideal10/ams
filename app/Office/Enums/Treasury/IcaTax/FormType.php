<?php

namespace App\Office\Enums\Treasury\IcaTax;

/**
 * The ICA returns AMS takes. The annual return is the national single form
 * (formulario único nacional); the withholding returns are filed by period.
 *
 * SIMPLE regime taxpayers pay their consolidated ICA to DIAN, which
 * transfers it to the municipality: AMS records those transfers
 * (`SimpleRegimeTransfer`) and takes no SIMPLE return of its own.
 */
enum FormType: string
{
    case ANNUAL = 'annual';
    case WITHHOLDING = 'withholding';
    case SELF_WITHHOLDING = 'self_withholding';
    case SIMPLE = 'simple';

    public function isPeriodic(): bool
    {
        return $this !== self::ANNUAL;
    }

    /**
     * A return that declares amounts withheld, one row per withholding,
     * instead of income and activities.
     */
    public function isWithholding(): bool
    {
        return $this === self::WITHHOLDING || $this === self::SELF_WITHHOLDING;
    }

    /**
     * Whether AMS takes this return. SIMPLE is collected by DIAN.
     */
    public function isFileable(): bool
    {
        return $this !== self::SIMPLE;
    }

    /**
     * The form lines this return prints and stores; null for every line of
     * the national form.
     *
     * @return list<FormLine>|null
     */
    public function lines(): ?array
    {
        if (! $this->isWithholding()) {
            return null;
        }

        return [
            FormLine::TOTAL_TAX, FormLine::SANCTIONS, FormLine::BALANCE_DUE, FormLine::FAVOR_BALANCE,
            FormLine::AMOUNT_TO_PAY, FormLine::INTEREST, FormLine::TOTAL_TO_PAY, FormLine::TOTAL_WITH_VOLUNTARY,
        ];
    }

    /**
     * How a line is labelled on this return: on a withholding return line 25
     * is what was withheld.
     */
    public function lineLabel(FormLine $line): string
    {
        return match (true) {
            $this === self::WITHHOLDING && $line === FormLine::TOTAL_TAX => 'Total retenciones practicadas en el período',
            $this === self::SELF_WITHHOLDING && $line === FormLine::TOTAL_TAX => 'Total autorretenciones del período',
            default => $line->label(),
        };
    }

    /**
     * Options for the forms AMS takes.
     *
     * @return list<self>
     */
    public static function fileable(): array
    {
        return array_values(array_filter(self::cases(), fn (self $type): bool => $type->isFileable()));
    }

    public function label(): string
    {
        return match ($this) {
            self::ANNUAL => 'Declaración anual',
            self::WITHHOLDING => 'Retención (ReteICA)',
            self::SELF_WITHHOLDING => 'Autorretención',
            self::SIMPLE => 'Régimen SIMPLE',
        };
    }
}
