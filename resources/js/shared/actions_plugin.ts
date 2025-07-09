import type { App } from 'vue';

const Actions = {
    /**
     * Opens a PDF file.
     *
     * This function simulates a mouse click event with the `ctrlKey` and `altKey` pressed.
     * For platforms that don't support opening PDF files with a simple click.
     *
     * @param event MouseEvent that will be used to open a PDF file.
     */
    openPdf: (event: Event & { isOpenPdfFixed?: boolean }) => {
        if (!event.isOpenPdfFixed) {
            let newEvent: MouseEvent & { isOpenPdfFixed?: boolean }
                = new MouseEvent('click', { ctrlKey: true, altKey: true });

            newEvent.isOpenPdfFixed = true;

            event.target?.dispatchEvent(newEvent);
        }
    },

    /**
     * Navigates back in the browser history.
     */
    back: (_: Event) => window.history.back(),

    /**
     * Navigates forward in the browser history.
     */
    forward: (_: Event) => window.history.forward(),

    /**
     * Opens a new window or tab.
     */
    newWindow: () => {
        window.top?.postMessage({ action: 'newWindow' }, '*');
    },

    /**
     * Duplicates the current window or tab.
     */
    duplicateWindow: () => {
        window.top?.postMessage({ action: 'duplicateWindow' }, '*');
    }
};

/**
 * Actions plugin for Vue.
 */
export type Actions = typeof Actions;

/**
 * Vue plugin to provide common actions.
 *
 * This plugin allows components to access common actions such as navigating back and forward,
 * and opening PDF files with a simulated mouse event.
 */
export const ActionsPlugin = {
    install: (app: App) => {
        app.provide('$actions', Actions);
    }
};
