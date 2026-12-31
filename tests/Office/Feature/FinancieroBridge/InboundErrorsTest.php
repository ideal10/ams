<?php

namespace Tests\Office\Feature\FinancieroBridge;

use App\Models\Tenant;
use App\Office\Services\Financiero\Bridge\Inbound\InboundErrors;
use App\Office\Services\Financiero\PropertyTax\BridgePresenter;
use Database\Factories\FinancieroServicePrincipalFactory;
use Database\Factories\TenantFactory;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Office\Feature\Api\Financiero\Concerns\MakesFinancieroFixtures;
use Tests\Office\Feature\Concerns\ReadsBridgeExamples;
use Tests\TenantTestCase;
use Throwable;

/**
 * What Financiero gets when something is wrong with a call of its: always the
 * envelope, on today's URLs and on the ones from before the Office rename.
 */
class InboundErrorsTest extends TenantTestCase
{
    use MakesFinancieroFixtures, ReadsBridgeExamples;

    private ?Throwable $thrown = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpPrincipal();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function prefixes(): array
    {
        return ['office' => ['/office/api/financiero'], 'before the rename' => ['/private/api/financiero']];
    }

    #[DataProvider('prefixes')]
    public function test_a_token_that_is_missing_wrong_or_of_another_entity(string $prefix): void
    {
        $this->getJson("{$prefix}/health")->assertExactJson($this->answerOf('health_ams', 'token_missing'))->assertUnauthorized();
        $this->withToken('1|nothing')->getJson("{$prefix}/health")->assertExactJson($this->answerOf('health_ams', 'token_invalid'))->assertForbidden();

        $other = Tenant::withoutEvents(fn () => TenantFactory::new()->create(['id' => (string) Str::ulid()]));
        $token = FinancieroServicePrincipalFactory::new()->create(['tenant_id' => $other->id])->createToken('financiero', ['*'])->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson("{$prefix}/health")->assertExactJson($this->answerOf('health_ams', 'token_invalid'))->assertForbidden();
    }

    #[DataProvider('prefixes')]
    public function test_a_token_without_the_ability_says_so(string $prefix): void
    {
        $this->actAsFinanciero(['property-tax:read']);

        $this->postJson("{$prefix}/property-tax/payment-receipts")
            ->assertForbidden()
            ->assertJsonPath('code', 'config.token_invalid')
            ->assertJsonPath('message', 'El token no permite esta operación.');
    }

    #[DataProvider('prefixes')]
    public function test_what_does_not_exist_is_told_apart(string $prefix): void
    {
        $this->actAsFinanciero(['*']);

        $this->getJson("{$prefix}/property-tax/documents/99")->assertNotFound()->assertExactJson($this->answerOf('document', 'document_missing'));
        $this->deleteJson("{$prefix}/health")->assertNotFound()->assertJsonPath('code', 'config.endpoint_missing');
        $this->postJson("{$prefix}/property-tax/something-newer")->assertNotFound()->assertJsonPath('code', 'config.endpoint_missing');
        $this->getJson("http://nobody.localhost{$prefix}/health")->assertNotFound()->assertJsonPath('code', 'config.tenant_unknown');
    }

    public function test_a_lookup_that_finds_nothing_keeps_the_key_older_releases_read(): void
    {
        $this->actAsFinanciero(['property-tax:read']);

        $this->getJson('/office/api/financiero/property-tax/properties/lookup?cadastral_code=1&identification_number=2')
            ->assertNotFound()->assertJsonPath('code', 'data.document_missing')->assertJsonPath('data', null);
        $this->getJson('/office/api/financiero/property-tax/concepts/environmental?fiscal_year=2024')
            ->assertNotFound()->assertJsonPath('code', 'data.document_missing')->assertJsonPath('data', null);
    }

    #[DataProvider('prefixes')]
    public function test_an_unexpected_error_only_tells_its_text_to_the_log(string $prefix): void
    {
        $this->actAsFinanciero(['*']);
        $this->makeBilledInvoice();
        config(['app.debug' => true]);
        $logged = [];
        Event::listen(function (MessageLogged $log) use (&$logged): void {
            $logged[] = [$log->context['message'] ?? $log->message, Context::get('correlation_id')];
        });

        $this->presenterThrows(new RuntimeException('select secret'));
        $this->getJson("{$prefix}/property-tax/documents/7", ['X-Correlation-Id' => '01JGF0000000000000000000CR'])
            ->assertStatus(500)
            ->assertExactJson($this->answerOf('document', 'internal'));
        $this->assertContains(['select secret', '01JGF0000000000000000000CR'], $logged);

        $this->presenterThrows(new QueryException('tenant', 'select secret', [], new PDOException('SQLSTATE[HY000] [2002] Connection refused')));
        $this->getJson("{$prefix}/property-tax/documents/7")
            ->assertStatus(503)
            ->assertExactJson($this->answerOf('document', 'database_unavailable'));

        $this->presenterThrows(new QueryException('tenant', 'select secret', [], new PDOException('SQLSTATE[42S22]: Column not found')));
        $this->getJson("{$prefix}/property-tax/documents/7")->assertStatus(500)->assertExactJson($this->answerOf('document', 'internal'));
    }

    public function test_an_entity_may_make_600_requests_a_minute_and_is_told_when_to_come_back(): void
    {
        $this->actAsFinanciero(['*']);
        $this->getJson('/office/api/financiero/health')->assertOk()->assertHeader('X-RateLimit-Limit', '600');

        RateLimiter::increment(md5('financiero-api'.$this->principal->id), amount: 600);

        $response = $this->getJson('/office/api/financiero/health')
            ->assertTooManyRequests()
            ->assertJsonPath('code', 'temporary.rate_limited')
            ->assertJsonPath('retryable', true);
        $this->assertGreaterThan(0, (int) $response->headers->get('Retry-After'));
    }

    public function test_maintenance_is_temporary_and_other_routes_keep_their_errors(): void
    {
        $errors = app(InboundErrors::class);
        $maintenance = new HttpException(503, 'Service Unavailable', headers: ['Retry-After' => 30]);

        $response = $errors->render($maintenance, Request::create('/office/api/financiero/health'));
        $this->assertSame([503, 'temporary.internal', '30'], [$response->getStatusCode(), $response->getData(true)['code'], $response->headers->get('Retry-After')]);

        $this->assertNull($errors->render($maintenance, Request::create('/office/treasury')));
        $this->assertNull($errors->render($maintenance, Request::create('/office/api/v1/ecollect')));
    }

    public function test_an_open_document_has_the_shape_of_its_example(): void
    {
        $this->actAsFinanciero(['property-tax:read']);
        $this->makeBilledInvoice(administrativeCharge: 500);

        $response = $this->getJson('/office/api/financiero/property-tax/documents/7')->assertOk()->assertJsonPath('message', 'Documento por pagar.');

        $this->assertSame(self::shape(self::example('document')['answers'][0]['body']), self::shape($response->json()));
    }

    private function presenterThrows(Throwable $e): void
    {
        if ($this->thrown === null) {
            $this->mock(BridgePresenter::class)->shouldReceive('document')->andReturnUsing(fn () => throw $this->thrown);
        }

        $this->thrown = $e;
    }

    /**
     * @return array<string, mixed>
     */
    private function answerOf(string $message, string $name): array
    {
        return collect(self::example($message)['answers'])->firstWhere('name', $name)['body'];
    }
}
