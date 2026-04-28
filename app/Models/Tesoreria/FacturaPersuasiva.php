<?php

namespace App\Models\Tesoreria;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\User;

class FacturaPersuasiva extends Model
{
    use SoftDeletes;

    protected $guarded = [];

    protected $table = 'facturas_persuasivas';

    protected function casts(): array
    {
        return [
            'data' => 'array'
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
