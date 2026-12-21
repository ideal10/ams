<?php

namespace App\Office\Models\Treasury\IcaTax;

use App\Counter\Models\CounterUser;
use App\Models\Concerns\AuditsChanges;
use App\Office\Enums\Treasury\IcaTax\PortalRole;
use App\Office\Enums\Treasury\IcaTax\RegistrationRequestStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A Counter user's request to register a taxpayer (RIT). It holds the
 * registration form as typed (`payload`, plus the requester's `role`) until
 * staff approve it, which registers the taxpayer and makes the requester
 * its representative, or reject it with a note.
 *
 * @property string $id
 * @property string $counter_user_id
 * @property string $identification
 * @property string $name
 * @property array<string, mixed> $payload
 * @property RegistrationRequestStatus $status
 * @property string|null $taxpayer_id
 * @property string|null $reviewed_by
 * @property CarbonInterface|null $reviewed_at
 * @property string|null $review_note
 * @property CarbonInterface $created_at
 * @property CounterUser $counterUser
 * @property Taxpayer|null $taxpayer
 */
class RegistrationRequest extends Model
{
    use AuditsChanges, HasUlids;

    protected $table = 'ica_tax_registration_requests';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'status' => RegistrationRequestStatus::class,
            'reviewed_at' => 'datetime',
        ];
    }

    public function role(): PortalRole
    {
        return PortalRole::tryFrom((string) ($this->payload['role'] ?? '')) ?? PortalRole::TAXPAYER;
    }

    public function counterUser(): BelongsTo
    {
        return $this->belongsTo(CounterUser::class);
    }

    public function taxpayer(): BelongsTo
    {
        return $this->belongsTo(Taxpayer::class);
    }
}
