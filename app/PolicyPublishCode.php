<?php

namespace App;

use App\Models\AdminUser;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/**
 * The code that confirms publishing a data policy version, or withdrawing
 * the one in force ($action), sent to that Admin user's email. It lasts 10
 * minutes, allows 5 wrong attempts, and is bound to what it was asked for
 * (the exact text to publish, the version to withdraw): if that changes, a
 * new code is needed. Asking for another one replaces the previous one.
 * Ported from ideal-10.com.
 */
class PolicyPublishCode
{
    public const MINUTES = 10;

    public const MAX_ATTEMPTS = 5;

    /** Seconds between two codes sent (ensureCanResend()). */
    public const RESEND_SECONDS = 60;

    public const PUBLISH = 'publish';

    public const WITHDRAW = 'withdraw';

    /**
     * Refuses another code until a minute after the last one was sent
     * (the panel's button counts down the same minute).
     */
    public static function ensureCanResend(AdminUser $user, string $action = self::PUBLISH): void
    {
        $wait = self::pending($user, $action)['resendIn'] ?? 0;

        if ($wait > 0) {
            throw ValidationException::withMessages([
                'code' => __('Espera :time para pedir otro código.', ['time' => self::waitText($wait)]),
            ]);
        }
    }

    /** "45 segundos", "1 minuto", "7 minutos". */
    public static function waitText(int $seconds): string
    {
        return $seconds <= 60
            ? trans_choice(':count segundo|:count segundos', max(1, $seconds))
            : trans_choice(':count minuto|:count minutos', (int) ceil($seconds / 60));
    }

    /** Creates a new code for this user, action and subject; returns it to be sent. */
    public static function issue(AdminUser $user, string $subject, string $action = self::PUBLISH): string
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $expires = now()->addMinutes(self::MINUTES);

        Cache::put(self::key($user, $action), [
            'code' => self::hash($code),
            'content' => hash('sha256', $subject),
            'email' => $user->email,
            'attempts' => 0,
            'expires' => $expires->timestamp,
            'sent' => now()->timestamp,
        ], $expires);

        return $code;
    }

    /**
     * The code waiting to be used, and in how many seconds another one may
     * be asked for.
     *
     * @return array{email: string, expires: int, resendIn: int}|null
     */
    public static function pending(AdminUser $user, string $action = self::PUBLISH): ?array
    {
        $entry = Cache::get(self::key($user, $action));

        return $entry && $entry['expires'] > now()->timestamp
            ? [
                'email' => $entry['email'],
                'expires' => $entry['expires'],
                'resendIn' => max(0, ($entry['sent'] ?? 0) + self::RESEND_SECONDS - now()->timestamp),
            ]
            : null;
    }

    /**
     * Checks a code against the subject it must confirm (the text about to
     * be published, or `version:{id}` to withdraw). Returns the email it was
     * sent to, or an error message; a right code is used up.
     *
     * @return array{email: string}|array{error: string}
     */
    public static function check(AdminUser $user, string $code, string $subject, string $action = self::PUBLISH): array
    {
        $entry = Cache::get(self::key($user, $action));

        if (! $entry || $entry['expires'] <= now()->timestamp) {
            return ['error' => __('El código venció o no se ha pedido. Pide uno nuevo.')];
        }

        if (! hash_equals($entry['content'], hash('sha256', $subject))) {
            return ['error' => $action === self::WITHDRAW
                ? __('La versión vigente cambió después de pedir el código. Pide uno nuevo.')
                : __('El texto cambió después de pedir el código. Pide uno nuevo para confirmar este texto.')];
        }

        if (! hash_equals($entry['code'], self::hash($code))) {
            $entry['attempts']++;

            if ($entry['attempts'] >= self::MAX_ATTEMPTS) {
                Cache::forget(self::key($user, $action));

                return ['error' => __('Demasiados intentos con un código incorrecto. Pide uno nuevo.')];
            }

            Cache::put(self::key($user, $action), $entry, now()->setTimestamp($entry['expires']));

            return ['error' => __('El código no es correcto. Te quedan :count intentos.', ['count' => self::MAX_ATTEMPTS - $entry['attempts']])];
        }

        Cache::forget(self::key($user, $action));

        return ['email' => $entry['email']];
    }

    private static function key(AdminUser $user, string $action): string
    {
        return 'admin-privacy-policy-'.$action.'-code:'.$user->id;
    }

    private static function hash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }
}
