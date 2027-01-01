<?php

namespace App\Office\Services\Financiero\Bridge\Inbound;

use Illuminate\Http\JsonResponse;

/**
 * What AMS answers Financiero, in the contract's envelope: `ok`, `outcome`,
 * `code`, `retryable` and `message` are always there, and the message is safe
 * to show to staff. A code's prefix tells the sender what to do, and each code
 * has one HTTP status.
 */
final readonly class InboundAnswer
{
    /** @var array<string, array{int, string}> The status and default message of each code */
    private const array CODES = [
        'config.token_missing' => [401, 'La solicitud llegó sin token.'],
        'config.token_invalid' => [403, 'El token no es el de esta entidad.'],
        'config.endpoint_missing' => [404, 'AMS no recibe este mensaje.'],
        'config.tenant_unknown' => [404, 'AMS no tiene una entidad en esta dirección.'],
        'data.payload_invalid' => [422, 'Los datos recibidos no son válidos.'],
        'data.amount_mismatch' => [422, 'Las partes no suman el total.'],
        'data.years_not_open' => [422, 'Una de las vigencias ya está pagada o en otro documento.'],
        'data.document_missing' => [404, 'El documento no existe en AMS.'],
        'data.idempotency_conflict' => [409, 'Este mensaje ya se recibió con otro contenido.'],
        'data.booking_reversed' => [409, 'La reversión de este registro ya se recibió.'],
        'data.document_paid' => [409, 'El documento ya está pagado.'],
        'data.document_annulled' => [409, 'El documento está anulado.'],
        'data.installment_not_open' => [409, 'La cuota ya está pagada.'],
        'data.not_latest_payment' => [409, 'Solo se puede reversar el último abono vigente del acuerdo; reverse primero los abonos posteriores.'],
        'data.receipt_ambiguous' => [409, 'El documento tiene varios recibos activos; indique cuál.'],
        'temporary.rate_limited' => [429, 'AMS está recibiendo demasiadas solicitudes.'],
        'temporary.internal' => [500, 'Error inesperado.'],
        'temporary.database_unavailable' => [503, 'La base de datos no está disponible.'],
    ];

    /**
     * @param  array<string, mixed>  $body
     */
    public function __construct(public int $status, public array $body) {}

    /**
     * @param  array<string, mixed>  $extra  what the message answers beside the envelope
     */
    public static function done(string $outcome, string $message, array $extra = [], int $status = 200): self
    {
        return new self($status, ['ok' => true, 'outcome' => $outcome, 'code' => null, 'retryable' => false, 'message' => $message, ...$extra]);
    }

    /**
     * @param  bool  $isReversedNow  false when it had been undone before
     * @param  array<string, mixed>  $extra
     */
    public static function reversed(bool $isReversedNow, array $extra): self
    {
        return self::done('reversed', 'Reversado.', [$isReversedNow ? 'reversed' : 'already_reversed' => true, ...$extra]);
    }

    /**
     * There was nothing to undo. What it would have undone is refused from now on.
     */
    public static function nothingToReverse(string $message = 'No había nada contabilizado; queda anotada la reversión.'): self
    {
        return self::done('nothing_to_reverse', $message, ['nothing_to_reverse' => true]);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @param  int|null  $status  when it is not the code's own
     */
    public static function refused(string $code, ?string $message = null, array $extra = [], ?int $status = null): self
    {
        [$defaultStatus, $defaultMessage] = self::CODES[$code];

        return new self($status ?? $defaultStatus, [
            'ok' => false,
            'outcome' => null,
            'code' => $code,
            'retryable' => str_starts_with($code, 'temporary.'),
            'message' => $message ?? $defaultMessage,
            ...$extra,
        ]);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    public function with(array $extra): self
    {
        return new self($this->status, [...$this->body, ...$extra]);
    }

    public function isDone(): bool
    {
        return $this->body['ok'] === true;
    }

    public function code(): ?string
    {
        return $this->body['code'];
    }

    /**
     * @param  array<string, string>  $headers
     */
    public function toResponse(array $headers = []): JsonResponse
    {
        return response()->json($this->body, $this->status, $headers);
    }
}
