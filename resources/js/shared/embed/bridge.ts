import { router } from '@inertiajs/vue3';
import { fetchFile } from '@/shared/http/fetchFile';

/**
 * Bridge between an AMS page running inside financiero's iframe and the
 * financiero page that hosts it, so both behave as one page.
 *
 * financiero loads the page with `?embedded=<financiero origin>`. That origin
 * is the only one messages are sent to and accepted from, and only from the
 * parent window.
 *
 * Child → parent:
 *  - `navigated {url, title}`: after every visit, so the parent mirrors the
 *    address bar, the tab title and its menu highlight.
 *  - `open {url, target}`: open a URL (other module, external page).
 *  - `new-window` / `duplicate-window`: the parent knows the host URLs.
 *  - `session-expired`: the AMS session is gone; the parent reloads itself,
 *    which mints a fresh embed token.
 *  - `progress {state, value}`: visit progress (0-100), drawn by the parent's
 *    loading title instead of Inertia's progress bar.
 *
 * Parent → child:
 *  - `visit {url}`: go to an AMS URL (browser back/forward, links in financiero).
 */
export const EMBED_CHANNEL = 'ams-embed';

export type ChildMessage =
    | { type: 'navigated'; url: string; title: string }
    | { type: 'open'; url: string; target?: string }
    | { type: 'new-window' }
    | { type: 'duplicate-window' }
    | { type: 'session-expired' }
    | { type: 'progress'; state: 'start' | 'update' | 'end'; value: number };

export type ParentMessage = { type: 'visit'; url: string };

const EMBEDDED_PARAM = 'embedded';

/** The financiero origin from `?embedded=`, or `null` when not embedded (or not a valid origin). */
function readParentOrigin(): string | null {
    const value = new URLSearchParams(window.location.search).get(EMBEDDED_PARAM);

    if (!value || window.parent === window) {
        return null;
    }

    try {
        const url = new URL(value);

        return url.protocol === 'https:' || url.protocol === 'http:' ? url.origin : null;
    } catch {
        return null;
    }
}

const parentOrigin = readParentOrigin();
const embeddedValue = new URLSearchParams(window.location.search).get(EMBEDDED_PARAM);

export const isEmbedded = parentOrigin !== null;

function post(message: ChildMessage): void {
    if (parentOrigin !== null) {
        window.parent.postMessage({ channel: EMBED_CHANNEL, ...message }, parentOrigin);
    }
}

/** Path and query of the current page without the `embedded` parameter. */
function currentUrl(): string {
    const url = new URL(window.location.href);
    url.searchParams.delete(EMBEDDED_PARAM);

    return url.pathname + url.search + url.hash;
}

function announceCurrentPage(): void {
    // The page title is updated after the visit finishes.
    window.requestAnimationFrame(() => post({ type: 'navigated', url: currentUrl(), title: document.title }));
}

function onParentMessage(event: MessageEvent): void {
    if (event.source !== window.parent || event.origin !== parentOrigin) {
        return;
    }

    const data = event.data as (ParentMessage & { channel?: string }) | null;

    if (data?.channel !== EMBED_CHANNEL || data.type !== 'visit' || typeof data.url !== 'string') {
        return;
    }

    const target = new URL(data.url, window.location.origin);

    // Only pages of this app: the parent is trusted, but a visit never leaves AMS.
    if (target.origin === window.location.origin && currentUrl() !== target.pathname + target.search + target.hash) {
        router.visit(target.pathname + target.search + target.hash);
    }
}

/**
 * Visit progress for the parent: Inertia's own bar is off when embedded, so the
 * same NProgress-style trickle (fast at first, never reaching 100 by itself)
 * is reported to the parent, which draws it on its loading title.
 */
function installProgressReporting(): void {
    let value = 0;
    let timer: number | undefined;

    const stop = (): void => {
        window.clearInterval(timer);
        timer = undefined;
    };

    router.on('start', () => {
        stop();
        value = 8;
        post({ type: 'progress', state: 'start', value });
        timer = window.setInterval(() => {
            value += (100 - value) * 0.1;
            post({ type: 'progress', state: 'update', value: Math.min(value, 95) });
        }, 250);
    });

    // File uploads report their real percentage.
    router.on('progress', (event) => {
        const percentage = event.detail.progress?.percentage;

        if (typeof percentage === 'number') {
            value = Math.max(value, percentage);
        }
    });

    router.on('finish', () => {
        stop();
        post({ type: 'progress', state: 'end', value: 100 });
    });
}

/**
 * Keeps `?embedded=` on every visit and wires the messages above. Does
 * nothing outside financiero's iframe.
 */
export function installEmbedBridge(): void {
    if (parentOrigin === null || embeddedValue === null) {
        return;
    }

    router.on('before', (event) => {
        if (!event.detail.visit.url.searchParams.has(EMBEDDED_PARAM)) {
            event.detail.visit.url.searchParams.set(EMBEDDED_PARAM, embeddedValue);
        }
    });

    router.on('navigate', announceCurrentPage);

    installProgressReporting();

    router.on('httpException', (event) => {
        if ([401, 419].includes(event.detail.response.status)) {
            post({ type: 'session-expired' });
        }
    });

    window.addEventListener('message', onParentMessage);
    window.addEventListener('load', announceCurrentPage);
}

/**
 * Opens a URL. Embedded, the parent decides (a module financiero hosts opens
 * as its own page); standalone it is a plain `window.open`.
 */
export function openUrl(url: string, target?: string): void {
    if (isEmbedded) {
        post({ type: 'open', url, target });
    } else {
        window.open(url, target ?? '_blank');
    }
}

/**
 * Downloads a file of AMS without leaving the page. Not `openUrl`: embedded, it
 * would open a page of financiero for a file that never shows in it. Not a link
 * to the URL either: embedded, the browser asks for it without the session
 * cookie, and saves the login page as the file.
 *
 * `onFailure` gets the message for the person when there is no file.
 */
export async function downloadFile(url: string, onFailure: (message: string) => void): Promise<void> {
    let file: Awaited<ReturnType<typeof fetchFile>>;

    try {
        file = await fetchFile(url);
    } catch (error) {
        onFailure((error as Error).message);
        return;
    }

    const link = document.createElement('a');
    link.href = URL.createObjectURL(file.blob);
    link.download = file.name;
    document.body.append(link);
    link.click();
    link.remove();
    // The browser may still be reading it right after the click.
    window.setTimeout(() => URL.revokeObjectURL(link.href), 60_000);
}

/** Opens the module's landing page in a new window (`moduleUrl` is used outside financiero). */
export function newWindow(moduleUrl = '/office'): void {
    if (isEmbedded) {
        post({ type: 'new-window' });
    } else {
        window.open(moduleUrl, '_blank');
    }
}

/** Opens the current page again in a new window. */
export function duplicateWindow(): void {
    if (isEmbedded) {
        post({ type: 'duplicate-window' });
    } else {
        window.open(window.location.href, '_blank');
    }
}
