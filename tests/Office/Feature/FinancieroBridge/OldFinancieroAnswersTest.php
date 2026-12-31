<?php

namespace Tests\Office\Feature\FinancieroBridge;

use App\Office\Services\Financiero\Bridge\BridgeAnswer;
use App\Office\Services\Financiero\Bridge\Contract;
use App\Office\Services\Financiero\Bridge\Messages\AgreementPaymentVoucher;
use App\Office\Services\Financiero\Bridge\Messages\AgreementPaymentVoucherReversal;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * How an answer without the contract's envelope is judged. The contract's own
 * answers are covered, file by file, in `FinancieroMessagesTest`.
 */
class OldFinancieroAnswersTest extends TestCase
{
    /**
     * @param  array<string, string>  $headers
     */
    #[DataProvider('refusals')]
    public function test_a_refusal_is_told_by_its_status_never_by_its_text(int $status, string $body, string $code, ?string $waitsFor = null, array $headers = []): void
    {
        $answer = $this->read($status, $body, headers: $headers);

        $this->assertFalse($answer->isDone());
        $this->assertSame($code, $answer->code);
        $this->assertSame($waitsFor, $answer->waitsFor);
        $this->assertNotSame('', $answer->message);
        // An old Financiero proves nothing about an earlier try.
        $this->assertFalse($answer->nothingBooked);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function refusals(): array
    {
        return [
            '401' => [401, '{"error":"Unauthorized"}', 'config.token_invalid'],
            '403' => [403, '{"error":"Forbidden"}', 'config.token_invalid'],
            'redirect to the home page' => [302, '', 'config.endpoint_missing', Contract::SPOKEN, ['Location' => '/principal/inicio']],
            '404 page' => [404, '<html>Not found</html>', 'config.endpoint_missing', Contract::SPOKEN],
            '404 of the endpoint' => [404, '{"error":"Recibo no encontrado"}', 'data.document_missing'],
            '409' => [409, '{"error":"La cuota no está abierta"}', 'data.payload_invalid'],
            '422' => [422, '{"error":"La cuenta puente no existe"}', 'data.payload_invalid'],
            '400' => [400, '{"error":"Bad request"}', 'data.payload_invalid'],
            '408' => [408, '', 'temporary.internal'],
            '429' => [429, '', 'temporary.rate_limited'],
            '500' => [500, '{"error":"SQLSTATE[42S02]"}', 'temporary.internal'],
            '503' => [503, '', 'temporary.database_unavailable'],
            'page with 200' => [200, '<html>Login</html>', 'temporary.unreadable'],
            'text with 200' => [200, 'No se pudo conectar a la base de datos', 'temporary.unreadable'],
            'empty 200' => [200, '', 'temporary.unreadable'],
            '[]' => [200, '[]', 'temporary.unreadable'],
            'ok false' => [200, '{"ok":false}', 'temporary.unreadable'],
            'ok as text' => [200, '{"ok":"true"}', 'temporary.unreadable'],
        ];
    }

    public function test_the_servers_text_is_kept_for_staff(): void
    {
        $this->assertSame('La cuota no está abierta', $this->read(409, '{"error":"La cuota no está abierta"}')->message);
    }

    public function test_a_voucher_it_holds_as_reversed_is_not_a_booking(): void
    {
        $answer = $this->read(200, '{"ok":true,"already_reversed":true}');

        $this->assertSame('data.booking_reversed', $answer->code);
        $this->assertTrue($this->read(200, '{"ok":true,"already_processed":true,"already_reversed":false,"id_recibos":[1]}')->isDone());
    }

    public function test_a_reversal_needs_one_of_the_old_outcome_keys_whatever_its_value(): void
    {
        $this->assertSame('reversed', $this->read(200, '{"ok":true,"already_reversed":false,"id_recibos":[1]}', isReversal: true)->outcome);
        $this->assertSame('reversed', $this->read(200, '{"ok":true,"reversed":true}', isReversal: true)->outcome);
        $this->assertSame('nothing_to_reverse', $this->read(200, '{"ok":true,"nothing_to_reverse":true}', isReversal: true)->outcome);
        $this->assertSame('temporary.unreadable', $this->read(200, '{"ok":true}', isReversal: true)->code);
    }

    /**
     * The state may be five minutes behind an update, or a rollback.
     */
    public function test_an_answer_of_the_other_contract_is_understood_and_asks_for_a_new_check(): void
    {
        $updated = $this->read(200, '{"ok":true,"outcome":"booked","code":null}');
        $this->assertTrue($updated->isDone());
        $this->assertTrue($updated->contractInDoubt);

        $refused = $this->read(409, '{"ok":false,"outcome":null,"code":"data.booking_reversed","message":"Ya reversado"}');
        $this->assertSame('data.booking_reversed', $refused->code);
        $this->assertTrue($refused->contractInDoubt);

        $rolledBack = $this->read(200, '{"ok":true,"id_recibos":[1]}', contract: 1);
        $this->assertSame('temporary.unreadable', $rolledBack->code);
        $this->assertTrue($rolledBack->contractInDoubt);
    }

    #[DataProvider('unreadable')]
    public function test_under_the_contract_nothing_else_counts_as_done(int $status, string $body): void
    {
        $answer = $this->read($status, $body, contract: 1);

        $this->assertSame('temporary.unreadable', $answer->code);
        $this->assertNull($answer->waitsFor);
        $this->assertTrue($answer->contractInDoubt);
    }

    /**
     * @return array<string, array{int, string}>
     */
    public static function unreadable(): array
    {
        return [
            'redirect' => [302, ''],
            'page' => [200, '<html></html>'],
            'empty' => [200, ''],
            '[]' => [200, '[]'],
            '404 page' => [404, 'Not found'],
            'an outcome of another message' => [200, '{"ok":true,"outcome":"synced","code":null}'],
            'a simulation nobody asked for' => [200, '{"ok":true,"outcome":"would_book","code":null}'],
            'not ok' => [200, '{"ok":false,"outcome":"booked","code":null}'],
            'a code of an unknown kind' => [200, '{"ok":false,"outcome":null,"code":"weird.thing"}'],
        ];
    }

    public function test_the_code_wins_over_the_status(): void
    {
        $this->assertSame('data.period_closed', $this->read(500, '{"ok":false,"code":"data.period_closed"}', contract: 1)->code);
    }

    public function test_retry_after_is_read_as_seconds_or_as_a_date(): void
    {
        Carbon::setTestNow('2026-12-31 12:00:00');

        $this->assertSame(90, $this->read(429, '', headers: ['Retry-After' => '90'])->retryAfter);
        $this->assertSame(120, $this->read(503, '', headers: ['Retry-After' => 'Thu, 31 Dec 2026 12:02:00 GMT'])->retryAfter);
        $this->assertNull($this->read(429, '', headers: ['Retry-After' => 'soon-ish'])->retryAfter);
        $this->assertNull($this->read(429, '')->retryAfter);

        // Neither right away, over and over, nor in a time nobody would see.
        $this->assertNull($this->read(429, '', headers: ['Retry-After' => '0'])->retryAfter);
        $this->assertNull($this->read(503, '', headers: ['Retry-After' => 'Thu, 31 Dec 2026 11:00:00 GMT'])->retryAfter);
        $this->assertSame(86400, $this->read(429, '', headers: ['Retry-After' => '99999999999999999999'])->retryAfter);
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function read(int $status, string $body, bool $isReversal = false, int $contract = 0, array $headers = []): BridgeAnswer
    {
        return BridgeAnswer::read(
            new Response(new PsrResponse($status, $headers, $body)),
            $isReversal ? AgreementPaymentVoucherReversal::OUTCOMES : AgreementPaymentVoucher::OUTCOMES,
            $contract,
        );
    }
}
