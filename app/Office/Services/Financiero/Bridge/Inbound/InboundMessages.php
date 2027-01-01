<?php

namespace App\Office\Services\Financiero\Bridge\Inbound;

use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Services\Financiero\Bridge\Contract;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * Takes the messages Financiero sends, each one once. A message is first
 * written in the posting log, by its sender's key, and committed; then it is
 * applied in a second transaction that locks that row. So nothing that arrived
 * is lost, two deliveries at once are taken one after the other, and:
 *
 * - one already applied is answered again as it was, and is refused when it
 *   comes back with another content;
 * - one that was refused is applied again when it comes back, with whatever
 *   content it then has. Only successes are repeated.
 *
 * A message that undoes another may come first. It then finds nothing, but
 * stays as a mark, and the one it undoes is refused when it arrives.
 */
class InboundMessages
{
    /** What every key of Financiero's begins with. */
    public const string KEY_PREFIX = 'fin:';

    private const int KEY_MAX_LENGTH = 191;

    public function __construct(private InboundErrors $errors) {}

    /**
     * @param  string  $type  the message's name in the contract
     * @param  string|null  $documentKey  the key of the body with the number of the document it is about, to show it by when it is refused
     * @param  Closure(array<string, mixed>, FinancieroPosting): InboundAnswer  $apply  does what the body asks and points the posting to its document. It may run again after a deadlock, so it reads every model itself, locked before anything else
     *
     * @throws InboundRefusal
     */
    public function handle(Request $request, string $type, FinancieroPostingOperation $operation, ?string $documentKey, Closure $apply): InboundAnswer
    {
        $key = $this->key($request);
        [$body, $hash] = $this->content($request);
        $correlationId = $request->header('X-Correlation-Id');
        $content = [
            'payload' => $body,
            'content_hash' => $hash,
            'correlation_id' => Str::isUlid($correlationId) ? $correlationId : null,
        ];
        $number = $documentKey === null ? null : ($body[$documentKey] ?? null);

        $id = FinancieroPosting::query()->firstOrCreate(['idempotency_key' => $key], [
            'direction' => FinancieroPosting::IN,
            'type' => $type,
            'operation' => $operation,
            'status' => FinancieroPostingStatus::PENDING,
            'document_number' => is_scalar($number) ? Str::limit((string) $number, 40, '') : null,
            ...$content,
        ])->id;

        try {
            return DB::transaction(function () use ($id, $type, $body, $content, $apply): InboundAnswer {
                $posting = $this->locked($id);

                if ($posting->type !== $type) {
                    return InboundAnswer::refused('data.idempotency_conflict');
                }

                if ($posting->status === FinancieroPostingStatus::EXTERNAL) {
                    return $this->repeated($posting, $content['content_hash']);
                }

                if ($this->isUndone($posting)) {
                    throw InboundRefusal::because('data.booking_reversed');
                }

                $answer = $apply($body, $posting)->with(['replayed' => false]);

                $posting->fill([
                    ...$content,
                    'status' => FinancieroPostingStatus::EXTERNAL,
                    'posted_at' => now(),
                    'first_failed_at' => null,
                    'error_code' => null,
                    'last_error' => null,
                ]);
                $this->log($posting, $answer);

                return $answer;
            }, attempts: 3);
        } catch (Throwable $e) {
            $answer = $this->errors->answer($e, $request);

            // Best effort: when the database is what failed, the row stays pending as it was written.
            return rescue(fn (): ?InboundAnswer => $this->recordFailure($id, $answer, $content), report: false) ?? throw $e;
        }
    }

    /**
     * The key of the message that undoes another: an invoice's creation is
     * undone by its annulment, anything else by its reversal.
     */
    public static function undoKey(string $key): string
    {
        return str_ends_with($key, ':invoice') ? Str::replaceLast(':invoice', ':annul', $key) : "{$key}:reversal";
    }

    /**
     * The message this one undoes, locked, or null when it never came. One that
     * came but was not applied points to no document, and is called off: it
     * will be refused from now on.
     *
     * @throws InboundRefusal when the key it names is not the one its own key belongs to
     */
    public function undone(FinancieroPosting $undo, string $key): ?FinancieroPosting
    {
        if (self::undoKey($key) !== $undo->idempotency_key) {
            throw InboundRefusal::because('data.payload_invalid', 'La clave del mensaje no corresponde a la del registro que se quiere deshacer.');
        }

        $original = FinancieroPosting::query()->where('idempotency_key', $key)->lockForUpdate()->first();

        if ($original !== null && $original->status !== FinancieroPostingStatus::EXTERNAL) {
            $original->update(['status' => FinancieroPostingStatus::SKIPPED]);
        }

        return $original;
    }

