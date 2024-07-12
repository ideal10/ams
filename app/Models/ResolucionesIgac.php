<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ResolucionesIgac extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected $table = 'resoluciones_igac';

    protected $casts = [
        'data' => 'array'
    ];
}
