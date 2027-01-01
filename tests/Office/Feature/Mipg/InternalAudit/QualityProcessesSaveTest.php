<?php

namespace Tests\Office\Feature\Mipg\InternalAudit;

use App\Office\Exceptions\Mipg\Processes\ProcessWriteBlocked;
use App\Office\Services\Financiero\Bridge\Messages\QualityProcessesSave;
use App\Office\Services\Financiero\FinancieroProcesses;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TenantTestCase;

/**
 * The message that writes the processes. The contract has no example file for
 * it yet, so its shape is written here.
 */
class QualityProcessesSaveTest extends TenantTestCase
{
    private const array PROCESS = ['ams_id' => '01jfs0000000000000000000a1', 'name' => 'PLANEACIÓN', 'classification' => '1', 'prefix' => 'PLA', 'is_active' => true];

    private const array RECORDED = ['ok' => true, 'outcome' => 'recorded', 'code' => null, 'retryable' => false, 'message' => 'Proceso guardado.', 'id' => 9, 'created' => true];

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant->update(['financiero_api_token' => 'token']);
        $this->financieroSpeaks(capabilities: [QualityProcessesSave::CAPABILITY]);
        Http::preventStrayRequests();
    }

    public function test_one_process_or_all_of_them_travel_with_who_asks(): void
    {
        Http::fake(['*' => Http::response([...self::RECORDED, 'handed_over' => 1])]);
        $copy = [...self::PROCESS, 'id' => 1];

        $this->assertSame(9, app(FinancieroProcesses::class)->save(self::PROCESS, '100'));
        app(FinancieroProcesses::class)->handOver([$copy], '');

        $sent = Http::recorded()->map(fn (array $call): Request => $call[0]);
        $this->assertSame([['process' => self::PROCESS, 'user_document' => '100'], ['processes' => [$copy]]], $sent->map->data()->all());

        foreach ($sent as $request) {
            $this->assertStringEndsWith('/api/quality-processes-save', $request->url());
            $this->assertSame(['POST', ['1'], false], [$request->method(), $request->header('X-Bridge-Contract'), $request->hasHeader('Idempotency-Key')]);
            $this->assertNotEmpty($request->header('X-Correlation-Id'));
        }
    }

    /**
     * @param  array<string, mixed>|string  $body
     */
    #[DataProvider('refusedAnswers')]
    public function test_only_a_recorded_answer_counts(int $status, array|string $body, string $blocked): void
    {
        Http::fake(['*' => Http::response($body, $status)]);

        $this->assertBlocked($blocked);
    }

    /**
     * @return array<string, array{int, array<string, mixed>|string, string}>
     */
    public static function refusedAnswers(): array
    {
        $refusal = fn (string $code): array => ['ok' => false, 'outcome' => null, 'code' => $code, 'retryable' => false, 'message' => 'El prefijo PLA ya es de otro proceso.'];

        return [
            'conflict' => [409, $refusal('data.conflict'), 'refused'],
            'payload invalid' => [422, $refusal('data.payload_invalid'), 'refused'],
            'token invalid' => [403, $refusal('config.token_invalid'), 'unavailable'],
            'internal' => [500, $refusal('temporary.internal'), 'unavailable'],
            'database unavailable' => [503, $refusal('temporary.database_unavailable'), 'unavailable'],
            'redirect' => [302, '', 'unavailable'],
            'a page' => [200, '<html></html>', 'unavailable'],
            'without the envelope' => [200, ['id' => 9, 'created' => true], 'unavailable'],
            'recorded without the id' => [200, array_diff_key(self::RECORDED, ['id' => 0]), 'unavailable'],
        ];
    }

    public function test_no_connection_is_not_saved(): void
    {
        Http::fake(['*' => fn () => throw new ConnectionException('Connection refused')]);

        $this->assertBlocked('unavailable');
    }

    #[DataProvider('financierosThatDoNotTakeThem')]
    public function test_nothing_is_sent_to_a_financiero_that_does_not_say_it_takes_them(?int $contract, string $blocked): void
    {
        $this->financieroSpeaks($contract, capabilities: []);
        // One that never answered is asked first, and still does not.
        Http::fake(['*/health' => Http::response([], 500)]);

        $this->assertBlocked($blocked);
        Http::assertNotSent(fn (Request $request): bool => $request->method() === 'POST');
    }

    /**
     * @return array<string, array{int|null, string}>
     */
    public static function financierosThatDoNotTakeThem(): array
    {
        return [
            'before the contract' => [0, 'financiero_without_processes'],
            'without the capability' => [1, 'financiero_without_processes'],
            'never answered' => [null, 'unavailable'],
        ];
    }

    private function assertBlocked(string $reason): void
    {
        try {
            app(FinancieroProcesses::class)->save(self::PROCESS, '100');
            $this->fail('The process was taken as saved.');
        } catch (ProcessWriteBlocked $e) {
            $this->assertSame("exceptions.office.processes.{$reason}", $e->translationKey());
        }
    }
}
