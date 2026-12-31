<?php

namespace App\Office\Models\Treasury\Financiero;

use App\Office\Models\OfficeUser;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Financiero Posting Attempt
 *
 * One try at sending a posting to Financiero and what came back.
 *
 * @property int $id
 * @property string $posting_id
 * @property CarbonInterface $started_at
 * @property CarbonInterface|null $finished_at
 * @property string|null $outcome `posted`, `skipped` or `failed`
 * @property string|null $error_code
 * @property int|null $http_status Null when Financiero never answered
 * @property array<string, mixed>|null $payload The body sent
 * @property string|null $error
 * @property array<string, mixed>|null $response
 * @property string|null $triggered_by The user who asked for the retry; null when the queue or the scheduler did
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class FinancieroPostingAttempt extends Model
{
    protected $table = 'financiero_posting_attempts';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'payload' => 'array',
            'response' => 'array',
        ];
    }

    public function posting(): BelongsTo
    {
        return $this->belongsTo(FinancieroPosting::class, 'posting_id');
    }

    public function trigger(): BelongsTo
    {
        return $this->belongsTo(OfficeUser::class, 'triggered_by');
    }
}
