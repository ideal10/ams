<?php

namespace App\Site\Models;

use App\Models\Concerns\AuditsChanges;
use App\Site\Models\Concerns\HasManualOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Service extends Model
{
    use AuditsChanges, HasFactory, HasManualOrder;

    protected $fillable = [
        'name',
        'description',
        'svg',
        'order',
    ];

    protected $casts = [
        'order' => 'integer',
    ];

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('order');
    }
}