    /**
     * @throws InboundRefusal
     */
    private function key(Request $request): string
    {
        $key = $request->header('Idempotency-Key');

        if (! is_string($key) || ! str_starts_with($key, self::KEY_PREFIX) || strlen($key) > self::KEY_MAX_LENGTH) {
            throw InboundRefusal::because('data.payload_invalid', 'El mensaje no trae su clave (Idempotency-Key).');
        }

        return $key;
    }

    /**
     * The body as it was sent, before any middleware changed it, and its hash.
     *
     * @return array{array<string, mixed>, string}
     *
     * @throws InboundRefusal
     */
    private function content(Request $request): array
    {
        $body = json_decode($request->getContent(), true);

        if (! is_array($body) || array_is_list($body)) {
            throw InboundRefusal::because('data.payload_invalid', 'El mensaje no es un objeto JSON.');
        }

        try {
            return [$body, Contract::hash($body)];
        } catch (InvalidArgumentException) {
            throw InboundRefusal::because('data.payload_invalid', 'Los valores con decimales deben viajar como texto.');
        }
    }

    private function locked(string $id): FinancieroPosting
    {
        return FinancieroPosting::query()->whereKey($id)->lockForUpdate()->firstOrFail();
    }

    /**
     * Whether the message that undoes it was already applied. Read under a
     * lock: that one may be being applied right now.
     */
    private function isUndone(FinancieroPosting $posting): bool
    {
        return FinancieroPosting::query()
            ->where('idempotency_key', self::undoKey($posting->idempotency_key))
            ->lockForUpdate()
            ->first()
            ?->status === FinancieroPostingStatus::EXTERNAL;
    }

    private function repeated(FinancieroPosting $posting, string $hash): InboundAnswer
    {
        if ($posting->content_hash !== $hash) {
            return InboundAnswer::refused('data.idempotency_conflict');
        }

        $applied = $posting->attemptLog()->where('outcome', 'posted')->latest('id')->firstOrFail();
        $answer = (new InboundAnswer($applied->http_status, $applied->response))->with(['replayed' => true]);

        // What was reversed then was already so now, and the contract names it so.
        return array_key_exists('reversed', $answer->body)
            ? new InboundAnswer($answer->status, [...array_diff_key($answer->body, ['reversed' => true]), 'already_reversed' => true])
            : $answer;
    }

    /**
     * Writes a refusal once what was being applied is rolled back. Staff see
     * it until a later delivery goes through; one whose own reversal came
     * first is nobody's work.
     *
     * @param  array<string, mixed>  $content
     * @return InboundAnswer|null what to answer instead, when another delivery went through meanwhile
     */
    private function recordFailure(string $id, InboundAnswer $failure, array $content): ?InboundAnswer
    {
        return DB::transaction(function () use ($id, $failure, $content): ?InboundAnswer {
            $posting = $this->locked($id);

            if ($posting->status === FinancieroPostingStatus::EXTERNAL) {
                return $this->repeated($posting, $content['content_hash']);
            }

            $code = $failure->code();

            $posting->fill([
                ...$content,
                'status' => match (true) {
                    $code === 'data.booking_reversed' => FinancieroPostingStatus::SKIPPED,
                    str_starts_with($code, 'data.') => FinancieroPostingStatus::FAILED,
                    default => FinancieroPostingStatus::PENDING,
                },
                'first_failed_at' => $posting->first_failed_at ?? now(),
                'error_code' => $code,
                'last_error' => $failure->body['message'],
            ]);
            $this->log($posting, $failure);

            return null;
        });
    }

    /**
     * Saves the posting with this delivery of it.
     */
    private function log(FinancieroPosting $posting, InboundAnswer $answer): void
    {
        $posting->fill(['attempts' => $posting->attempts + 1, 'last_attempted_at' => now()])->save();

        $posting->attemptLog()->create([
            'started_at' => now(),
            'finished_at' => now(),
            'outcome' => $answer->isDone() ? 'posted' : 'failed',
            'error_code' => $answer->code(),
            'http_status' => $answer->status,
            'payload' => $posting->payload,
            'error' => $answer->isDone() ? null : $answer->body['message'],
            'response' => $answer->body,
        ]);
    }
}
