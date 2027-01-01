<?php

namespace Tests\Office\Feature\FinancieroBridge;

use App\Models\FinancieroServicePrincipal;
use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Enums\Treasury\TransactionStatus;
use App\Office\Jobs\Treasury\ProcessFinancieroPosting;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\Financiero\FinancieroBridgeState;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Services\Financiero\Bridge\BridgeCode;
use App\Office\Services\Financiero\MintFinancieroServiceToken;
use Database\Factories\Office\Models\Treasury\IcaPaymentFactory;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Office\Feature\Concerns\MakesYearAmounts;
use Tests\Office\Feature\Concerns\ReadsBridgeExamples;
use Tests\TenantTestCase;

/**
 * The commands that say what is wrong with an entity's bridge and send again
 * what did not go through. The comparison has its own test.
 */
class ToolsTest extends TenantTestCase
{
    use MakesYearAmounts, ReadsBridgeExamples;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Http::preventStrayRequests();
    }

    public function test_the_doctor_finds_nothing_wrong_when_everything_is_in_place(): void
    {
        $this->everythingIsInPlace();
        $before = FinancieroBridgeState::current()->toArray();
        $this->answersHealth();

        $this->assertSame(0, Artisan::call('financiero:doctor', ['--tenant' => $this->tenant->id]));

        $output = Artisan::output();
        $this->assertStringNotContainsString('falla', $output);
        $this->assertStringNotContainsString('aviso  ', $output);
        foreach (['Dominio: testing', 'Contrato: Versión 1.', 'Capacidades: Todas.', 'Cuentas: Configuradas.', 'Proceso de envíos: Trabajando.', 'Comparación: Sin diferencias.', 'Cuenta bancaria: Configurada.'] as $line) {
            $this->assertStringContainsString($line, $output);
        }
        tenancy()->initialize($this->tenant);
        $this->assertSame($before, FinancieroBridgeState::current()->toArray());
    }

    /**
     * @param  callable(self): void  $break
     */
    #[DataProvider('faults')]
    public function test_the_doctor_says_what_to_do_about(callable $break, string $line, bool $isProblem): void
    {
        $this->everythingIsInPlace();
        $this->answersHealth();
        $break($this);

        $this->assertSame($isProblem ? 1 : 0, Artisan::call('financiero:doctor'));

        $this->assertStringContainsString($line, Artisan::output());
    }

    /**
     * @return array<string, array{callable(self): void, string, bool}>
     */
    public static function faults(): array
    {
        $health = fn (array $over): callable => fn (self $test) => $test->answersHealth($over);

        return [
            'no domain' => [fn (self $test) => $test->tenant->domains()->delete(), 'Dominio: La entidad no tiene dominio. Revise el dominio', true],
            'no token' => [fn (self $test) => $test->tenant->update(['financiero_api_token' => null]), 'Token hacia Financiero: AMS no tiene el token de la entidad.', true],
            'a refused token' => [fn (self $test) => $test->answers(['ok' => false, 'code' => 'config.token_invalid'], 403), 'no respondió (config.token_invalid). Guarde en AMS', true],
            'silence' => [fn (self $test) => $test->answers(fn () => throw new ConnectionException('timed out')), 'no respondió (temporary.unreachable).', true],
            'another application' => [fn (self $test) => $test->answers('<html>'), 'no respondió (temporary.unreadable).', true],
            'a Financiero from before the contract' => [fn (self $test) => $test->answers(['ok' => true, 'status' => 'ok']), 'Contrato: Financiero es anterior al contrato. Actualice', false],
            'a missing capability' => [$health(['capabilities' => ['booking_cycles']]), 'Capacidades: Faltan: electronic_reversal', false],
            'no database' => [$health(['database' => false]), 'Base de datos: Financiero no llega a su base de datos.', true],
            'missing accounts' => [$health(['accounts' => ['missing' => ['Concepto 35']]]), 'Cuentas: Faltan: Concepto 35. Configúrelas', false],
            'a closed period' => [$health(['period' => ['open_today' => false]]), 'Periodo: Hoy está cerrado', false],
            'notices AMS refused' => [$health(['outbox' => ['pending' => 1, 'failed' => 2, 'oldest_at' => '2026-12-30T10:00:00-05:00']]), '2 necesitan revisión; el más antiguo es de 2026-12-30', true],
            'an unused token of Financiero' => [fn (self $test) => $test->mintToken(isUsed: false), 'Token de Financiero: Financiero nunca lo ha usado.', false],
            'a stopped worker' => [fn () => FinancieroBridgeState::current()->update(['worker_seen_at' => now()->subHour()]), 'Proceso de envíos: Sin señales', true],
            'a pause' => [fn () => FinancieroBridgeState::current()->update(['paused_at' => now(), 'paused_code' => 'config.accounts_missing', 'paused_message' => 'Falta el concepto 01.']), 'Falta el concepto 01. Configure en Financiero', true],
            'no comparison' => [fn () => FinancieroBridgeState::current()->update(['compared_at' => now()->subDays(3)]), 'Comparación: No se ha hecho', false],
            'no bank account' => [fn (self $test) => $test->updateEntitySettings(['bank_account' => null]), 'Cuenta bancaria: La entidad no tiene', false],
        ];
    }

    public function test_replay_sends_again_what_failed_for_one_reason(): void
    {
        $this->financieroSpeaks();
        $closed = $this->posting('data.period_closed');
        $earlier = $this->posting('data.period_closed');
        $earlier->forceFill(['created_at' => now()->subMonth()])->save();
        $other = $this->posting('data.payer_missing');

        $this->artisan('financiero:replay', ['--tenant' => $this->tenant->id, '--code' => 'data.period_closed', '--since' => now()->subWeek()->toDateString()])->assertSuccessful();

        tenancy()->initialize($this->tenant);
        $this->assertSame(
            [FinancieroPostingStatus::PENDING, FinancieroPostingStatus::FAILED, FinancieroPostingStatus::FAILED],
            [$closed->refresh()->status, $earlier->refresh()->status, $other->refresh()->status],
        );
        Queue::assertPushed(ProcessFinancieroPosting::class, 1);
    }

    public function test_replay_keeps_to_the_rules_of_the_screen(): void
    {
        $this->financieroSpeaks();
        $posted = $this->posting(null, FinancieroPostingStatus::POSTED);
        $failed = $this->posting('data.period_closed');

        $this->artisan('financiero:replay', ['posting' => $posted->id])->expectsOutputToContain('Solo se puede reintentar')->assertFailed();

        tenancy()->initialize($this->tenant);
        FinancieroBridgeState::current()->update(['paused_at' => now(), 'paused_message' => 'Falta el token.', 'paused_by_posting_id' => $posted->id]);
        $this->artisan('financiero:replay', ['posting' => $failed->id])->expectsOutputToContain('Los envíos a Financiero están detenidos: Falta el token.')->assertFailed();

        $this->artisan('financiero:replay', ['posting' => 'nothing'])->assertFailed();
        $this->artisan('financiero:replay', ['--code' => 'data.period_closed'])->assertExitCode(2);
        $this->artisan('financiero:replay', ['--tenant' => $this->tenant->id])->assertExitCode(2);
        Queue::assertNothingPushed();
    }

    public function test_a_dry_run_shows_what_would_be_booked_and_changes_nothing(): void
    {
        $this->financieroSpeaks(capabilities: ['dry_run']);
        $posting = $this->posting('data.period_closed', payment: $this->paidInvoice());
        $before = $posting->fresh()->toArray();
        $this->answers(collect(self::example('electronic_payment_voucher')['answers'])->firstWhere('name', 'dry_run')['body']);

        $this->artisan('financiero:replay', ['posting' => $posting->id, '--dry-run' => true])
            ->expectsOutputToContain('would be booked as')
            ->expectsTable(['Account', 'Debit', 'Credit'], [['111006', '270000', '0'], ['130507', '0', '270000']])
            ->assertSuccessful();

        Http::assertSent(fn (Request $request): bool => $request->hasHeader('X-Bridge-Dry-Run', '1') && $request->hasHeader('Idempotency-Key', $posting->idempotency_key));
        Queue::assertNothingPushed();
        tenancy()->initialize($this->tenant);
        $this->assertSame($before, $posting->fresh()->toArray());

        $this->answers(['ok' => false, 'code' => 'data.period_closed', 'message' => 'El periodo está cerrado.'], 422);
        $this->artisan('financiero:replay', ['posting' => $posting->id, '--dry-run' => true])->expectsOutputToContain('El periodo está cerrado.')->assertFailed();
    }

    /** An old Financiero does not know the header, and would book. */
    public function test_a_dry_run_is_not_asked_of_who_would_book(): void
    {
        $this->financieroSpeaks(contract: 0);
        $posting = $this->posting('data.period_closed', payment: $this->paidInvoice());
        $this->artisan('financiero:replay', ['posting' => $posting->id, '--dry-run' => true])->expectsOutputToContain('Financiero todavía no lo permite.')->assertFailed();

        tenancy()->initialize($this->tenant);
        $this->financieroSpeaks(capabilities: ['dry_run']);
        $ica = $this->posting('data.period_closed', payment: $this->payment(IcaPaymentFactory::new()->create()));
        $this->artisan('financiero:replay', ['posting' => $ica->id, '--dry-run' => true])->expectsOutputToContain('Este mensaje no admite simulación.')->assertFailed();

        Http::assertNothingSent();
    }

    /** Whatever comes back, staff are told what to do. */
    public function test_every_code_of_the_contract_has_its_advice(): void
    {
        $codes = collect(glob(self::examplesPath('*.json')))
            ->flatMap(fn (string $path): array => json_decode(file_get_contents($path), true)['answers'] ?? [])
            ->pluck('body.code')->filter()->unique();
        $this->assertGreaterThan(15, $codes->count());
        $codes->each(fn (string $code) => $this->assertNotNull(BridgeCode::tryFrom($code), "{$code} has no advice."));

        foreach (BridgeCode::cases() as $code) {
            $this->assertNotSame('', $code->advice());
            $this->assertSame(str_starts_with($code->value, 'data.'), $code->permission() !== null);
        }
    }

    private function everythingIsInPlace(): void
    {
        $this->tenant->update(['financiero_api_token' => 'the-token-of-the-entity']);
        $this->mintToken();
        $this->updateEntitySettings(['bank_account' => '111005']);
        $this->financieroSpeaks(capabilities: ['bridge_records']);
        FinancieroBridgeState::current()->update(['worker_seen_at' => now(), 'compared_at' => now()]);
    }

    private function mintToken(bool $isUsed = true): void
    {
        app(MintFinancieroServiceToken::class)($this->tenant);
        FinancieroServicePrincipal::query()->sole()->tokens()->update(['last_used_at' => $isUsed ? now() : null]);
    }

    /**
     * @param  array<string, mixed>  $over
     */
    private function answersHealth(array $over = []): void
    {
        $this->answers([...self::example('health_financiero')['answers'][0]['body'], 'accounts' => ['missing' => []], 'period' => ['open_today' => true], 'outbox' => ['pending' => 0, 'failed' => 0, 'oldest_at' => null], ...$over]);
    }

    private function answers(mixed $body, int $status = 200): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(is_callable($body) ? $body : ['*' => Http::response($body, $status)]);
    }

    private function posting(?string $code, FinancieroPostingStatus $status = FinancieroPostingStatus::FAILED, ?ElectronicPayment $payment = null): FinancieroPosting
    {
        $payment ??= $this->payment();

        return FinancieroPosting::create([
            'type' => $payment->payable_type === 'ica_payment' ? 'ica_electronic_payment_voucher' : 'electronic_payment_voucher',
            'operation' => FinancieroPostingOperation::VOUCHER,
            'postable_type' => $payment->getMorphClass(),
            'postable_id' => $payment->id,
            'status' => $status,
            'error_code' => $code,
            'idempotency_key' => "electronic_payment:{$payment->id}:voucher:0",
        ]);
    }

    private function paidInvoice(): ElectronicPayment
    {
        return $this->payment(Invoice::create([
            'consecutive' => 7,
            'property_id' => PropertyFactory::new()->create()->id,
            'amount' => 1000,
            'years' => [2025],
            'year_amounts' => $this->yearAmounts(1000, 2025),
        ]));
    }

    private function payment(mixed $payable = null): ElectronicPayment
    {
        return ElectronicPayment::withoutEvents(fn (): ElectronicPayment => ElectronicPayment::forceCreate([
            'payable_type' => $payable?->getMorphClass(),
            'payable_id' => $payable?->getKey(),
            'provider' => 'wompi',
            'amount' => 1000,
            'status' => TransactionStatus::SUCCEEDED,
            'processed_at' => now(),
        ]));
    }
}
