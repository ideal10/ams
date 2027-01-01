<?php

namespace App\Office\Services\Financiero\Bridge\Inbound;

use App\Exceptions\TranslatableException;
use App\Models\FinancieroServicePrincipal;
use App\Office\Exceptions\Treasury\DocumentAnnulmentException;
use App\Office\Exceptions\Treasury\LaterAgreementPaymentException;
use App\Office\Exceptions\Treasury\PropertyTaxPendingInvoiceOverlapException;
use App\Office\Exceptions\Treasury\PropertyTaxYearsNotOpenException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Database\LostConnectionDetector;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use PDOException;
use Stancl\Tenancy\Contracts\TenantCouldNotBeIdentifiedException;
use Stancl\Tenancy\Exceptions\NotASubdomainException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Answers every error of the routes Financiero calls in the contract's
 * envelope. The keys older releases read (`errors`, `error`, `error_key`) stay
 * beside it. What an unexpected exception says only goes to the log.
 */
class InboundErrors
{
    /** The bridge's URLs: today's, and the ones from before the Office rename. */
    private const array PATHS = ['office/api/financiero', 'office/api/financiero/*', 'private/api/financiero', 'private/api/financiero/*'];

    public function __construct(private LostConnectionDetector $lostConnections) {}

    /**
     * @return JsonResponse|null null when the request is not one of Financiero's
     */
    public function render(Throwable $e, Request $request): ?JsonResponse
    {
        if (! $request->is(self::PATHS) || $e instanceof HttpResponseException) {
            return null;
        }

        return $this->answer($e, $request)->toResponse($e instanceof HttpExceptionInterface ? Arr::only($e->getHeaders(), ['Retry-After', 'X-RateLimit-Limit', 'X-RateLimit-Remaining', 'X-RateLimit-Reset']) : []);
    }

    public function answer(Throwable $e, Request $request): InboundAnswer
    {
        return match (true) {
            $e instanceof InboundRefusal => $e->answer,
            $e instanceof ValidationException => InboundAnswer::refused('data.payload_invalid', $e->getMessage(), ['errors' => $e->errors()], $e->status),
            $e instanceof TranslatableException => InboundAnswer::refused(match (true) {
                $e instanceof PropertyTaxPendingInvoiceOverlapException, $e instanceof PropertyTaxYearsNotOpenException => 'data.years_not_open',
                $e instanceof DocumentAnnulmentException => 'data.document_paid',
                $e instanceof LaterAgreementPaymentException => 'data.not_latest_payment',
                default => 'data.payload_invalid',
            }, $e->getMessage(), ['error' => $e->getMessage(), 'error_key' => $e->translationKey()]),
            $e instanceof AuthenticationException => InboundAnswer::refused($request->bearerToken() === null ? 'config.token_missing' : 'config.token_invalid'),
            $e instanceof TenantCouldNotBeIdentifiedException, $e instanceof NotASubdomainException => InboundAnswer::refused('config.tenant_unknown'),
            $e instanceof HttpExceptionInterface => $this->httpAnswer($e, $request),
            $e instanceof PDOException && $this->lostConnections->causedByLostConnection($e) => InboundAnswer::refused('temporary.database_unavailable'),
            default => InboundAnswer::refused('temporary.internal'),
        };
    }

    private function httpAnswer(HttpExceptionInterface $e, Request $request): InboundAnswer
    {
        $status = $e->getStatusCode();

        return match (true) {
            $status === 401 => InboundAnswer::refused('config.token_missing'),
            $status === 403 => InboundAnswer::refused('config.token_invalid', $this->isOwnPrincipal($request) ? 'El token no permite esta operación.' : null),
            $status === 405, $status === 404 && $request->route() === null => InboundAnswer::refused('config.endpoint_missing'),
            $status === 404 => InboundAnswer::refused(tenant() === null ? 'config.tenant_unknown' : 'data.document_missing'),
            $status === 429 => InboundAnswer::refused('temporary.rate_limited'),
            $status === 503 => InboundAnswer::refused('temporary.internal', 'AMS está en mantenimiento.', status: 503),
            $status >= 500 => InboundAnswer::refused('temporary.internal'),
            default => InboundAnswer::refused('data.payload_invalid', status: $status),
        };
    }

    private function isOwnPrincipal(Request $request): bool
    {
        $principal = $request->user();

        return $principal instanceof FinancieroServicePrincipal && $principal->tenant_id === tenant()?->getTenantKey();
    }
}
