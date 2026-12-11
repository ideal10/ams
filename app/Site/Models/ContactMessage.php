<?php

namespace App\Site\Models;

use App\Models\AdminUser;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A message from the Site's contact form. Not audited: visitors write them,
 * not Admin users, and the log would only fill up with personal data. Only
 * its deletion is logged, without the sender's data (`deleteWithAuditTrail()`).
 *
 * @property int $id
 * @property string $first_name
 * @property string $last_name
 * @property string $organization
 * @property string $phone
 * @property string $email
 * @property string|null $message
 * @property int|null $privacy_policy_version_id
 * @property CarbonInterface|null $privacy_accepted_at
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property CarbonInterface|null $read_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class ContactMessage extends Model
{
    use HasFactory;

    protected $fillable = [
        'first_name',
        'last_name',
        'organization',
        'phone',
        'email',
        'message',
        'privacy_policy_version_id',
        'privacy_accepted_at',
        'ip_address',
        'user_agent',
        'read_at',
    ];

    protected $casts = [
        'read_at' => 'datetime',
        'privacy_accepted_at' => 'datetime',
    ];

    /**
     * The data policy version the sender accepted (null: sent before the form asked).
     *
     * @return BelongsTo<PrivacyPolicyVersion, $this>
     */
    public function privacyPolicyVersion(): BelongsTo
    {
        return $this->belongsTo(PrivacyPolicyVersion::class);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeUnread(Builder $query): Builder
    {
        return $query->whereNull('read_at');
    }

    public function isRead(): bool
    {
        return $this->read_at !== null;
    }

    public function fullName(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    /**
     * Who gets the mail about a new message: Admin users with an email whose
     * role grants "contact-messages.notify", plus every Super admin.
     *
     * @return Collection<int, AdminUser>
     */
    public static function recipients(): Collection
    {
        return AdminUser::query()
            ->whereNotNull('email')
            ->where('email', '!=', '')
            ->with('roles')
            ->get()
            ->filter(fn (AdminUser $user): bool => $user->can('contact-messages.notify'))
            ->values();
    }

    /**
     * Deletes the message and records who deleted it, but only with its
     * number, organization and received date: if it was deleted at its
     * sender's request (Ley 1581), the log must not keep their data.
     */
    public function deleteWithAuditTrail(): void
    {
        $properties = [
            'id' => $this->id,
            'organization' => $this->organization,
            'received_at' => PrivacyPolicyVersion::localDate($this->created_at),
        ];

        $this->delete();

        activity('site_content')
            ->performedOn($this)
            ->event('deleted')
            ->withProperties($properties)
            ->log('deleted');
    }
}
