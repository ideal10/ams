<?php

namespace App\Office\Services\Financiero\Bridge\Messages;

use App\Office\Services\Financiero\Bridge\BridgeMessage;

/**
 * The processes AMS owns, written to Financiero's copy: either all of them,
 * which hands them over, or the one that changed, by its `ams_id`. Whoever
 * saves them waits for the answer and saves nothing of its own without it, so
 * it has no row in the log.
 */
final readonly class QualityProcessesSave extends BridgeMessage
{
    public const string TYPE = 'quality_processes_save';

    public const string ENDPOINT = '/quality-processes-save';

    public const array OUTCOMES = ['recorded'];

    public const ?string CAPABILITY = 'quality';

    /**
     * @param  list<array<string, mixed>>|null  $processes  as Financiero sent them, each with its id in AMS
     * @param  array{ams_id: string, name: string, classification: string, prefix: string, is_active: bool}|null  $process
     */
    public function __construct(
        public ?array $processes = null,
        public ?array $process = null,
        public ?string $userDocument = null,
    ) {}

    /**
     * Only one of the two travels.
     */
    public function body(): array
    {
        return array_filter(parent::body(), fn (mixed $value): bool => $value !== null);
    }
}
