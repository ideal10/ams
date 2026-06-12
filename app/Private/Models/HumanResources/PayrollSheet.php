<?php

namespace App\Private\Models\HumanResources;

use App\Private\Enums\HumanResources\PayrollSheetFormat;
use App\Private\Models\PrivateUser;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasTimestamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class PayrollSheet extends Model
{
    use HasTimestamps, SoftDeletes;

    protected $table = 'raw_planillas';

    protected $fillable = [
        'filename',
        'path',
        'vigencia',
        'mes',
        'operador',
        'user_id',
    ];

    protected $appends = ['is_trashed'];

    protected function casts(): array
    {
        return ['operador' => PayrollSheetFormat::class];
    }

    public function isTrashed(): Attribute
    {
        return new Attribute(
            get: fn () => $this->trashed(),
        );
    }

    public function entries(): HasMany
    {
        return $this->hasMany(PayrollSheetEntry::class, 'raw_planilla_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(PrivateUser::class);
    }
}
