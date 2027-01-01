<?php

namespace App\Office\Services\Financiero;

use App\Models\FinancieroServicePrincipal;
use App\Models\Tenant;
use App\Office\Enums\Treasury\FinancieroDifferenceStatus;
use App\Office\Models\EntitySetting;
use App\Office\Models\Treasury\Financiero\FinancieroBridgeState;
use App\Office\Models\Treasury\Financiero\FinancieroDifference;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Services\Financiero\Bridge\BridgeCode;
use App\Office\Services\Financiero\Bridge\BridgeException;
use App\Office\Services\Financiero\Bridge\Contract;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Throwable;

/**
 * Goes over everything an entity's bridge with Financiero needs to work, and
 * says what to do about what is missing. It asks Financiero, and changes
 * nothing.
 */
class FinancieroDoctor
{
    public const string OK = 'ok';

    public const string WARNING = 'warning';

    public const string PROBLEM = 'problem';

    /** What AMS uses of Financiero when it can. */
    private const array CAPABILITIES = ['booking_cycles', 'electronic_reversal', 'invoice_state', 'outbox', FinancieroApiClient::DRY_RUN, BridgeRecords::CAPABILITY, 'open_years', 'payroll_approvals'];

    /** Days after which the nightly comparison is taken for stopped. */
    private const int COMPARED_WITHIN_DAYS = 2;

    public function __construct(private FinancieroApiClient $client) {}

    /**
     * @return list<array{name: string, status: self::*, finding: string, advice: string|null}>
     */
    public function examine(Tenant $tenant): array
    {
        return [
            $this->domain($tenant),
            ...$this->financiero($tenant),
            $this->tokenOfFinanciero($tenant),
            ...$this->messages(),
            $this->bankAccount(),
        ];
    }

    /**
     * @return array{name: string, status: self::*, finding: string, advice: string|null}
     */
    private function domain(Tenant $tenant): array
    {
        $domain = $tenant->domains()->value('domain');

        return blank($domain)
            ? $this->check('Dominio', self::PROBLEM, 'La entidad no tiene dominio.', BridgeCode::TENANT_UNKNOWN->advice())
            : $this->check('Dominio', self::OK, $domain);
    }

    /**
     * What Financiero answers of itself. Its health is behind the token, so
     * it says whether the token is good too.
     *
     * @return list<array{name: string, status: self::*, finding: string, advice: string|null}>
     */
    private function financiero(Tenant $tenant): array
    {
        if (blank($tenant->financiero_api_token)) {
            return [$this->check('Token hacia Financiero', self::PROBLEM, 'AMS no tiene el token de la entidad.', BridgeCode::TOKEN_MISSING->advice())];
        }

        try {
            $health = $this->client->get('/health');
        } catch (Throwable $e) {
            return [$this->noAnswer($e)];
        }

        $contract = $health['contract'] ?? 0;

        if (! is_int($contract) || $contract < Contract::VERSION) {
            return [
                $this->check('Token hacia Financiero', self::OK, 'Financiero responde.'),
                $this->check('Contrato', self::WARNING, 'Financiero es anterior al contrato.', BridgeCode::ENDPOINT_MISSING->advice()),
            ];
        }

        $missing = array_diff(self::CAPABILITIES, (array) ($health['capabilities'] ?? []));
        $accounts = (array) ($health['accounts']['missing'] ?? []);
        $outbox = (array) ($health['outbox'] ?? []);
        $hasDatabase = ($health['database'] ?? false) === true;
        $failed = (int) ($outbox['failed'] ?? 0);

        return [
            $this->check('Token hacia Financiero', self::OK, 'Financiero responde.'),
            $this->check('Contrato', self::OK, "Versión {$contract}."),
            $missing === []
                ? $this->check('Capacidades', self::OK, 'Todas.')
                : $this->check('Capacidades', self::WARNING, 'Faltan: '.implode(', ', $missing).'.', BridgeCode::ENDPOINT_MISSING->advice()),
            $hasDatabase
                ? $this->check('Base de datos', self::OK, 'Disponible.')
                : $this->check('Base de datos', self::PROBLEM, 'Financiero no llega a su base de datos.', 'Revise la base de datos de Financiero y las credenciales de la entidad.'),
            // Without its database it knows nothing of these.
            ...($hasDatabase ? [
                $accounts === []
                    ? $this->check('Cuentas', self::OK, 'Configuradas.')
                    : $this->check('Cuentas', self::WARNING, 'Faltan: '.implode('; ', $accounts).'.', 'Configúrelas en Financiero: el primer mensaje que necesite una detiene los envíos de la entidad.'),
                ($health['period']['open_today'] ?? false) === true
                    ? $this->check('Periodo', self::OK, 'Hoy está abierto.')
                    : $this->check('Periodo', self::WARNING, 'Hoy está cerrado para todos.', BridgeCode::PERIOD_CLOSED->advice()),
                $failed === 0
                    ? $this->check('Avisos de Financiero a AMS', self::OK, (int) ($outbox['pending'] ?? 0).' pendientes.')
                    : $this->check('Avisos de Financiero a AMS', self::PROBLEM, "{$failed} necesitan revisión; el más antiguo es de ".($outbox['oldest_at'] ?? 'fecha desconocida').'.', 'Revíselos en Financiero: dicen qué rechazó AMS.'),
            ] : []),
        ];
    }

