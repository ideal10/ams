<?php

namespace App\Office\Models\HumanResources;

use App\Models\Concerns\AuditsChanges;
use App\Office\Enums\HumanResources\PayrollSheetFormat;
use App\Office\Models\OfficeUser;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasTimestamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class PayrollSheet extends Model
{
    use AuditsChanges, HasTimestamps, SoftDeletes;

    protected $fillable = [
        'filename',
        'path',
        'fiscal_year',
        'month',
        'operator',
        'office_user_id',
    ];

    protected $appends = ['is_trashed', 'is_approved'];

    protected function casts(): array
    {
        return ['operator' => PayrollSheetFormat::class];
    }

    public function isTrashed(): Attribute
    {
        return new Attribute(
            get: fn () => $this->trashed(),
        );
    }

    public function isApproved(): Attribute
    {
        return new Attribute(
            get: fn () => $this->approved,
        );
    }

    public function entries(): HasMany
    {
        return $this->hasMany(PayrollSheetEntry::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(OfficeUser::class, 'office_user_id');
    }

    protected function auditExcludedAttributes(): array
    {
        return ['path'];
    }
}
