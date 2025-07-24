import type { App } from 'vue';

export type OpenPdfEvent = Event & { isOpenPdfFixed?: boolean };

const Actions = {
    /**
     * Opens a PDF file.
     *
     * This function simulates a mouse click event with the `ctrlKey` and `altKey` pressed.
     * For platforms that don't support opening PDF files with a simple click.
     *
     * @param event Event that will be used to open a PDF file.
     */
    openPdf: (event: OpenPdfEvent) => {
        if (event.target === null) {
            console.warn('Could not fix open PDF event: event target is null');
            return;
        }

        if (event.isOpenPdfFixed === true) {
            // The event has already been fixed, no need to do anything
            return;
        }

        // Create a new MouseEvent with ctrlKey and altKey pressed
        // This is a workaround for platforms that do not support opening
        // PDF files with a simple click
        let newEvent: OpenPdfEvent
            = new MouseEvent('click', { ctrlKey: true, altKey: true });

        newEvent.isOpenPdfFixed = true;

        event.target.dispatchEvent(newEvent);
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
     * Opens a URL in a new tab or window.
     */
    openUrl: (url: string, target?: string) => {
        Actions.topPostAction('open', { url, target });
    },

    /**
     * Opens a new window or tab.
     */
    newWindow: (_: Event) => {
        Actions.topPostAction('newWindow');
    },

    /**
     * Duplicates the current window or tab.
     */
    duplicateWindow: (_: Event) => {
        Actions.topPostAction('duplicateWindow');
    },

    /**
     * Post action to top window.
     */
    topPostAction: (action: string, data?: any) => {
        if (window.top === null) {
            console.warn('Could not post message to top window: top window is null');
            return;
        }

        window.top.postMessage({ action, ...data }, '*');
    },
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
        app.config.globalProperties.$actions = Actions;
        app.provide('$actions', Actions);
    }
};