    /**
     * @return array{name: string, status: self::*, finding: string, advice: string|null}
     */
    private function noAnswer(Throwable $e): array
    {
        $code = match (true) {
            $e instanceof ConnectionException => BridgeCode::UNREACHABLE,
            $e instanceof BridgeException => BridgeCode::tryFrom((string) $e->answer->code) ?? BridgeCode::UNREADABLE,
            $e instanceof RequestException => BridgeCode::tryFrom((string) ($e->response->json('code') ?? '')) ?? match (true) {
                in_array($e->response->status(), [401, 403], true) => BridgeCode::TOKEN_INVALID,
                $e->response->redirect(), $e->response->notFound() => BridgeCode::ENDPOINT_MISSING,
                default => BridgeCode::INTERNAL,
            },
            default => BridgeCode::INTERNAL,
        };

        return $this->check('Token hacia Financiero', self::PROBLEM, "Financiero no respondió ({$code->value}).", $code->advice());
    }

    /**
     * Only Financiero knows the one it has; AMS, whether it ever used it.
     *
     * @return array{name: string, status: self::*, finding: string, advice: string|null}
     */
    private function tokenOfFinanciero(Tenant $tenant): array
    {
        $tokens = FinancieroServicePrincipal::query()->where('tenant_id', $tenant->id)->first()?->tokens()
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))->get();
        $lastUsed = $tokens?->max('last_used_at');

        return match (true) {
            $tokens === null, $tokens->isEmpty() => $this->check('Token de Financiero', self::PROBLEM, 'Financiero no tiene con qué entrar a AMS.', 'Genere su token en el panel de administración, y guárdelo en Financiero.'),
            $lastUsed === null => $this->check('Token de Financiero', self::WARNING, 'Financiero nunca lo ha usado.', 'Compruebe que quedó guardado en Financiero.'),
            default => $this->check('Token de Financiero', self::OK, "Usado por última vez {$lastUsed->diffForHumans()}."),
        };
    }

    /**
     * Where AMS's own side stands.
     *
     * @return list<array{name: string, status: self::*, finding: string, advice: string|null}>
     */
    private function messages(): array
    {
        $state = FinancieroBridgeState::current();
        $isWorkerAlive = $state->worker_seen_at?->gt(now()->subMinutes(FinancieroBridgeState::WORKER_SILENT_MINUTES)) ?? false;
        $needingAttention = FinancieroPosting::query()->needingAttention()->count();
        $differences = FinancieroDifference::query()->where('status', FinancieroDifferenceStatus::OPEN)->count();
        $isComparedLately = $state->compared_at?->gt(now()->subDays(self::COMPARED_WITHIN_DAYS)) ?? false;

        return [
            $isWorkerAlive
                ? $this->check('Proceso de envíos', self::OK, 'Trabajando.')
                : $this->check('Proceso de envíos', self::PROBLEM, $state->worker_seen_at === null ? 'Nunca ha trabajado.' : "Sin señales {$state->worker_seen_at->diffForHumans()}.", 'Inicie el proceso de la cola `financiero` y compruebe que corren las tareas programadas.'),
            $state->isPaused()
                ? $this->check('Envíos', self::PROBLEM, "Detenidos {$state->paused_at->diffForHumans()}: {$state->paused_message}", BridgeCode::tryFrom((string) $state->paused_code)?->advice())
                : $this->check('Envíos', self::OK, 'Activos.'),
            $needingAttention === 0
                ? $this->check('Mensajes', self::OK, 'Ninguno necesita atención.')
                : $this->check('Mensajes', self::WARNING, "{$needingAttention} necesitan atención.", 'Véalos en Tesorería, Contabilización en Financiero.'),
            match (true) {
                ! $state->supports(BridgeRecords::CAPABILITY) => $this->check('Comparación', self::WARNING, 'El Financiero de la entidad todavía no la permite.', BridgeCode::ENDPOINT_MISSING->advice()),
                ! $isComparedLately => $this->check('Comparación', self::WARNING, 'No se ha hecho en los últimos dos días.', 'Compruebe que corren las tareas programadas, o hágala con `financiero:compare`.'),
                $differences > 0 => $this->check('Comparación', self::WARNING, "{$differences} diferencias abiertas.", 'Revíselas: cada una dice qué tiene cada aplicación.'),
                default => $this->check('Comparación', self::OK, 'Sin diferencias.'),
            },
        ];
    }

    /**
     * @return array{name: string, status: self::*, finding: string, advice: string|null}
     */
    private function bankAccount(): array
    {
        return blank(EntitySetting::current()->bank_account)
            ? $this->check('Cuenta bancaria', self::WARNING, 'La entidad no tiene la cuenta donde entran los pagos en línea.', 'Escríbala en la configuración de la entidad.')
            : $this->check('Cuenta bancaria', self::OK, 'Configurada.');
    }

    /**
     * @param  self::*  $status
     * @return array{name: string, status: self::*, finding: string, advice: string|null}
     */
    private function check(string $name, string $status, string $finding, ?string $advice = null): array
    {
        return ['name' => $name, 'status' => $status, 'finding' => $finding, 'advice' => $advice];
    }
}
