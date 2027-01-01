<?php

namespace Tests\Office\Feature\Api\Financiero\Concerns;

use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use Closure;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Office\Feature\Concerns\ReadsBridgeExamples;

/**
 * Sends AMS the contract's messages as Financiero does.
 */
trait DeliversBridgeMessages
{
    use MakesFinancieroFixtures, ReadsBridgeExamples;

    /** Whether what `meanwhile()` did was blocked; null when its moment never came. */
    private ?bool $hadToWait = null;

    private const string CORRELATION_ID = '01JGF0000000000000000000CR';

    private const string OFFICE = '/office/api/financiero/property-tax/';

    /** The URLs from before the Office rename. */
    private const string PRIVATE = '/private/api/financiero/property-tax/';

    /**
     * @param  array<string, mixed>  $body
     */
    private function deliver(string $endpoint, ?string $key, array $body, string $prefix = self::OFFICE): TestResponse
    {
        return $this->postJson($prefix.$endpoint, $body, ['X-Bridge-Contract' => '1', 'X-Correlation-Id' => self::CORRELATION_ID, ...($key === null ? [] : ['Idempotency-Key' => $key])]);
    }

    /**
     * That the answer is exactly the example's, except for what the test gives.
     *
     * @param  array<string, mixed>  $values
     */
    private function assertAnswers(TestResponse $response, string $message, string $name, array $values = []): TestResponse
    {
        $answer = collect(self::example($message)['answers'])->firstWhere('name', $name);

        return $response->assertStatus($answer['status'])->assertExactJson([...$answer['body'], ...$values]);
    }

    private function posting(string $key): FinancieroPosting
    {
        return FinancieroPosting::query()->where('idempotency_key', $key)->sole();
    }

    /**
     * What the callback does goes through a second connection to the same
     * database, as another process would, and waits a second at most.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function elsewhere(callable $callback): mixed
    {
        $connection = DB::getDefaultConnection();
        config(['database.connections.worker' => config("database.connections.{$connection}")]);
        DB::connection('worker')->statement('set innodb_lock_wait_timeout = 1');
        DB::setDefaultConnection('worker');

        try {
            return $callback();
        } finally {
            DB::setDefaultConnection($connection);
            DB::purge('worker');
        }
    }

    /**
     * Another process does something right after the first query that matches,
     * while the message that made it is still being applied. What it does is
     * given up when it has to wait.
     *
     * @param  Closure(QueryExecuted): bool  $isMoment
     * @param  callable(): mixed  $callback
     */
    private function meanwhile(Closure $isMoment, callable $callback): void
    {
        $isDue = true;
        DB::listen(function (QueryExecuted $query) use (&$isDue, $isMoment, $callback): void {
            if ($isDue && $isMoment($query)) {
                $isDue = false;
                $this->hadToWait = false;

                try {
                    $this->elsewhere($callback);
                } catch (QueryException $e) {
                    $this->assertStringContainsString('Lock wait timeout', $e->getMessage());
                    $this->hadToWait = true;
                }
            }
        });
    }

    /**
     * @return Closure(QueryExecuted): bool the first time a table is read
     */
    private function reads(string $table): Closure
    {
        return fn (QueryExecuted $query): bool => str_starts_with($query->sql, 'select') && str_contains($query->sql, "from `{$table}`");
    }
}
