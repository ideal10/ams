import type { PropertyRecord } from '@/organization/types/treasury/PropertyRecord';
import type { Plugin, App } from 'vue';

const Print = {
    getAppLocale: (): string => {
        return document.documentElement.lang;
    },

    numbers: {
        /**
         * Formats a number as a decimal.
         *
         * @param value The number to format.
         * @param useGrouping Whether to use grouping separators (e.g., thousands).
         * @param locales The locales to use for formatting.
         * @returns The formatted decimal string.
         */
        decimal: (
            value: undefined | null | number | bigint | Intl.StringNumericLiteral,
            useGrouping: boolean = true,
            locales?: Intl.LocalesArgument
        ): string => {
            if (value === undefined || value === null) {
                return 'N/A';
            }

            return new Intl.NumberFormat(locales || Print.getAppLocale(), {
                style: 'decimal', maximumFractionDigits: 0, useGrouping
            }).format(value);
        },

        /**
         * Formats a number as a float.
         *
         * @param value The number to format as a float.
         * @param useGrouping Whether to use grouping separators (e.g., thousands).
         * @param minimumFractionDigits The minimum number of fraction digits.
         * @param maximumFractionDigits The maximum number of fraction digits.
         * @param locales The locales to use for formatting.
         * @returns The formatted float string.
         */
        float: (
            value: undefined | null | number | bigint | Intl.StringNumericLiteral,
            useGrouping: boolean = true,
            minimumFractionDigits: number = 2,
            maximumFractionDigits: number = 2,
            locales?: Intl.LocalesArgument
        ): string => {
            if (value === undefined || value === null) {
                return 'N/A';
            }

            return new Intl.NumberFormat(locales || Print.getAppLocale(), {
                style: 'decimal', useGrouping, minimumFractionDigits, maximumFractionDigits
            }).format(value);
        },

        /**
         * Formats a number as a unit.
         */
        unit: (
            value: undefined | null | number | bigint | Intl.StringNumericLiteral,
            unit: string,
            unitDisplay?: 'short' | 'narrow' | 'long',
            useGrouping: boolean = true,
            locales?: Intl.LocalesArgument
        ): string => {
            if (value === undefined || value === null) {
                return 'N/A';
            }

            return new Intl.NumberFormat(locales || Print.getAppLocale(), {
                style: 'unit', unit, unitDisplay, useGrouping
            }).format(value);
        },

        /**
         * Formats a number as a currency.
         *
         * @param value The number to format as a currency.
         * @param locales The locales to use for formatting.
         * @returns The formatted currency string.
         */
        currency: (
            value: undefined | null | number | bigint | Intl.StringNumericLiteral,
            currency: string = 'COP',
            currencyDisplay?: keyof Intl.NumberFormatOptionsCurrencyDisplayRegistry,
            locales?: Intl.LocalesArgument
        ): string => {
            if (value === undefined || value === null) {
                return 'N/A';
            }

            return new Intl.NumberFormat(locales || Print.getAppLocale(), {
                style: 'currency', maximumFractionDigits: 0, useGrouping: true, currencySign: 'accounting', currency, currencyDisplay
            }).format(value);
        }
    },

    dates: {
        /**
         * Formats a timestamp as a date string.
         * @param timestamp The timestamp to format.
         * @param locales The locales to use for formatting.
         * @returns The formatted date string.
         */
        timestamp: (
            timestamp: undefined | null | string | number | Date,
            locales?: Intl.LocalesArgument
        ): string => {
            if (timestamp === undefined || timestamp === null) {
                return 'N/A';
            }

            return new Intl.DateTimeFormat(locales || Print.getAppLocale(), {
                day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false
            }).format(new Date(timestamp));
        },

        /**
         * Formats a date as a day string.
         * @param date The date to format.
         * @param locales The locales to use for formatting.
         * @returns The formatted day string.
         */
        day: (
            date: undefined | null | string | number | Date,
            locales?: Intl.LocalesArgument
        ): string => {
            if (date === undefined || date === null) {
                return 'N/A';
            }

            return new Intl.DateTimeFormat(locales || Print.getAppLocale(), { day: '2-digit', month: 'long' }).format(new Date(date));
        },

        /**
         * Formats a date as a date string.
         * @param date The date to format.
         * @param locales The locales to use for formatting.
         * @returns The formatted date string.
         */
        date: (
            date: undefined | null | string | number | Date,
            locales?: Intl.LocalesArgument
        ): string => {
            if (date === undefined || date === null) {
                return 'N/A';
            }

            return new Intl.DateTimeFormat(locales || Print.getAppLocale(), {
                day: '2-digit', month: 'long', year: 'numeric'
            }).format(new Date(date));
        },

        /**
         * Formats a date as a time string.
         * @param date The date to format.
         * @param locales The locales to use for formatting.
         * @returns The formatted date string.
         */
        time: (
            date: undefined | null | string | number | Date,
            locales?: Intl.LocalesArgument
        ): string => {
            if (date === undefined || date === null) {
                return 'N/A';
            }

            return new Intl.DateTimeFormat(locales || Print.getAppLocale(), {
                hour: 'numeric', minute: '2-digit', second: '2-digit', hour12: false
            }).format(new Date(date));
        },

        /**
         * Formats a date as a datetime string.
         * @param date The date to format.
         * @param locales The locales to use for formatting.
         * @returns The formatted date string.
         */
        datetime: (
            date: undefined | null | string | number | Date,
            locales?: Intl.LocalesArgument
        ): string => {
            if (date === undefined || date === null) {
                return 'N/A';
            }

            return new Intl.DateTimeFormat(locales || Print.getAppLocale(), {
                day: '2-digit', month: 'long', year: 'numeric', hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false
            }).format(new Date(date));
        },

        /**
         * Formats a date as a month string.
         * @param month The month to format.
         * @param locales The locales to use for formatting.
         * @returns The formatted month string.
         */
        month: (
            month: undefined | null | number,
            locales?: Intl.LocalesArgument
        ): string => {
            if (month === undefined || month === null) {
                return 'N/A';
            }

            return new Intl.DateTimeFormat(locales || Print.getAppLocale(), { month: 'long' }).format(new Date(new Date().getFullYear(), month - 1, 1));
        },

        /**
         * Returns a list of month strings.
         * @param locales The locales to use for formatting.
         * @returns The list of month strings.
         */
        month_list: (locales?: Intl.LocalesArgument): { value: number, name: string }[] => {
            return Array.from({ length: 12 }, (_, i) => ({
                value: i + 1,
                name: new Intl.DateTimeFormat(locales || Print.getAppLocale(), { month: 'long' }).format(new Date(new Date().getFullYear(), i, 1))
            }));
        }
    },

    properties: {
        recordEconomicDestination: (
            record: PropertyRecord
        ): string => {
            return `${record.economic_destination_code?.economic_destination?.name ?? 'Sin asignar'} (${record.economic_destination_code?.code})`;
        },

        recordArea: (
            record: PropertyRecord
        ): string => {
            return `${Print.numbers.unit(record.hectares, 'hectare')} - ${Print.numbers.float(record.square_meters)} m²`;
        }
    }
};

/**
 * Print plugin for Vue.
 */
export type Print = typeof Print;

/**
 * Print plugin for formatting numbers and dates.
 *
 * This plugin provides methods to format numbers and dates according to the application's locale.
 * It can be used in Vue components to ensure consistent formatting across the application.
 */
export const PrintPlugin: Plugin = {
    install: (app: App) => {
        app.config.globalProperties.$print = Print;
        app.provide('$print', Print);
    }
};
