<?php

namespace App\Office\Services\Financiero;

use App\Office\Models\Treasury\Financiero\FinancieroBridgeState;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Services\Financiero\Bridge\BridgeAnswer;
use App\Office\Services\Financiero\Bridge\BridgeException;
use App\Office\Services\Financiero\Bridge\BridgeMessage;
use App\Office\Services\Financiero\Bridge\Contract;
use App\Office\Services\Financiero\Bridge\Messages\InvoiceSync;
use App\Office\Services\Financiero\Bridge\Messages\InvoiceSyncDeleted;
use App\Office\Services\Financiero\Bridge\OldInvoiceSync;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * HTTP client for financiero's own exposed API (the `api/*.php` endpoints),
 * replacing `Tenant::legacyDatabase()` raw access to financiero's database.
 *
 * Redirects are failures: Financiero redirects an endpoint it does not have
 * to its home page, and following it would end in a 200 for a call nobody
 * handled.
 */
class FinancieroApiClient
{
    /**
     * Reads can run inside a web request or a webhook, so a slow Financiero
     * must fail fast instead of holding the caller for Guzzle's default.
     */
    private const TIMEOUT_SECONDS = 10;

    private const CONNECT_TIMEOUT_SECONDS = 5;

    /** Messages leave from the queue, and giving up on one leaves its booking in doubt. */
    private const MESSAGE_TIMEOUT_SECONDS = 30;

    protected function http(): PendingRequest
    {
        $config = config('services.financiero');
        $baseUrl = "{$config['scheme']}://{$this->tenantHost($config['host'])}:{$config['port']}/api";

        return Http::baseUrl($baseUrl)
            ->connectTimeout(self::CONNECT_TIMEOUT_SECONDS)
            ->timeout(self::TIMEOUT_SECONDS)
            ->withoutRedirecting()
            ->withToken(tenant()->financiero_api_token);
    }

    /**
     * Financiero identifies the tenant by the first label of the Host header,
     * so the configured Financiero host is prefixed with the tenant's subdomain.
     */
    protected function tenantHost(string $financieroHost): string
    {
        $domain = tenant()->domains()->value('domain');

        if (blank($domain)) {
            throw BridgeException::refused('config.tenant_unknown', 'La entidad no tiene un dominio con el que Financiero la reconozca.');
        }

        return explode('.', $domain)[0].'.'.$financieroHost;
    }

    /**
     * Sends a message and says what came of it; it never throws for what
     * Financiero answers, or fails to.
     *
     * @param  FinancieroPosting|null  $posting  the row it is sent for, whose stored payload goes out when it has one; null for what leaves no row (`OutboxFlush`)
     */
    public function send(BridgeMessage $message, ?FinancieroPosting $posting = null): BridgeAnswer
    {
        $state = FinancieroBridgeState::current();
        $contract = $state->contract ?? 0;
        $body = $posting->payload ?? $message->body();

        $call = function (string $endpoint, array $body) use ($message, $posting, $contract): BridgeAnswer {
            try {
                $response = $this->http()
                    ->timeout(self::MESSAGE_TIMEOUT_SECONDS)
                    ->withHeaders(Contract::headers($posting?->idempotency_key, $posting?->correlation_id))
                    ->post($endpoint, $body);
            } catch (ConnectionException) {
                return BridgeAnswer::unreachable();
            } catch (BridgeException $e) {
                return $e->answer;
            }

            return BridgeAnswer::read($response, $message::OUTCOMES, $contract);
        };

        return ($message instanceof InvoiceSync || $message instanceof InvoiceSyncDeleted) && ! $state->supports(OldInvoiceSync::CAPABILITY)
            ? OldInvoiceSync::send($call, $body)
            : $call($message::ENDPOINT, $body);
    }

    /**
     * A 2xx whose body is not JSON comes back as an empty array.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws RequestException
     */
    public function post(string $path, array $data = []): array
    {
        return (array) $this->succeeded($this->http()->withHeaders(Contract::headers())->post($path, $data))->json();
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     *
     * @throws RequestException
     * @throws BridgeException when it answered something that is not JSON
     */
    public function get(string $path, array $query = []): array
    {
        $body = $this->succeeded($this->http()->withHeaders(Contract::headers())->get($path, $query))->json();

        return is_array($body)
            ? $body
            : throw BridgeException::refused('temporary.unreadable', 'Financiero respondió algo que AMS no puede leer.');
    }

    /**
     * @throws RequestException
     */
    private function succeeded(Response $response): Response
    {
        $response->throw();

        if ($response->redirect()) {
            throw new RequestException($response);
        }

        return $response;
    }
}
