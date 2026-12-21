<?php

namespace Tests\Office\Feature\FinancieroBridge;

use App\Office\Services\Financiero\Bridge\BridgeMessage;
use App\Office\Services\Financiero\Bridge\Contract;
use App\Office\Services\Financiero\Bridge\Messages\IcaTaxPosting;
use Illuminate\Support\Str;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Office\Feature\Concerns\ReadsBridgeExamples;

/**
 * The example files are the contract: these tests hold AMS's messages to them.
 * Financiero checks its own copy of the same files.
 */
class ContractTest extends TestCase
{
    use ReadsBridgeExamples;

    /** Example files that show another case of a message. */
    private const array MORE_EXAMPLES = ['ica_tax_posting_favor' => IcaTaxPosting::class];

    public function test_the_example_files_are_the_ones_agreed_on(): void
    {
        $manifest = json_decode(file_get_contents(self::examplesPath('manifest.json')), true, flags: JSON_THROW_ON_ERROR);
        $present = array_values(array_diff(array_map(basename(...), glob(self::examplesPath('*.json'))), ['manifest.json']));

        $this->assertSame(Contract::VERSION, $manifest['contract']);
        $this->assertEqualsCanonicalizing($present, array_keys($manifest['files']));

        $listing = '';

        foreach ($manifest['files'] as $file => $digest) {
            $this->assertSame($digest, hash_file('sha256', self::examplesPath($file)), "{$file} changed without its digest.");
            $listing .= "{$digest}  {$file}\n";
        }

        $this->assertSame(hash('sha256', $listing), $manifest['digest']);
        $this->assertSame($manifest['digest'], Contract::EXAMPLES_DIGEST, 'The example files changed: change the copy in Financiero too, and both digests.');
    }

    /**
     * Fails when the submodule is not there, so a comparison nobody made does
     * not pass for one that did. Release CI, whose checkout has no submodules,
     * sets `BRIDGE_SUBMODULE_OPTIONAL=1`.
     */
    public function test_financiero_holds_the_same_example_files_byte_for_byte(): void
    {
        $submodule = dirname(__DIR__, 4).'/financiero/tests/Fixtures/AmsBridge/v1';

        if (! is_dir($submodule) && getenv('BRIDGE_SUBMODULE_OPTIONAL') === '1') {
            $this->markTestSkipped('The Financiero submodule is not checked out.');
        }

        $this->assertDirectoryExists($submodule);
        $read = fn (string $folder): array => collect(glob("{$folder}/*"))->mapWithKeys(fn (string $path): array => [basename($path) => hash_file('sha256', $path)])->all();

        $this->assertSame($read(rtrim(self::examplesPath(), '/')), $read($submodule));
    }

    public function test_every_message_ams_sends_has_a_class(): void
    {
        $sent = collect(glob(self::examplesPath('*.json')))
            ->map(fn (string $path): string => basename($path, '.json'))
            ->reject(fn (string $message): bool => $message === 'manifest')
            ->map(self::example(...))
            ->filter(fn (array $example): bool => $example['direction'] === 'ams_to_financiero' && $example['method'] === 'POST' && isset($example['headers']['Idempotency-Key']))
            ->pluck('message')
            ->all();

        $this->assertEqualsCanonicalizing($sent, [...array_map(fn (string $message): string => $message::TYPE, Contract::MESSAGES), ...array_keys(self::MORE_EXAMPLES)]);

        foreach (array_keys(self::MORE_EXAMPLES) as $message) {
            $this->assertNull(Contract::message($message));
        }
    }

    /**
     * @param  class-string<BridgeMessage>  $class
     */
    #[DataProvider('messages')]
    public function test_a_message_is_its_example(string $class): void
    {
        foreach ([$class::TYPE, ...array_keys(self::MORE_EXAMPLES, $class, true)] as $name) {
            $this->assertIsItsExample($class, self::example($name));
        }
    }

    /**
     * @param  class-string<BridgeMessage>  $class
     * @param  array<string, mixed>  $example
     */
    private function assertIsItsExample(string $class, array $example): void
    {
        $arguments = collect($example['request'])->mapWithKeys(fn (mixed $value, string $key): array => [Str::camel($key) => $value])->all();
        $message = new $class(...$arguments);

        $this->assertSame($example['request'], $message->body());
        $this->assertSame($example['path'], '/api'.$class::ENDPOINT);
        $this->assertSame($example['content_hash'], Contract::hash($message->body()));
        $this->assertSame($class, Contract::message($class::TYPE));

        $confirmed = collect($example['answers'])->pluck('body')->where('ok', true)->pluck('outcome')->reject('would_book')->unique()->values()->all();
        $this->assertEqualsCanonicalizing(array_intersect($class::OUTCOMES, $confirmed), $confirmed);
    }

    /**
     * @return array<string, array{class-string<BridgeMessage>}>
     */
    public static function messages(): array
    {
        return collect(Contract::MESSAGES)->mapWithKeys(fn (string $class): array => [$class::TYPE => [$class]])->all();
    }

    public function test_the_headers_are_those_of_the_examples(): void
    {
        $example = self::example('electronic_payment_voucher')['headers'];

        $this->assertEqualsCanonicalizing(array_keys($example), array_keys(Contract::headers('key', 'correlation')));
        $this->assertSame(['X-Bridge-Contract' => '1', 'X-Correlation-Id' => 'correlation', 'Idempotency-Key' => 'key'], Contract::headers('key', 'correlation'));
        $this->assertArrayNotHasKey('Idempotency-Key', Contract::headers());
        $this->assertTrue(Str::isUlid(Contract::headers()['X-Correlation-Id']));
    }

    public function test_the_hash_ignores_key_order_and_who_asks_but_not_the_order_of_lists(): void
    {
        $body = ['b' => ['y' => '1', 'x' => 'Ñandú / ok'], 'a' => [['n' => 1], ['n' => 2]], 'user_document' => '1010'];

        $this->assertSame(Contract::hash($body), Contract::hash(['a' => [['n' => 1], ['n' => 2]], 'b' => ['x' => 'Ñandú / ok', 'y' => '1']]));
        $this->assertNotSame(Contract::hash($body), Contract::hash([...$body, 'a' => [['n' => 2], ['n' => 1]]]));
        $this->assertSame(hash('sha256', '{"a":[{"n":1},{"n":2}],"b":{"x":"Ñandú / ok","y":"1"}}'), Contract::hash($body));
    }

    public function test_a_float_is_never_hashed(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Contract::hash(['years' => [['rate' => 0.5]]]);
    }

    public function test_only_what_an_old_financiero_would_answer_wrongly_needs_a_capability(): void
    {
        $needs = fn (string $type, int $cycle): ?string => Contract::message($type)::capability($cycle);

        $this->assertNull($needs('electronic_payment_voucher', 0));
        $this->assertSame('booking_cycles', $needs('electronic_payment_voucher', 1));
        $this->assertSame('booking_cycles', $needs('exemption_voucher', 2));
        $this->assertSame('electronic_reversal', $needs('electronic_payment_voucher_reversal', 0));
        $this->assertNull($needs('agreement_payment_voucher_reversal', 0));
        $this->assertSame('ica_tax_posting', $needs('ica_tax_posting', 0));
        $this->assertSame('ica_tax_posting', $needs('ica_tax_posting_receipt', 1));
    }
}
