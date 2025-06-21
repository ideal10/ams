<?php

namespace App\Organization\Models\Tesoreria;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Tesoreciboelectronico_det extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'codigo_ingreso',
        'valor',
        'vigencia',
        'tesoreciboelectronico_id',
    ];

    protected $table = 'tesoreciboelectronico_det';

    public $timestamps = false;
}
