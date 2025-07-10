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
         * @param locales The locales to use for formatting.
         * @returns The formatted decimal string.
         */
        decimal: (value: number | bigint | Intl.StringNumericLiteral, locales?: Intl.LocalesArgument): string => {
            return new Intl.NumberFormat(locales || Print.getAppLocale(), { style: 'decimal' }).format(value);
        }
    },

    dates: {
        /**
         * Formats a timestamp as a date string.
         * @param timestamp The timestamp to format.
         * @param locales The locales to use for formatting.
         * @returns The formatted date string.
         */
        timestamp: (timestamp: string | number | Date, locales?: Intl.LocalesArgument): string => {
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
        day: (date: string | number | Date, locales?: Intl.LocalesArgument): string => {
            return new Intl.DateTimeFormat(locales || Print.getAppLocale(), { day: '2-digit', month: 'long' }).format(new Date(date));
        },

        /**
         * Formats a date as a date string.
         * @param date The date to format.
         * @param locales The locales to use for formatting.
         * @returns The formatted date string.
         */
        date: (date: string | number | Date, locales?: Intl.LocalesArgument): string => {
            return new Intl.DateTimeFormat(locales || Print.getAppLocale(), {
                day: '2-digit', month: 'long', year: 'numeric'
            }).format(new Date(date));
        },

        /**
         * Formats a date as a month string.
         * @param month The month to format.
         * @param locales The locales to use for formatting.
         * @returns The formatted month string.
         */
        month: (month: number, locales?: Intl.LocalesArgument): string => {
            return new Intl.DateTimeFormat(locales || Print.getAppLocale(), { month: 'long' }).format(new Date(new Date().getFullYear(), month - 1, 1));
        },

        /**
         * Returns a list of month strings.
         * @param locales The locales to use for formatting.
         * @returns The list of month strings.
         */
        months: (locales?: Intl.LocalesArgument): { value: number, name: string }[] => {
            return Array.from({ length: 12 }, (_, i) => ({
                value: i + 1,
                name: new Intl.DateTimeFormat(locales || Print.getAppLocale(), { month: 'long' }).format(new Date(new Date().getFullYear(), i, 1))
            }));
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
