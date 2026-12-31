<?php

namespace App\Office\Services\Financiero\Bridge;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Str;
use Throwable;

/**
 * What came of sending a message: it is done, or it failed with a code whose
 * prefix says what to do about it. `temporary.*` is tried again, `config.*`
 * stops the entity's messages until Financiero is set up, `data.*` needs
 * staff. Nothing else counts as done: a redirect, a page, an empty answer or
 * an outcome nobody asked for is `temporary.unreadable`.
 *
 * A Financiero from before the contract ("contract 0") answers without codes.
 * It is judged by status and by the keys its endpoints already had, never by
 * the text of an error.
 */
final readonly class BridgeAnswer
{
    private const array KINDS = ['temporary', 'config', 'data'];

    /** Longest wait taken from a `Retry-After`: a day. */
    private const int MAX_RETRY_AFTER_SECONDS = 86400;

    /** Keys with which an old Financiero reports a reversal, whatever their value. */
    private const array OLD_REVERSAL_KEYS = ['reversed', 'nothing_to_reverse', 'already_reversed'];

    private const array MESSAGES = [
        'temporary.unreachable' => 'No se pudo conectar con Financiero.',
        'temporary.unreadable' => 'Financiero respondió algo que AMS no puede leer.',
        'temporary.rate_limited' => 'Financiero está recibiendo demasiadas solicitudes.',
        'temporary.database_unavailable' => 'La base de datos de Financiero no está disponible.',
        'temporary.internal' => 'Error inesperado.',
        'config.token_invalid' => 'Financiero no acepta el token de esta entidad.',
        'config.endpoint_missing' => 'El Financiero de esta entidad todavía no recibe este mensaje.',
        'data.booking_reversed' => 'Financiero no contabilizó: tiene este registro como ya reversado.',
        'data.document_missing' => 'Financiero no encontró el documento.',
    ];

    /**
     * @param  int|null  $status  null when Financiero never answered
     * @param  array<string, mixed>|null  $body  null when it is not a JSON object
     * @param  string|null  $outcome  set only when it is done
     * @param  string|null  $code  set only when it failed
     * @param  int|null  $retryAfter  seconds Financiero asked to wait
     * @param  string|null  $waitsFor  the capability a message must wait for, when this Financiero cannot take it
     * @param  bool  $contractInDoubt  whether the answer does not fit the contract Financiero was thought to speak
     * @param  bool  $nothingBooked  whether it proves that no attempt of this message was ever booked
     */
    private function __construct(
        public ?int $status,
        public ?array $body,
        public ?string $outcome,
        public ?string $code,
        public string $message,
        public ?int $retryAfter = null,
        public ?string $waitsFor = null,
        public bool $contractInDoubt = false,
        public bool $nothingBooked = false,
    ) {}

    /**
     * @param  list<string>  $outcomes  the message's `OUTCOMES`
     * @param  int  $contract  the contract Financiero is thought to speak
     */
    public static function read(Response $response, array $outcomes, int $contract): self
    {
        $status = $response->status();
        $json = $response->json();
        $body = is_array($json) && ! array_is_list($json) ? $json : null;
        $confirmed = $response->successful() && ($body['ok'] ?? null) === true;

        if ($confirmed && in_array($body['outcome'] ?? null, $outcomes, true)) {
            return new self($status, $body, $body['outcome'], null, self::text($body) ?? '', contractInDoubt: $contract < Contract::VERSION);
        }

        $code = $body['code'] ?? null;

        if (is_string($code) && in_array(Str::before($code, '.'), self::KINDS, true)) {
            return new self(
                $status, $body, null, $code, self::text($body) ?? self::MESSAGES[$code] ?? $code,
                retryAfter: self::retryAfter($response),
                contractInDoubt: $contract < Contract::VERSION || $code === 'config.endpoint_missing',
                nothingBooked: $code === 'config.accounts_missing' || (str_starts_with($code, 'data.') && $code !== 'data.idempotency_conflict'),
            );
        }

        $speaksTheContract = $contract >= Contract::VERSION || array_key_exists('outcome', $body ?? []);
        $isMissing = $response->redirect() || ($status === 404 && ! isset($body['error']));

        if ($speaksTheContract && ($response->successful() || $isMissing)) {
            return self::failed('temporary.unreadable', $status, $body, contractInDoubt: true);
        }

        if ($confirmed) {
            return self::readOldConfirmation($status, $body, $outcomes);
        }

        return match (true) {
            $isMissing => self::failed('config.endpoint_missing', $status, $body, waitsFor: Contract::SPOKEN, contractInDoubt: true),
            in_array($status, [401, 403], true) => self::failed('config.token_invalid', $status, $body),
            $status === 404 => self::failed('data.document_missing', $status, $body),
            $status === 429 => self::failed('temporary.rate_limited', $status, $body, retryAfter: self::retryAfter($response)),
            $status === 503 => self::failed('temporary.database_unavailable', $status, $body, retryAfter: self::retryAfter($response)),
            $status === 408, $status >= 500 => self::failed('temporary.internal', $status, $body, retryAfter: self::retryAfter($response)),
            $status >= 400 => self::failed('data.payload_invalid', $status, $body),
            default => self::failed('temporary.unreadable', $status, $body, contractInDoubt: true),
        };
    }

    public static function unreachable(): self
    {
        return self::failed('temporary.unreachable');
    }

    /**
     * A failure found in AMS, before anything was sent.
     */
    public static function refused(string $code, string $message): self
    {
        return new self(null, null, null, $code, $message);
    }

    /**
     * The same answer, taken for done: what the message asks for is already so.
     */
    public function asDone(string $outcome): self
    {
        return new self($this->status, $this->body, $outcome, null, $this->message);
    }

    public function isDone(): bool
    {
        return $this->outcome !== null;
    }

    public function isTemporary(): bool
    {
        return str_starts_with((string) $this->code, 'temporary.');
    }

    /**
     * Whether the message's own data was refused, so staff must act.
     */
    public function isData(): bool
    {
        return str_starts_with((string) $this->code, 'data.');
    }

    /**
     * Whether the entity's Financiero must be set up before it can take any message.
     */
    public function isConfig(): bool
    {
        return $this->waitsFor === null && str_starts_with((string) $this->code, 'config.');
    }

    /**
     * An old Financiero's `ok: true`.
     *
     * @param  array<string, mixed>  $body
     * @param  list<string>  $outcomes
     */
    private static function readOldConfirmation(int $status, array $body, array $outcomes): self
    {
        $isReversal = in_array('reversed', $outcomes, true);

        if ($isReversal && array_intersect_key($body, array_flip(self::OLD_REVERSAL_KEYS)) === []) {
            return self::failed('temporary.unreadable', $status, $body, contractInDoubt: true);
        }

        // It booked nothing: it holds this voucher as reversed.
        if (! $isReversal && ($body['already_reversed'] ?? false) === true) {
            return self::failed('data.booking_reversed', $status, $body);
        }

        $outcome = $isReversal && ($body['nothing_to_reverse'] ?? false) === true ? 'nothing_to_reverse' : $outcomes[0];

        return new self($status, $body, $outcome, null, self::text($body) ?? '');
    }

    /**
     * @param  array<string, mixed>|null  $body
     */
    private static function failed(string $code, ?int $status = null, ?array $body = null, ?int $retryAfter = null, ?string $waitsFor = null, bool $contractInDoubt = false): self
    {
        $default = self::MESSAGES[$code] ?? 'Financiero rechazó los datos.';

        return new self($status, $body, null, $code, self::text($body) ?? $default, $retryAfter, $waitsFor, $contractInDoubt);
    }

    /**
     * @param  array<string, mixed>|null  $body
     */
    private static function text(?array $body): ?string
    {
        $text = $body['message'] ?? $body['error'] ?? null;

        return is_string($text) && trim($text) !== '' ? $text : null;
    }

    /**
     * Null when it names no time to come, so AMS's own waiting times apply.
     */
    private static function retryAfter(Response $response): ?int
    {
        $value = trim($response->header('Retry-After'));

        if ($value === '') {
            return null;
        }

        try {
            $seconds = ctype_digit($value) ? (int) $value : (int) ceil(now()->diffInSeconds(CarbonImmutable::parse($value), false));
        } catch (Throwable) {
            return null;
        }

        return $seconds > 0 ? min($seconds, self::MAX_RETRY_AFTER_SECONDS) : null;
    }
}
