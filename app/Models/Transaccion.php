<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Transaccion extends Model
{
    use HasFactory;

    protected $fillable = [
        'UUID',
        'returnCode',
        'tokenId',
        'returnURL',
        'status'
    ];
    protected $table = 'teso_transacciones';
}
