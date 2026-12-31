<?php

namespace Tests\Office\Feature\FinancieroBridge;

use App\Office\Models\Treasury\Financiero\FinancieroBridgeState;
use App\Office\Services\Financiero\Bridge\BridgeException;
use App\Office\Services\Financiero\Bridge\BridgeHealth;
use App\Office\Services\Financiero\Bridge\Contract;
use App\Office\Services\Financiero\FinancieroApiClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Office\Feature\Concerns\ReadsBridgeExamples;
use Tests\TenantTestCase;

class BridgeHealthTest extends TenantTestCase
{
    use ReadsBridgeExamples;

    public function test_a_financiero_that_speaks_the_contract_says_what_it_can_take(): void
    {
        $this->financieroSpeaks(contract: null);
        $ready = $this->answer('ready');
        Http::fake(['*' => Http::response($ready['body'], $ready['status'])]);

        $state = app(BridgeHealth::class)->refresh();

        $this->assertSame($ready['body']['contract'], $state->contract);
        $this->assertSame($ready['body']['capabilities'], $state->capabilities);
        $this->assertSame($ready['body']['accounts'], $state->health['accounts']);
        $this->assertNull($state->check_error);
        $this->assertTrue($state->supports('booking_cycles'));
        $this->assertTrue($state->supports(Contract::SPOKEN));
        $this->assertFalse($state->supports('something_newer'));
        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/api/health')
            && $request->header('X-Bridge-Contract') === ['1']
            && $request->hasHeader('X-Correlation-Id')
            && ! $request->hasHeader('Idempotency-Key'));
    }

    /**
     * An entity that never uses the missing concept must not stop.
     */
    public function test_missing_accounts_only_warn(): void
    {
        $missing = $this->answer('accounts_missing');
        Http::fake(['*' => Http::response($missing['body'], $missing['status'])]);

        $state = app(BridgeHealth::class)->refresh();

        $this->assertSame($missing['body']['accounts'], $state->health['accounts']);
        $this->assertFalse($state->isPaused());
    }

    public function test_an_old_financiero_is_contract_zero(): void
    {
        $this->financieroSpeaks();
        $old = $this->answer('contract_zero');
        Http::fake(['*' => Http::response($old['body'], $old['status'])]);

        $state = app(BridgeHealth::class)->refresh();

        $this->assertSame([0, []], [$state->contract, $state->capabilities]);
        $this->assertFalse($state->supports('booking_cycles'));
        $this->assertFalse($state->supports(Contract::SPOKEN));
        $this->assertTrue($state->supports(null));
    }

    #[DataProvider('answersThatAreNoHealth')]
    public function test_anything_else_keeps_what_was_known_and_says_why(int $status, string $body): void
    {
        $this->financieroSpeaks();
        $this->travel(10)->minutes();
        Http::fake(['*' => $status === 0 ? fn () => throw new ConnectionException('timed out') : Http::response($body, $status)]);

        $state = app(BridgeHealth::class)->refresh()->fresh();

        $this->assertSame(Contract::VERSION, $state->contract);
        $this->assertTrue($state->supports('booking_cycles'));
        $this->assertNotEmpty($state->check_error);
        $this->assertTrue($state->checked_at->gt(now()->subMinute()));
    }

    /**
     * @return array<string, array{int, string}>
     */
    public static function answersThatAreNoHealth(): array
    {
        return [
            'unreachable' => [0, ''],
            'redirect' => [302, ''],
            'page' => [200, '<html></html>'],
            'another JSON' => [200, '{"ok":true}'],
            'token' => [403, '{"error":"Forbidden"}'],
            'down' => [503, ''],
        ];
    }

    public function test_an_unreachable_financiero_nobody_knows_is_not_asked_before_every_message(): void
    {
        $this->financieroSpeaks(contract: null);
        Http::fake(['*' => Http::response('', 503)]);
        $health = app(BridgeHealth::class);

        $health->ensureKnown();
        $health->ensureKnown();
        Http::assertSentCount(1);

        $this->travel(2)->minutes();
        $health->ensureKnown();
        Http::assertSentCount(2);
        $this->assertNull(FinancieroBridgeState::current()->contract);
    }

    public function test_a_read_that_is_redirected_or_no_json_fails(): void
    {
        Http::fake(['*/moved' => Http::response('', 302, ['Location' => 'http://financiero.test/principal/inicio']), '*/page' => Http::response('<html></html>'), '*' => Http::response('[]')]);
        $client = app(FinancieroApiClient::class);

        $this->assertSame([], $client->get('/list'));

        foreach (['/moved' => RequestException::class, '/page' => BridgeException::class] as $path => $exception) {
            try {
                $client->get($path);
                $this->fail("{$path} was taken for an answer.");
            } catch (RequestException|BridgeException $e) {
                $this->assertInstanceOf($exception, $e);
            }
        }

        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'inicio'));
    }

    /**
     * @return array{name: string, status: int, body: array<string, mixed>}
     */
    private function answer(string $name): array
    {
        return collect(self::example('health_financiero')['answers'])->firstWhere('name', $name);
    }
}
