type NumericValue = undefined | null | number | bigint | Intl.StringNumericLiteral;

function locale(): string {
    return document.documentElement.lang || 'es-CO';
}

export function formatDecimal(
    value: NumericValue,
    useGrouping: boolean = true,
    locales?: Intl.LocalesArgument,
): string {
    if (value === undefined || value === null) return 'N/A';
    return new Intl.NumberFormat(locales ?? locale(), {
        style: 'decimal', maximumFractionDigits: 0, useGrouping,
    }).format(value);
}

export function formatFloat(
    value: NumericValue,
    useGrouping: boolean = true,
    minimumFractionDigits: number = 2,
    maximumFractionDigits: number = 2,
    locales?: Intl.LocalesArgument,
): string {
    if (value === undefined || value === null) return 'N/A';
    return new Intl.NumberFormat(locales ?? locale(), {
        style: 'decimal', useGrouping, minimumFractionDigits, maximumFractionDigits,
    }).format(value);
}

export function formatCurrency(
    value: NumericValue,
    currency: string = 'COP',
    currencyDisplay: keyof Intl.NumberFormatOptionsCurrencyDisplayRegistry = 'symbol',
    locales?: Intl.LocalesArgument,
    // Whole-peso amounts round up (ceiling), matching the backend's
    // MoneyFactory::toWholeUnitDecimalString() convention (v0.1-derived —
    // see LateInterestCalculator) rather than the browser's default nearest
    // rounding.
    roundingMode: Intl.NumberFormatOptions['roundingMode'] = 'ceil',
): string {
    if (value === undefined || value === null) return 'N/A';
    return new Intl.NumberFormat(locales ?? locale(), {
        style: 'currency', maximumFractionDigits: 0, useGrouping: true, currency, currencyDisplay, roundingMode,
    }).format(value);
}

export function formatUnit(
    value: NumericValue,
    unit: string,
    unitDisplay?: 'short' | 'narrow' | 'long',
    useGrouping: boolean = true,
    locales?: Intl.LocalesArgument,
): string {
    if (value === undefined || value === null) return 'N/A';
    return new Intl.NumberFormat(locales ?? locale(), {
        style: 'unit', unit, unitDisplay, useGrouping,
    }).format(value);
}
