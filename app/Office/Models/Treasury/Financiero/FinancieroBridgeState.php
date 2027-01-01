<?php

namespace App\Office\Models\Treasury\Financiero;

use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Services\Financiero\Bridge\Contract;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * Financiero Bridge State
 *
 * What AMS knows of the entity's Financiero (the contract it speaks, what it
 * can take, its health) and whether messages to it are paused. One row.
 *
 * @property int $id
 * @property int|null $contract The contract it speaks; 0 before the envelope existed, null while it has never answered
 * @property list<string>|null $capabilities
 * @property array<string, mixed>|null $health
 * @property CarbonInterface|null $checked_at When it was last asked, whatever came back
 * @property string|null $check_error Why the last check said nothing new
 * @property CarbonInterface|null $paused_at
 * @property string|null $paused_code
 * @property string|null $paused_message
 * @property string|null $paused_by_posting_id The only message that may leave while paused, to find out whether it is over
 * @property CarbonInterface|null $probe_at When that message is tried again
 * @property CarbonInterface|null $last_success_at
 * @property CarbonInterface|null $worker_seen_at
 * @property CarbonInterface|null $compared_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class FinancieroBridgeState extends Model
{
    /** Minutes without a sign of the worker after which it is taken for stopped. */
    public const int WORKER_SILENT_MINUTES = 5;

    private const int ID = 1;

    protected $table = 'financiero_bridge_state';

    public $incrementing = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'contract' => 'integer',
            'capabilities' => 'array',
            'health' => 'array',
            'checked_at' => 'datetime',
            'paused_at' => 'datetime',
            'probe_at' => 'datetime',
            'last_success_at' => 'datetime',
            'worker_seen_at' => 'datetime',
            'compared_at' => 'datetime',
        ];
    }

    public static function current(): self
    {
        return static::query()->firstOrCreate(['id' => self::ID]);
    }

    /**
     * Whether Financiero can take what needs the capability.
     */
    public function supports(?string $capability): bool
    {
        return match ($capability) {
            null => true,
            Contract::SPOKEN => ($this->contract ?? 0) >= Contract::VERSION,
            default => in_array($capability, $this->capabilities ?? [], true),
        };
    }

    public function isPaused(): bool
    {
        return $this->paused_at !== null;
    }

    /**
     * Whether nothing is reaching Financiero: messages are paused, no worker
     * is alive, or one has been waiting for too long.
     */
    public function isStopped(): bool
    {
        return $this->isPaused()
            || $this->worker_seen_at === null
            || $this->worker_seen_at->lt(now()->subMinutes(self::WORKER_SILENT_MINUTES))
            || FinancieroPosting::query()->where('direction', FinancieroPosting::OUT)->where('status', FinancieroPostingStatus::PENDING)->overdue()->exists();
    }
}
