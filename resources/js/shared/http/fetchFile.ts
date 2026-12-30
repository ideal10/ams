import { failureMessage, REQUEST_FAILED, SERVER_UNREACHABLE } from './failureMessage';

/** The name the server gives the file, or an empty one. */
export function fileNameFrom(disposition: string | null): string {
    const encoded = disposition?.match(/filename\*=utf-8''([^;]+)/i)?.[1];

    if (encoded) {
        try {
            return decodeURIComponent(encoded);
        } catch {
            // Badly encoded: the plain name is used.
        }
    }

    const plain = disposition?.match(/filename=(?:"([^"]*)"|([^;]+))/i);

    return (plain?.[1] ?? plain?.[2] ?? '').trim();
}

async function refusal(response: Response): Promise<string> {
    const known = failureMessage(response.status);

    if (known) {
        return known;
    }

    const body = await response.json().catch(() => null) as { error?: string } | null;

    return body?.error ?? REQUEST_FAILED;
}

/**
 * Asks for a file of AMS. Rejects with the message for the person when what
 * comes is not one: a refusal, or a page such as the login.
 */
export async function fetchFile(url: string): Promise<{ blob: Blob; name: string }> {
    let response: Response;

    try {
        // As JSON, a refusal comes with its status and reason instead of a redirect to the login.
        response = await fetch(url, { headers: { Accept: 'application/json' } });
    } catch {
        throw new Error(SERVER_UNREACHABLE);
    }

    if (!response.ok) {
        throw new Error(await refusal(response));
    }

    const disposition = response.headers.get('Content-Disposition');

    if (!disposition?.toLowerCase().startsWith('attachment')) {
        throw new Error(REQUEST_FAILED);
    }

    try {
        return { blob: await response.blob(), name: fileNameFrom(disposition) };
    } catch {
        throw new Error(SERVER_UNREACHABLE);
    }
}
