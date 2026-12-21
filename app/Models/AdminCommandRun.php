<?php

namespace App\Models;

use App\Enums\AdminCommandKind;
use App\Enums\AdminCommandRunStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Admin Command Run
 *
 * One artisan command or PHP script an Admin user ran through the command
 * runner, with who ran it, what, against which tenant, and its output. The
 * table is the audit log of the runner, so rows are never edited by users.
 *
 * @property int $id
 * @property int|null $admin_user_id
 * @property AdminCommandKind $kind
 * @property string|null $command The artisan command name
 * @property string|null $arguments The artisan arguments as typed
 * @property string|null $code The PHP script
 * @property string|null $tenant_id The tenant a PHP script runs in, if any
 * @property AdminCommandRunStatus $status
 * @property int|null $exit_code
 * @property string|null $output Standard output and error, interleaved
 * @property CarbonInterface|null $started_at
 * @property CarbonInterface|null $finished_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class AdminCommandRun extends Model
{
    protected $guarded = [];

    /**
     * @return BelongsTo<AdminUser, $this>
     */
    public function adminUser(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class);
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * What was run, on one line, for lists.
     */
    public function summary(): string
    {
        return $this->kind === AdminCommandKind::Artisan
            ? trim("artisan {$this->command} {$this->arguments}")
            : 'php: '.str((string) $this->code)->squish()->limit(80);
    }

    protected function casts(): array
    {
        return [
            'kind' => AdminCommandKind::class,
            'status' => AdminCommandRunStatus::class,
            'exit_code' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }
}
