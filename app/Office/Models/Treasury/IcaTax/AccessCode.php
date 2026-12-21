<?php

namespace App\Office\Models\Treasury\IcaTax;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A one-time code staff hand to a taxpayer so a Counter user can prove he
 * acts for it. Only its hash is kept; it expires, and five wrong tries
 * spend it.
 *
 * @property int $id
 * @property string $taxpayer_id
 * @property string $code_hash
 * @property CarbonInterface $expires_at
 * @property CarbonInterface|null $used_at
 * @property string|null $used_by
 * @property int $failed_attempts
 * @property string|null $created_by
 * @property Taxpayer $taxpayer
 */
class AccessCode extends Model
{
    public const int MAX_ATTEMPTS = 5;

    protected $table = 'ica_tax_access_codes';

    protected $guarded = ['id'];

    protected $hidden = ['code_hash'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
            'failed_attempts' => 'integer',
        ];
    }

    public function isUsable(): bool
    {
        return $this->used_at === null && $this->expires_at->isFuture() && $this->failed_attempts < self::MAX_ATTEMPTS;
    }

    public function taxpayer(): BelongsTo
    {
        return $this->belongsTo(Taxpayer::class);
    }
}
