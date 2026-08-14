<?php

namespace App\Private\Models\Treasury\ICATax;

use App\Private\Casts\Treasury\MoneyCast;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Money\Money;

/**
 * ICA Tax Declaration Sanction
 *
 * Mirrors legacy `tesoindustria_san`: a sanction line item applied to a
 * declaration, sourced from the Sanction catalog.
 *
 * @property string $id
 * @property Money $value
 * @property Sanction|null $sanction
 * @property int|null $sanction_id
 * @property Declaration $declaration
 * @property string $declaration_id
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class DeclarationSanction extends Model
{
    use HasFactory, HasUlids;

    protected $table = 'ica_tax_declaration_sanctions';

    protected $fillable = [
        'value',
        'sanction_id',
        'declaration_id',
    ];

    protected function casts(): array
    {
        return [
            'value' => MoneyCast::class,
        ];
    }

    public function sanction(): BelongsTo
    {
        return $this->belongsTo(Sanction::class, 'sanction_id');
    }

    public function declaration(): BelongsTo
    {
        return $this->belongsTo(Declaration::class, 'declaration_id');
    }
}
