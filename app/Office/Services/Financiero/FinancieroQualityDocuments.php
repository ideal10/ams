<?php

namespace App\Office\Services\Financiero;

use App\Enums\TenantFeature;
use App\Office\Exceptions\Mipg\QualityDocuments\QualityDocumentException;
use Illuminate\Http\Client\RequestException;
use Throwable;

/**
 * Reads the quality documents of Financiero (`api/quality-documents.php` and
 * `api/quality-document-file.php`, in its `main` line) to copy them.
 *
 * @phpstan-type Document array{code: string, sequence: int, process: int, type: int, policy: int|null, alternate_code: string, title: string, is_repealed: bool, is_in_improvement: bool, improvement_on: string|null, version: string, approved_on: string|null, responsible_identification: string, responsible_name: string, is_change: bool, changes: string, file: string|null}
 */
class FinancieroQualityDocuments
{
    public function __construct(private FinancieroApiClient $client) {}

    /**
     * @return array{entity_code: string, types: list<array{number: int, name: string, prefix: string, is_active: bool}>, policies: list<array{number: int, name: string, is_active: bool}>, documents: list<Document>}
     *
     * @throws QualityDocumentException
     */
    public function all(): array
    {
        $answer = $this->ask(fn (): array => $this->client->get('/quality-documents'));

        foreach (['types', 'policies', 'documents'] as $list) {
            if (! is_array($answer[$list] ?? null)) {
                throw new QualityDocumentException('unavailable');
            }
        }

        return ['entity_code' => (string) ($answer['entity_code'] ?? ''), 'types' => $answer['types'], 'policies' => $answer['policies'], 'documents' => $answer['documents']];
    }

    /**
     * @return string|null its content; null when Financiero no longer has it
     *
     * @throws QualityDocumentException
     */
    public function file(string $name): ?string
    {
        return $this->ask(function () use ($name): ?string {
            try {
                return $this->client->download('/quality-document-file', ['name' => $name]);
            } catch (RequestException $e) {
                // Also what an older Financiero answers, but then `all()` has failed before.
                return $e->response->status() === 404 ? null : throw $e;
            }
        });
    }

    /**
     * @template T
     *
     * @param  callable(): T  $question
     * @return T
     *
     * @throws QualityDocumentException
     */
    private function ask(callable $question): mixed
    {
        if (! TenantFeature::FinancieroMainLine->active()) {
            throw new QualityDocumentException('unavailable');
        }

        try {
            return $question();
        } catch (Throwable $e) {
            report($e);

            throw new QualityDocumentException('unavailable', previous: $e);
        }
    }
}
