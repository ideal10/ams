<?php

namespace App\Site\Support;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * Tells spam from real messages on the Site's contact form. A spammy message is
 * answered like any other (so bots don't learn what gave them away) but is
 * neither stored nor mailed.
 *
 * Besides these checks the form has a honeypot (StoreContactRequest) and
 * rate limits (the "contact" limiter in RouteServiceProvider).
 */
class ContactSpamFilter
{
    /** Faster than this, from opening the page to sending, is a bot. */
    public const MIN_SECONDS = 3;

    /** More links than this in the message is spam. */
    public const MAX_LINKS = 2;

    private const URL = '~(https?://|www\.)~i';

    /** The signed time the form was opened: a prop of the contact page. */
    public static function token(): string
    {
        return Crypt::encryptString((string) now()->timestamp);
    }

    /**
     * Why it's spam ('token', 'too_fast', 'links', 'markup', 'names'), or
     * null for a real message.
     *
     * @param  array<string, mixed>  $data  the validated form
     */
    public static function reason(array $data): ?string
    {
        $openedAt = static::openedAt($data['form_token'] ?? null);

        if ($openedAt === null) {
            return 'token';
        }
        if (now()->timestamp - $openedAt < self::MIN_SECONDS) {
            return 'too_fast';
        }

        $fields = array_map('strval', array_filter([
            $data['nombre'] ?? null, $data['apellido'] ?? null, $data['entidad'] ?? null,
            $data['telefono'] ?? null, $data['message'] ?? null,
        ]));

        if (preg_match_all(self::URL, (string) ($data['message'] ?? '')) > self::MAX_LINKS) {
            return 'links';
        }
        foreach ($fields as $value) {
            if (preg_match('~<\s*a\s|</\s*\w|\[\s*(url|link)~i', $value)) {
                return 'markup';
            }
        }
        foreach (['nombre', 'apellido', 'entidad'] as $field) {
            $value = (string) ($data[$field] ?? '');
            if (! preg_match('~\p{L}~u', $value) || preg_match(self::URL, $value)) {
                return 'names';
            }
        }

        return null;
    }

    /** Unix time in the token, or null if it is missing or was tampered with. */
    private static function openedAt(mixed $token): ?int
    {
        if (! is_string($token) || $token === '') {
            return null;
        }

        try {
            $time = Crypt::decryptString($token);
        } catch (DecryptException) {
            return null;
        }

        return ctype_digit($time) ? (int) $time : null;
    }
}
